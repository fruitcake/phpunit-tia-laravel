<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel;

use PHPUnit\Runner\Extension\Extension as PhpunitExtension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * Writes the MigrationFixtures before PHPUnit selects the tests to run.
 *
 *     <extensions>
 *         <bootstrap class="Fruitcake\PhpUnitTia\Laravel\Extension">
 *             <parameter name="migrations" value="database/migrations,modules/*\/database/migrations"/>
 *         </bootstrap>
 *     </extensions>
 *
 * `migrations` lists every directory the migrator runs, relative to
 * phpunit.xml; globs work. It defaults to database/migrations.
 */
final class Extension implements PhpunitExtension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $root = $configuration->hasConfigurationFile() ? dirname($configuration->configurationFile()) : (string) getcwd();
        $paths = $parameters->has('migrations') ? explode(',', $parameters->get('migrations')) : ['database/migrations'];
        $directories = [];

        foreach ($paths as $path) {
            $path = trim($path);
            $pattern = str_starts_with($path, '/') ? $path : $root.'/'.$path;
            $directories = [...$directories, ...(glob(rtrim($pattern, '/'), GLOB_ONLYDIR) ?: [])];
        }

        MigrationFixtures::forRun($configuration, $directories)?->write();
    }
}
