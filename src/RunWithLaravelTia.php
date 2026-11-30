<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel;

/**
 * Everything a Laravel base TestCase needs for PHPUnit's test impact
 * analysis: RecordsUsedFiles, which records the views, tables, Livewire
 * components and Inertia pages each test uses.
 */
trait RunWithLaravelTia
{
    use RecordsUsedFiles;
}
