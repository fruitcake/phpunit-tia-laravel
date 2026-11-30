<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel;

use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\Registry;
use Throwable;

/**
 * One file per table, listing the migrations that touch it with a hash of
 * each. A test registers the files of the tables it queried as fixtures, so
 * a new or changed migration changes the file of each table it touches and
 * runs exactly the tests that queried one of them. A migration of a new
 * table writes a file that no test registered, so it runs no test.
 *
 * A table no migration touches, such as the table of a package, gets an
 * empty file once a test queries it: the first migration that touches it
 * then changes that file.
 *
 * A migration whose tables cannot all be read goes into one more file,
 * which every test that uses the database registers.
 *
 * PHPUnit has no place for an extension that decides what a new file
 * affects, so the files have to be written before PHPUnit selects the tests
 * to run; Extension::bootstrap() does that. They live in PHPUnit's cache
 * directory, next to the test impact data that refers to them, so that a
 * cache restored in CI brings them along.
 */
final class MigrationFixtures
{
    public const string DIRECTORY = 'laravel-tables';

    private const string UNREADABLE = '_unreadable';

    /**
     * @param  list<string>  $migrationDirectories  absolute directories, as the migrator runs them
     */
    public function __construct(
        private readonly string $directory,
        private readonly array $migrationDirectories = [],
    ) {}

    /**
     * The files of this PHPUnit run, or null when it has no cache directory;
     * PHPUnit records no test impact data without one.
     *
     * @param  list<string>  $migrationDirectories
     */
    public static function forRun(?Configuration $configuration = null, array $migrationDirectories = []): ?self
    {
        try {
            $configuration ??= Registry::get();
        } catch (Throwable) {
            // Not inside a PHPUnit run that has a configuration.
            return null;
        }

        if (! $configuration->hasCacheDirectory()) {
            return null;
        }

        return new self(rtrim($configuration->cacheDirectory(), '/').'/'.self::DIRECTORY, $migrationDirectories);
    }

    /**
     * The file of a table, created empty when no migration touches it yet.
     */
    public function fileFor(string $table): string
    {
        $file = $this->path($table);

        if (! is_file($file)) {
            $this->put($file, '');
        }

        return $file;
    }

    /**
     * The file of the migrations whose tables could not all be read.
     */
    public function unreadable(): string
    {
        return $this->fileFor(self::UNREADABLE);
    }

    public function write(): void
    {
        $byTable = [];

        foreach ($this->migrationDirectories as $directory) {
            foreach (glob(rtrim($directory, '/').'/*.php') ?: [] as $file) {
                $source = (string) file_get_contents($file);
                $migration = MigrationSource::parse($source);
                $line = basename($file).' '.hash('xxh128', $source);

                foreach ($migration->complete ? $migration->tables : [self::UNREADABLE] as $table) {
                    $byTable[$this->path((string) $table)][] = $line;
                }
            }
        }

        // The file of a table no migration touches any more is emptied, not
        // removed: a test that registered it still has to see the change.
        foreach (glob($this->directory.'/*.txt') ?: [] as $file) {
            $byTable[$file] ??= [];
        }

        foreach ($byTable as $file => $lines) {
            sort($lines);

            $this->put($file, implode('', array_map(static fn (string $line): string => $line."\n", $lines)));
        }
    }

    private function path(string $table): string
    {
        return $this->directory.'/'.rawurlencode(strtolower($table)).'.txt';
    }

    /**
     * PHPUnit compares contents, so rewriting the same contents changes
     * nothing for it; the file is left alone anyway.
     */
    private function put(string $file, string $contents): void
    {
        if (! is_dir($this->directory)) {
            @mkdir($this->directory, 0755, true);
        }

        if (! is_file($file) || file_get_contents($file) !== $contents) {
            file_put_contents($file, $contents, LOCK_EX);
        }
    }
}
