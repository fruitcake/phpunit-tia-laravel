<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel\Tests\Feature;

use Fruitcake\PhpUnitTia\Laravel\Recorder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\TextUI\Configuration\Registry;

final class RecordsUsedFilesTest extends TestCase
{
    protected function beforeTestIsPrepared(): void
    {
        // A seeder, factory or request in setUp().
        DB::table('users')->insert(['name' => 'Seeded']);
        view('partials.total')->render();
    }

    #[Test]
    public function it_keeps_what_set_up_used(): void
    {
        $this->assertLinked(['resources/views/partials/total.blade.php']);
        $this->assertContains(self::tableFile('users'), $this->linked());
    }

    #[Test]
    public function it_links_each_file_once(): void
    {
        view('partials.total')->render();
        view('partials.total')->render();

        $this->assertSame(array_values(array_unique($this->linked())), $this->linked());
        $this->assertCount(1, array_keys($this->linked(), self::app('resources/views/partials/total.blade.php'), true));
    }

    #[Test]
    public function it_registers_the_files_as_fixtures_in_tear_down(): void
    {
        view('users.index')->render();

        $this->assertNotContains(self::app('resources/views/users/index.blade.php'), $this->registeredFixtures(), 'nothing is registered before tearDown()');

        $this->tearDownRecordsUsedFiles();

        $this->assertContains(self::app('resources/views/users/index.blade.php'), $this->registeredFixtures());
    }

    #[Test]
    public function it_leaves_out_a_file_that_is_gone(): void
    {
        $this->registerUsedFiles(self::APP.'/resources/views/gone.blade.php');

        $this->assertSame([], $this->registeredFixturesThatCannotBeResolved());
    }

    #[Test]
    public function only_a_recording_run_records(): void
    {
        $this->assertSame(Registry::get()->recordTestImpactData(), Recorder::isRecording());
    }

    #[Test]
    public function the_default_collectors_are_created_once(): void
    {
        $this->assertSame(Recorder::defaultCollectors(), Recorder::defaultCollectors());
    }
}
