<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel\Collectors;

use Fruitcake\PhpUnitTia\Laravel\MigrationFixtures;
use Fruitcake\PhpUnitTia\Laravel\Tables;
use Fruitcake\PhpUnitTia\Laravel\UsedFiles;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\QueryExecuted;

/**
 * The MigrationFixtures file of every table a test queries. No line of a
 * migration runs inside a test, yet a migration that changes a table can
 * break any test using that table. A test that queries a table also depends
 * on the migrations that could not be read.
 */
final class Queries implements Collector
{
    /** @var array<string, list<string>> SQL => tables */
    private array $tables = [];

    public function __construct(private ?MigrationFixtures $fixtures = null) {}

    public function register(Application $app, UsedFiles $files): void
    {
        $fixtures = $this->fixtures ??= MigrationFixtures::forRun();

        if ($fixtures === null) {
            return;
        }

        $app->make('events')->listen(QueryExecuted::class, function (QueryExecuted $query) use ($files, $fixtures): void {
            $tables = $this->tables[$query->sql] ??= Tables::fromSql($query->sql);

            if ($tables !== []) {
                $files->add($fixtures->unreadable(), ...array_map($fixtures->fileFor(...), $tables));
            }
        });
    }
}
