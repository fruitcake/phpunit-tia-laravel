<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel\Tests\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * A copy of tests/Fixtures/app, run with the real PHPUnit binary and a
 * coverage driver.
 *
 * The fixture shares this package's vendor/ through a symlink, so it runs
 * against the working copy of the package.
 */
final class Project
{
    private const string FIXTURE = __DIR__.'/../Fixtures/app';

    private function __construct(public readonly string $path) {}

    /**
     * A copy of the fixture, without test impact data yet.
     */
    public static function make(): self
    {
        $project = new self(self::temporaryDirectory());

        self::run(['cp', '-R', self::FIXTURE.'/.', $project->path]);
        symlink(dirname(__DIR__, 2).'/vendor', $project->path.'/vendor');

        return $project;
    }

    /**
     * An independent copy of this project, test impact data included.
     */
    public function clone(): self
    {
        $clone = new self(self::temporaryDirectory());

        self::run(['cp', '-a', $this->path.'/.', $clone->path]);

        return $clone;
    }

    public function write(string $relative, string $contents): void
    {
        $path = $this->path.'/'.$relative;

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, $contents);
    }

    public function read(string $relative): string
    {
        return (string) file_get_contents($this->path.'/'.$relative);
    }

    /**
     * A full run that records test impact data.
     */
    public function record(): Result
    {
        return $this->phpunit('--record-test-impact-data');
    }

    /**
     * A run of only the tests that what changed since the recording can affect.
     */
    public function onlyImpacted(): Result
    {
        return $this->phpunit('--only-impacted');
    }

    public function phpunit(string ...$arguments): Result
    {
        $junit = $this->path.'/storage/junit.xml';
        @unlink($junit);

        $process = new Process(
            [
                PHP_BINARY,
                '-d', 'pcov.enabled=1',
                '-d', 'pcov.directory='.$this->path,
                '-d', 'xdebug.mode=coverage',
                $this->path.'/vendor/bin/phpunit',
                '--log-junit', $junit,
                ...$arguments,
            ],
            $this->path,
            ['PARATEST' => false],
        );

        $process->setTimeout(120.0);
        $process->run();

        $output = $process->getOutput().$process->getErrorOutput();

        if (! is_file($junit)) {
            throw new RuntimeException("PHPUnit wrote no JUnit log:\n".$output);
        }

        return Result::fromJunit((string) file_get_contents($junit), $output, (int) $process->getExitCode());
    }

    public function destroy(): void
    {
        self::run(['rm', '-rf', $this->path]);
    }

    public static function coverageDriverAvailable(): bool
    {
        return extension_loaded('pcov') || extension_loaded('xdebug');
    }

    /**
     * @param  list<string>  $command
     */
    private static function run(array $command, ?string $cwd = null): void
    {
        $process = new Process($command, $cwd);
        $process->mustRun();
    }

    private static function temporaryDirectory(): string
    {
        $path = sys_get_temp_dir().'/phpunit-tia-laravel-'.bin2hex(random_bytes(6));
        mkdir($path, 0755, true);

        return (string) realpath($path);
    }
}
