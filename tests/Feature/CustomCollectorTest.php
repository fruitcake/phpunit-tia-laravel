<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel\Tests\Feature;

use Fruitcake\PhpUnitTia\Laravel\Collectors\Collector;
use Fruitcake\PhpUnitTia\Laravel\Collectors\Queries;
use Fruitcake\PhpUnitTia\Laravel\UsedFiles;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/**
 * A TestCase that adds a collector of its own and leaves the Views
 * collector out, through usedFileCollectors().
 */
final class CustomCollectorTest extends TestCase
{
    protected function usedFileCollectors(): array
    {
        return [new Queries(self::migrationFixtures()), new TranslationFiles];
    }

    #[Test]
    public function it_runs_the_collectors_the_test_case_chose(): void
    {
        __('invoices.title');
        view('partials.total')->render();
        DB::table('invoices')->count();

        $linked = $this->linked();

        $this->assertContains(self::tableFile('invoices'), $linked);
        $this->assertContains(self::app('lang/en/invoices.php'), $linked);
        $this->assertNotContains(self::app('resources/views/partials/total.blade.php'), $linked);
    }
}

/**
 * Example collector: the translation file of every group a test looks up.
 */
final class TranslationFiles implements Collector
{
    public function register(Application $app, UsedFiles $files): void
    {
        $app->afterResolving('translator', static function ($translator) use ($files): void {
            $translator->handleMissingKeysUsing(static function (string $key) use ($files): string {
                $files->add(__DIR__.'/../Fixtures/app/lang/en/'.explode('.', $key)[0].'.php');

                return $key;
            });
        });
    }
}
