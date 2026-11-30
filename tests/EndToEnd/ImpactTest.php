<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel\Tests\EndToEnd;

use Fruitcake\PhpUnitTia\Laravel\Tests\Support\Project;
use Fruitcake\PhpUnitTia\Laravel\Tests\Support\Result;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Runs the fixture app's suite with the real PHPUnit binary and a coverage
 * driver: one full run records the test impact data, then each test changes
 * the project and checks which of the fixture's tests `--only-impacted`
 * runs.
 *
 * Fixture tests: InvoiceTest shows invoices/show (which includes
 * partials/total) in one test and queries `invoices` in the other; UserTest
 * renders users/index (which uses <x-avatar>) and queries `users`;
 * SeededTest touches `users` only in setUp(); LivewireTest renders a
 * single-file and a multi-file Livewire component; InertiaTest renders the
 * Invoices/Show page; CalculatorTest covers app/Calculator.php only.
 * AdminServiceProvider registers the routes of InvoiceResource in every
 * test, and AdminTest is the only test that opens one. Every test extends
 * tests/TestCase.php.
 */
#[Group('end-to-end')]
final class ImpactTest extends TestCase
{
    private const array INVOICE_TABLE_TESTS = ['InvoiceTest::it_stores_an_invoice'];

    private const array USER_TABLE_TESTS = ['SeededTest::it_has_a_seeded_user', 'UserTest::it_lists_users'];

    private const array ALL = [
        'AdminTest::it_lists_invoices', 'CalculatorTest::it_adds', 'InertiaTest::it_renders_the_invoice_page',
        'InvoiceTest::it_shows_an_invoice', 'InvoiceTest::it_stores_an_invoice', 'LivewireTest::it_counts',
        'LivewireTest::it_steps', 'SeededTest::it_has_a_seeded_user', 'UserTest::it_lists_users',
    ];

    private static ?Project $recorded = null;

    private Project $project;

    public static function setUpBeforeClass(): void
    {
        if (! Project::coverageDriverAvailable()) {
            return;
        }

        self::$recorded = Project::make();
        $result = self::$recorded->record();

        self::assertSame(0, $result->exitCode, $result->output);
        self::assertSame(self::ALL, $result->ran, $result->output);
    }

    public static function tearDownAfterClass(): void
    {
        self::$recorded?->destroy();
        self::$recorded = null;
    }

    protected function setUp(): void
    {
        if (self::$recorded === null) {
            $this->markTestSkipped('Needs pcov or Xdebug to record test impact data.');
        }

        $this->project = self::$recorded->clone();
    }

    protected function tearDown(): void
    {
        if (isset($this->project)) {
            $this->project->destroy();
        }
    }

    #[Test]
    public function nothing_runs_without_changes(): void
    {
        $this->assertRan([]);
    }

    #[Test]
    public function a_changed_partial_runs_the_tests_that_rendered_it(): void
    {
        $this->project->write('resources/views/partials/total.blade.php', "<p>Total due</p>\n");

        $this->assertRan(['InvoiceTest::it_shows_an_invoice']);
    }

    #[Test]
    public function a_changed_component_runs_the_tests_that_rendered_it(): void
    {
        $this->project->write('resources/views/components/avatar.blade.php', "<img alt=\"avatar\" class=\"round\">\n");

        $this->assertRan(['UserTest::it_lists_users']);
    }

    #[Test]
    public function a_new_partial_runs_the_tests_of_the_view_that_was_changed_to_include_it(): void
    {
        $this->project->write('resources/views/partials/discount.blade.php', "<p>Discount</p>\n");

        // Nothing uses it yet, and PHPUnit does not watch resources/views.
        $this->assertRan([]);

        $this->project->write('resources/views/users/index.blade.php', $this->project->read('resources/views/users/index.blade.php')."@include('partials.discount')\n");

        $this->assertRan(['UserTest::it_lists_users']);
    }

    #[Test]
    public function a_changed_migration_runs_the_tests_that_query_its_table(): void
    {
        $this->project->write('database/migrations/2024_01_02_000000_create_invoices_table.php', str_replace(
            "\$table->integer('total');",
            "\$table->integer('total')->default(0);",
            $this->project->read('database/migrations/2024_01_02_000000_create_invoices_table.php'),
        ));

        $this->assertRan(self::INVOICE_TABLE_TESTS);
    }

    #[Test]
    public function a_new_migration_runs_the_tests_that_query_its_table(): void
    {
        $this->project->write('database/migrations/2024_02_01_000000_add_paid_to_invoices.php', self::migration(
            "Schema::table('invoices', function (Blueprint \$table) { \$table->boolean('paid')->default(false); });",
        ));

        $this->assertRan(self::INVOICE_TABLE_TESTS);
    }

    #[Test]
    public function a_new_migration_with_a_foreign_key_runs_the_tests_of_both_tables(): void
    {
        $this->project->write('database/migrations/2024_02_01_000000_add_user_to_invoices.php', self::migration(
            "Schema::table('invoices', function (Blueprint \$table) { \$table->foreignId('user_id')->nullable()->constrained(); });",
        ));

        $this->assertRan([...self::INVOICE_TABLE_TESTS, ...self::USER_TABLE_TESTS]);
    }

    #[Test]
    public function a_migration_of_a_new_table_runs_nothing(): void
    {
        $this->project->write('database/migrations/2024_02_01_000000_create_payments_table.php', self::migration(
            "Schema::create('payments', function (Blueprint \$table) { \$table->id(); });",
        ));

        $this->assertRan([]);
    }

    #[Test]
    public function a_migration_it_cannot_read_completely_runs_every_test_that_uses_the_database(): void
    {
        $this->project->write('database/migrations/2024_02_01_000000_create_audits_table.php', self::migration(
            "Schema::create('audits', function (Blueprint \$table) { \$table->id(); });\n"
            ."        Schema::table(\$this->table, function (Blueprint \$table) { \$table->string('note')->nullable(); });",
            'protected string $table = \'users\';',
        ));

        $this->assertRan([...self::INVOICE_TABLE_TESTS, ...self::USER_TABLE_TESTS]);
    }

    #[Test]
    public function a_table_used_only_in_set_up_is_linked_too(): void
    {
        $this->project->write('database/migrations/2024_02_01_000000_add_email_to_users.php', self::migration(
            "Schema::table('users', function (Blueprint \$table) { \$table->string('email')->nullable(); });",
        ));

        $this->assertRan(self::USER_TABLE_TESTS);
    }

    #[Test]
    public function a_changed_livewire_single_file_component_runs_the_tests_that_rendered_it(): void
    {
        $this->project->write('resources/views/components/⚡counter.blade.php', str_replace(
            '<div>',
            '<div class="counter">',
            $this->project->read('resources/views/components/⚡counter.blade.php'),
        ));

        $this->assertRan(['LivewireTest::it_counts']);
    }

    #[Test]
    public function a_changed_livewire_multi_file_component_script_runs_the_tests_that_rendered_it(): void
    {
        $this->project->write('resources/views/components/⚡stepper/stepper.js', "export default { step: 2 }\n");

        $this->assertRan(['LivewireTest::it_steps']);
    }

    #[Test]
    public function a_changed_inertia_page_runs_the_tests_that_rendered_it(): void
    {
        $this->project->write('resources/js/pages/Invoices/Show.vue', "<template><h1>Invoice #1</h1></template>\n");

        $this->assertRan(['InertiaTest::it_renders_the_invoice_page']);
    }

    #[Test]
    public function a_new_file_in_a_watched_directory_runs_every_test(): void
    {
        $this->project->write('config/billing.php', "<?php\n\nreturn ['currency' => 'EUR'];\n");

        $this->assertRan(self::ALL);
    }

    #[Test]
    public function a_changed_base_test_case_runs_every_test_that_extends_it(): void
    {
        $this->project->write('tests/TestCase.php', str_replace(
            'use RunWithLaravelTia;',
            "use RunWithLaravelTia;\n\n    protected bool \$seed = false;",
            $this->project->read('tests/TestCase.php'),
        ));

        $this->assertRan(self::ALL);
    }

    #[Test]
    public function a_changed_enum_without_executable_lines_runs_every_test(): void
    {
        // No test executes a line of app/Enums/Rounding.php, so PHPUnit
        // knows nothing about what a change to it affects.
        $this->project->write('app/Enums/Rounding.php', str_replace(
            "case Down = 'down';",
            "case Down = 'down';\n    case Even = 'even';",
            $this->project->read('app/Enums/Rounding.php'),
        ));

        $this->assertStringContainsString('no test is recorded as depending on it', $this->assertRan(self::ALL)->output);
    }

    #[Test]
    public function a_changed_class_runs_the_tests_that_cover_it(): void
    {
        $this->project->write('app/Calculator.php', str_replace('$a + $b', '$b + $a', $this->project->read('app/Calculator.php')));

        $this->assertRan(['CalculatorTest::it_adds']);
    }

    #[Test]
    public function a_class_the_application_runs_while_it_boots_runs_only_the_tests_that_use_it(): void
    {
        $this->project->write('app/Admin/InvoiceResource.php', str_replace(
            "return 'Invoices';",
            "return 'Invoices overview';",
            $this->project->read('app/Admin/InvoiceResource.php'),
        ));

        $this->assertRan(['AdminTest::it_lists_invoices']);
    }

    #[Test]
    public function a_changed_service_provider_runs_every_test_that_boots_the_application(): void
    {
        $this->project->write('app/Providers/AdminServiceProvider.php', str_replace(
            'InvoiceResource::routes();',
            "InvoiceResource::routes();\n\n        \\Illuminate\\Support\\Facades\\Route::get('/admin', fn () => 'Admin');",
            $this->project->read('app/Providers/AdminServiceProvider.php'),
        ));

        $this->assertRan(self::ALL);
    }

    /**
     * @param  list<string>  $expected
     */
    private function assertRan(array $expected): Result
    {
        sort($expected);
        $expected = array_values(array_unique($expected));
        $result = $this->project->onlyImpacted();

        $this->assertSame(0, $result->exitCode, $result->output);
        $this->assertSame($expected, $result->ran, $result->output);

        return $result;
    }

    private static function migration(string $up, string $properties = ''): string
    {
        return <<<PHP
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            {$properties}

            public function up(): void
            {
                {$up}
            }
        };
        PHP;
    }
}
