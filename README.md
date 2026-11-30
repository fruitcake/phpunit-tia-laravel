# PHPUnit test impact analysis for Laravel

Laravel support for [PHPUnit's test impact analysis](https://docs.phpunit.de/en/14.0/test-impact-analysis.html), which runs only the tests a change can affect.

PHPUnit records the PHP files inside `<source>` that each test executes. It cannot see the views a Laravel test renders, because Blade runs a compiled copy in `storage/`, or the migrations of the tables it queries. A change to one of those would run no test at all.

With this package, each test also depends on:

- every view it renders: pages, layouts, includes, Blade components, mail templates.
- the migrations of every table it queries.
- the Livewire 4 single-file and multi-file components it renders.
- the Inertia page component of every response it gets.

A new migration runs the tests that use the tables it changes.

## Requirements

- PHP 8.5.12 and Laravel 13
- PHPUnit 14, which is not released yet. See [Installing before PHPUnit 14 is released](#installing-before-phpunit-14-is-released).
- [pcov](https://github.com/krakjoe/pcov) or [Xdebug](https://xdebug.org/) in `coverage` mode, for the runs that record. Selecting tests works without one.

## Setup

**1. Install the package:**

```shell
composer require --dev fruitcake/phpunit-tia-laravel
```

**2. Add the trait** to `tests/TestCase.php`:

```php
namespace Tests;

use Fruitcake\PhpUnitTia\Laravel\RunWithLaravelTia;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RunWithLaravelTia;
}
```

**3. Configure `phpunit.xml`.** PHPUnit needs a cache directory and a `<source>`. The extension keeps track of the migrations, and `<watch>` lists the files every test depends on that are not in `<source>`:

```xml
<phpunit cacheDirectory=".phpunit.cache">
    <source>
        <include>
            <directory>app</directory>
        </include>
    </source>

    <testImpactAnalysis>
        <watch>
            <file>bootstrap/app.php</file>
            <file>bootstrap/providers.php</file>
            <directory suffix="">config</directory>
            <directory suffix="">database/factories</directory>
            <directory suffix="">database/schema</directory>
            <directory suffix="">database/seeders</directory>
            <directory suffix="">lang</directory>
            <directory suffix="">routes</directory>
            <file>.env.testing</file>
        </watch>
    </testImpactAnalysis>

    <extensions>
        <bootstrap class="Fruitcake\PhpUnitTia\Laravel\Extension"/>
    </extensions>
</phpunit>
```

Do not watch `database/migrations` or `resources/views`. This package links those to the tests that use them, and watching them would run every test for a new file.

Record with a full run, then run only what a change affects:

```shell
vendor/bin/phpunit --record-test-impact-data   # run everything and record
vendor/bin/phpunit --only-impacted             # run what changed since the recording
vendor/bin/phpunit --explain-impacted          # show which tests would run, and why
```

PHPUnit compares file contents with what it recorded, so it needs no git. Its documentation covers the other options, such as `--impacted-by` and restoring the cache directory in CI.

## What runs after a change

| Change | Runs |
| --- | --- |
| A view, Blade component, Livewire component or Inertia page a test rendered | That test |
| A migration | The tests that query one of its tables |
| New migration that alters `invoices` | The tests that query `invoices` |
| New migration with `->constrained('users')` or `->on('users')` | Also the tests that query `users` |
| New migration that only creates a new table | Nothing. No test can use that table yet |
| New migration it cannot fully read: `Schema::connection()`, `Schema::table($this->table)`, concatenated SQL, a model, `app('db')` | Every test that queries a table |
| New view, partial or component | Nothing by itself. The view you change to use it runs its tests |
| A class a test executed | That test |
| A class in `<source>` that no test executed a line of, such as an enum with only cases or an interface | Every test |
| A new class in `<source>` | Every test, unless you list its directory in PHPUnit's `<addedFilesAreReachedThroughChanges>` |
| A class that only runs while the application boots, such as the route registration of a Filament resource | The tests that use it after booting |
| A service provider | Every test that boots the application |
| A file or a new file in a watched directory | Every test |
| The base `TestCase`, a trait of a test, or another PHP file in a test suite directory | The tests that use it, or every test |
| `composer.lock`, the PHP or PHPUnit version, or `phpunit.xml` settings that change what runs | Every test, and the next recording starts over |

Everything from `setUp()` to `tearDown()` counts, so a request, factory or seeder in `setUp()` links its views and tables too.

Booting the application is the exception. Every test boots it, and booting registers the routes of every Filament resource and page. PHPUnit would make each test depend on each of them, and a change to one resource would run the whole suite. The package leaves the boot out of what PHPUnit records for a test and registers the service providers it loaded instead.

### How migrations are linked

PHPUnit decides which tests to run before any code of a test runs, and it has no place for an extension that says what a new file affects. So the extension writes one small file per table to `laravel-tables` in PHPUnit's cache directory, before PHPUnit selects the tests. Each file lists the migrations that touch the table, with a hash of each. A test registers the files of the tables it queried. A new or changed migration changes the file of each table it touches, and PHPUnit runs the tests that registered one of them.

A table without migrations, such as the table of a package, gets an empty file once a test queries it. The first migration that touches it then runs those tests.

Keep `laravel-tables` with the rest of the cache directory when you restore it in CI.

## Customizing

None of this is needed for a regular setup.

### Your TestCase already has `refreshApplication()`

The trait brings its own `refreshApplication()`, which boots the application without its coverage (see [What runs after a change](#what-runs-after-a-change)). Yours replaces it, so wrap your boot in `withoutBootCoverage()`:

```php
abstract class TestCase extends BaseTestCase
{
    use RunWithLaravelTia;

    protected function refreshApplication(): void
    {
        $this->withoutBootCoverage(function (): void {
            $this->app = $this->createApplication();

            // ...
        });
    }
}
```

Without it, every test is linked again to each class the boot runs, such as every Filament resource.

### Migrations outside `database/migrations`

The extension reads `database/migrations` next to `phpunit.xml`. List every directory the migrator runs when you have more. Globs work:

```xml
<extensions>
    <bootstrap class="Fruitcake\PhpUnitTia\Laravel\Extension">
        <parameter name="migrations" value="database/migrations,modules/*/database/migrations"/>
    </bootstrap>
</extensions>
```

A migration in a directory that is not listed changes no table file, so it runs no test.

### Choosing what is recorded

Recording is done by four collectors in `Fruitcake\PhpUnitTia\Laravel\Collectors`: `Views`, `Queries`, `Livewire` and `Inertia`. Livewire and Inertia do nothing when the package isn't installed. To leave one out or add your own, override `usedFileCollectors()`:

```php
use Fruitcake\PhpUnitTia\Laravel\Recorder;

abstract class TestCase extends BaseTestCase
{
    use RunWithLaravelTia;

    private static ?array $collectors = null;

    protected function usedFileCollectors(): array
    {
        return self::$collectors ??= [...Recorder::defaultCollectors(), new FixtureFiles];
    }
}
```

A collector implements `Collector`. `register()` runs once per test with that test's application; add each file the test uses to `$files`, as an absolute or project-relative path:

```php
use Fruitcake\PhpUnitTia\Laravel\Collectors\Collector;
use Fruitcake\PhpUnitTia\Laravel\UsedFiles;
use Illuminate\Contracts\Foundation\Application;

final class FixtureFiles implements Collector
{
    public function register(Application $app, UsedFiles $files): void
    {
        $app->make('events')->listen(FixtureLoaded::class, fn (FixtureLoaded $event) => $files->add($event->path));
    }
}
```

Return the same collector instances every time, as above, so a collector can keep what it reads between tests.

`tearDown()` hands the files to PHPUnit's `registerFixture()`. A file that no longer exists by then is left out.

## Installing before PHPUnit 14 is released

PHPUnit 14 lives on PHPUnit's `main` branch for now, and two packages every Laravel app installs do not allow it yet: `orchestra/testbench-core` conflicts with PHPUnit 13.5 and newer, and `nunomaduro/collision` with PHPUnit 14. Composer applies those conflicts to `14.0.x-dev` too, even behind an inline alias.

The `composer.json` of this package works around that for its own tests. It defines `phpunit/phpunit` as a package of its own that points at PHPUnit's `main` branch, and aliases it to 13.4.99. The requirements in that definition are a copy of PHPUnit's and need updating when PHPUnit changes them. An app that wants to try this has to copy the `repositories` entry and the `phpunit/phpunit` requirement.

Both go once PHPUnit 14 is tagged and Testbench and Collision allow it. The requirement then becomes `^14.0`.

`BootCoverage` calls into PHPUnit's internal `PHPUnit\Runner\CodeCoverage`, which PHPUnit may change without notice until 14.0 is final, and after.

## Caveats

- `RefreshDatabase` migrates and seeds once per process, before the first test's files are collected. No test is linked to the tables only the seeders touch. Seed in `setUp()` to link a test to them.
- Inertia pages are linked, not the JavaScript components they import. A PHP test sees which page renders, not what it looks like.
- Table names are read with regular expressions, not a SQL parser. A missed table means a test is not linked to its migrations, so keep a full run on your main branch.
- PHPUnit records per test method and compares file contents. A change to a comment in a migration or view runs its tests too.

## Testing

```shell
composer test
```

The end-to-end tests run the fixture app in `tests/Fixtures/app` with the real PHPUnit binary, so they need pcov or Xdebug. Without a coverage driver they are skipped.

## License

MIT
