<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel\Tests\Unit;

use Fruitcake\PhpUnitTia\Laravel\MigrationFixtures;
use Fruitcake\PhpUnitTia\Laravel\Tests\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MigrationFixturesTest extends TestCase
{
    use TemporaryProject;

    protected function setUp(): void
    {
        $this->setUpTemporaryProject();

        $this->write('database/migrations/2024_01_01_create_users_table.php', self::migration("Schema::create('users', fn () => null);"));
        $this->write('database/migrations/2024_01_02_create_pull_requests_table.php', self::migration("Schema::create('pull_requests', fn () => null);\nSchema::table('users', fn () => null);"));
        $this->write('database/migrations/2024_01_03_add_title_to_pull_requests.php', self::migration("Schema::table('pull_requests', fn () => null);"));
    }

    protected function tearDown(): void
    {
        $this->tearDownTemporaryProject();
    }

    #[Test]
    public function it_writes_one_file_per_table_with_the_migrations_that_touch_it(): void
    {
        $fixtures = $this->fixtures();
        $fixtures->write();

        $this->assertSame(['2024_01_01_create_users_table.php', '2024_01_02_create_pull_requests_table.php'], self::names($fixtures->fileFor('users')));
        $this->assertSame(['2024_01_02_create_pull_requests_table.php', '2024_01_03_add_title_to_pull_requests.php'], self::names($fixtures->fileFor('pull_requests')));
        $this->assertSame([], self::names($fixtures->unreadable()));
    }

    #[Test]
    public function a_new_migration_changes_only_the_files_of_its_tables(): void
    {
        $fixtures = $this->fixtures();
        $fixtures->write();
        $users = (string) file_get_contents($fixtures->fileFor('users'));
        $pullRequests = (string) file_get_contents($fixtures->fileFor('pull_requests'));

        $this->write('database/migrations/2024_02_01_add_status_to_pull_requests.php', self::migration("Schema::table('pull_requests', fn () => null);"));
        $this->write('database/migrations/2024_02_02_create_audits_table.php', self::migration("Schema::create('audits', fn () => null);"));
        $fixtures->write();

        $this->assertSame($users, file_get_contents($fixtures->fileFor('users')));
        $this->assertNotSame($pullRequests, file_get_contents($fixtures->fileFor('pull_requests')));
        // A file no test registered yet.
        $this->assertSame(['2024_02_02_create_audits_table.php'], self::names($fixtures->fileFor('audits')));
    }

    #[Test]
    public function a_changed_migration_changes_the_files_of_its_tables(): void
    {
        $fixtures = $this->fixtures();
        $fixtures->write();
        $before = (string) file_get_contents($fixtures->fileFor('pull_requests'));

        $this->write('database/migrations/2024_01_03_add_title_to_pull_requests.php', self::migration("Schema::table('pull_requests', fn (\$t) => \$t->string('title'));"));
        $fixtures->write();

        $this->assertNotSame($before, file_get_contents($fixtures->fileFor('pull_requests')));
    }

    #[Test]
    public function a_migration_it_cannot_read_goes_into_the_shared_file(): void
    {
        $this->write('database/migrations/2024_02_01_backfill.php', self::migration('Schema::table($this->table, fn () => null);'));
        $fixtures = $this->fixtures();
        $fixtures->write();

        $this->assertSame(['2024_02_01_backfill.php'], self::names($fixtures->unreadable()));
    }

    #[Test]
    public function the_file_of_a_table_no_migration_touches_any_more_is_emptied(): void
    {
        $fixtures = $this->fixtures();
        $fixtures->write();
        unlink($this->root.'/database/migrations/2024_01_02_create_pull_requests_table.php');
        unlink($this->root.'/database/migrations/2024_01_03_add_title_to_pull_requests.php');
        $fixtures->write();

        $this->assertSame('', file_get_contents($fixtures->fileFor('pull_requests')));
    }

    #[Test]
    public function a_table_without_migrations_gets_an_empty_file_that_its_first_migration_changes(): void
    {
        $fixtures = $this->fixtures();
        $fixtures->write();

        $this->assertSame('', file_get_contents($fixtures->fileFor('Media')));

        $this->write('database/migrations/2024_02_01_add_size_to_media.php', self::migration("Schema::table('media', fn () => null);"));
        $fixtures->write();

        $this->assertSame(['2024_02_01_add_size_to_media.php'], self::names($fixtures->fileFor('media')));
    }

    private function fixtures(): MigrationFixtures
    {
        return new MigrationFixtures($this->root.'/.phpunit.cache/laravel-tables', [$this->root.'/database/migrations']);
    }

    /**
     * @return list<string>
     */
    private static function names(string $file): array
    {
        return array_map(static fn (string $line): string => explode(' ', $line)[0], file($file, FILE_IGNORE_NEW_LINES) ?: []);
    }

    private static function migration(string $up): string
    {
        return "<?php\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        {$up}\n    }\n};\n";
    }
}
