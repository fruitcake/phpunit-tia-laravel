<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel;

use Closure;
use Fruitcake\PhpUnitTia\Laravel\Collectors\Collector;

/**
 * Laravel calls setUpRecordsUsedFiles() once the application of each test is
 * created, and the hooks it installs collect the views the test renders, the
 * tables it queries, and the Livewire components and Inertia pages it
 * renders. Everything from setUp() to tearDown() counts. tearDown()
 * registers them as fixtures of the test, which PHPUnit records with what
 * the test executed.
 *
 * Booting the application is left out of the coverage, and the service
 * providers it loaded are linked instead; see BootCoverage.
 */
trait RecordsUsedFiles
{
    private ?UsedFiles $usedFiles = null;

    protected function setUpRecordsUsedFiles(): void
    {
        $this->usedFiles = $this->shouldRecordUsedFiles()
            ? Recorder::record($this->app, $this->usedFileCollectors())
            : null;

        $this->usedFiles?->add(...BootCoverage::serviceProviders($this->app));
    }

    protected function refreshApplication(): void
    {
        $this->withoutBootCoverage(parent::refreshApplication(...));
    }

    /**
     * Boots the application without its coverage; see BootCoverage. A
     * TestCase with a refreshApplication() of its own wraps its boot in this.
     *
     * @param  Closure(): void  $boot
     */
    protected function withoutBootCoverage(Closure $boot): void
    {
        if (! $this->shouldRecordUsedFiles()) {
            $boot();

            return;
        }

        BootCoverage::leaveOut($this, $boot);
    }

    protected function tearDownRecordsUsedFiles(): void
    {
        if ($this->usedFiles !== null) {
            $this->registerUsedFiles(...$this->usedFiles->all());
        }

        $this->usedFiles = null;
    }

    /**
     * Only a run that records needs the files.
     */
    protected function shouldRecordUsedFiles(): bool
    {
        return Recorder::isRecording();
    }

    /**
     * Override to add a collector of your own, or to leave one out. Return
     * the same instances every time to let them keep what they read.
     *
     * @return list<Collector>
     */
    protected function usedFileCollectors(): array
    {
        return Recorder::defaultCollectors();
    }

    /**
     * Registers the files as fixtures of the test, which PHPUnit records
     * with what the test executed. A file that is gone by now is left out:
     * PHPUnit warns about a fixture that does not exist.
     */
    protected function registerUsedFiles(string ...$files): void
    {
        $this->registerFixture(...array_values(array_filter($files, file_exists(...))));
    }
}
