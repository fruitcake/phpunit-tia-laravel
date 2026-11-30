<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel\Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

final class QueriesCollectorTest extends TestCase
{
    #[Test]
    public function it_links_the_file_of_every_table_a_test_queries(): void
    {
        DB::table('invoices')->insert(['total' => 10]);

        $linked = $this->linked();

        $this->assertContains(self::tableFile('invoices'), $linked);
        $this->assertContains(self::tableFile('_unreadable'), $linked);
        $this->assertNotContains(self::tableFile('users'), $linked);
        $this->assertNotContains(self::tableFile('payments'), $linked);
    }

    #[Test]
    public function the_file_of_a_table_lists_the_migrations_that_touch_it(): void
    {
        $invoices = (string) file_get_contents(self::tableFile('invoices'));

        $this->assertStringContainsString('2024_01_02_000000_create_invoices_table.php', $invoices);
        // The payments migration of a loadMigrationsFrom() path references invoices.
        $this->assertStringContainsString('2024_01_03_000000_create_payments_table.php', $invoices);
        $this->assertStringNotContainsString('create_users_table', $invoices);
    }

    #[Test]
    public function it_links_an_empty_file_for_a_table_without_migrations(): void
    {
        // The table of a package, whose migrations the extension is not told about.
        DB::statement('create temporary table media (id integer)');
        DB::table('media')->count();

        $this->assertContains(self::tableFile('media'), $this->linked());
        $this->assertSame('', file_get_contents(self::tableFile('media')));
    }

    #[Test]
    public function it_links_nothing_for_a_query_without_a_table(): void
    {
        DB::select('select * from sqlite_master');
        DB::select('select 1');

        $this->assertSame([], $this->linked());
    }
}
