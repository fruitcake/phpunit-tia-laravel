<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel\Tests\Feature;

use Fruitcake\PhpUnitTia\Laravel\Collectors\Queries;
use Fruitcake\PhpUnitTia\Laravel\MigrationFixtures;
use Fruitcake\PhpUnitTia\Laravel\Recorder;
use Fruitcake\PhpUnitTia\Laravel\RecordsUsedFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Testbench;

/**
 * A Laravel application on the views, migrations, Livewire components and
 * Inertia pages of tests/Fixtures/app, recording as a run that records test
 * impact data would.
 */
abstract class TestCase extends Testbench
{
    use RecordsUsedFiles;
    use RefreshDatabase;

    protected const string APP = __DIR__.'/../Fixtures/app';

    protected const string MODULE_MIGRATIONS = __DIR__.'/../Fixtures/module-migrations';

    /** Where this run's MigrationFixtures are, as Extension::bootstrap() writes them. */
    protected static string $fixtures;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$fixtures = sys_get_temp_dir().'/phpunit-tia-laravel-fixtures-'.getmypid();

        self::migrationFixtures()->write();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->beforeTestIsPrepared();
    }

    protected function shouldRecordUsedFiles(): bool
    {
        return true;
    }

    protected function usedFileCollectors(): array
    {
        return array_map(
            static fn (object $collector): object => $collector instanceof Queries ? new Queries(self::migrationFixtures()) : $collector,
            Recorder::defaultCollectors(),
        );
    }

    protected static function migrationFixtures(): MigrationFixtures
    {
        return new MigrationFixtures(self::$fixtures, [(string) realpath(self::APP.'/database/migrations'), (string) realpath(self::MODULE_MIGRATIONS)]);
    }

    /** The MigrationFixtures file of a table. */
    protected static function tableFile(string $table): string
    {
        return (string) realpath(self::$fixtures.'/'.$table.'.txt');
    }

    /** What a test's own setUp() would do, after the application is created. */
    protected function beforeTestIsPrepared(): void {}

    protected function getPackageProviders($app): array
    {
        // Both are optional; CI also runs the suite without them.
        return array_values(array_filter(
            [LivewireServiceProvider::class, InertiaServiceProvider::class],
            class_exists(...),
        ));
    }

    protected function defineEnvironment($app): void
    {
        $root = (string) realpath(self::APP);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('view.paths', [$root.'/resources/views']);
        $app['config']->set('livewire.component_locations', [$root.'/resources/views/components']);
        $app['config']->set('livewire.component_namespaces', ['pages' => $root.'/resources/views/pages']);
        $app['config']->set('inertia.pages.paths', [$root.'/resources/js/pages']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom((string) realpath(self::APP.'/database/migrations'));
        $this->loadMigrationsFrom((string) realpath(self::MODULE_MIGRATIONS));
    }

    /**
     * What the test linked so far, as tearDown() registers it.
     *
     * @return list<string> real paths
     */
    protected function linked(): array
    {
        $this->registerUsedFiles(...$this->usedFiles?->all() ?? []);

        return $this->registeredFixtures();
    }

    /**
     * @param  list<string>  $files  paths in the fixture app
     */
    protected function assertLinked(array $files): void
    {
        $linked = $this->linked();

        foreach ($files as $file) {
            $this->assertContains(self::app($file), $linked);
        }
    }

    protected static function app(string $relative): string
    {
        return (string) realpath(self::APP.'/'.$relative);
    }
}
