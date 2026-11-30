<?php

declare(strict_types=1);

namespace Fruitcake\PhpUnitTia\Laravel\Tests\Support;

use SimpleXMLElement;

/**
 * Which tests of a fixture run PHPUnit ran, read from its JUnit log. A test
 * PHPUnit did not select is not in the log.
 */
final class Result
{
    /**
     * @param  list<string>  $ran  `Class::method` of each test that ran
     */
    private function __construct(
        public readonly array $ran,
        public readonly string $output,
        public readonly int $exitCode,
    ) {}

    public static function fromJunit(string $xml, string $output, int $exitCode): self
    {
        $ran = [];

        foreach ((new SimpleXMLElement($xml))->xpath('//testcase') ?: [] as $case) {
            $ran[] = substr((string) strrchr('\\'.$case['class'], '\\'), 1).'::'.$case['name'];
        }

        sort($ran);

        return new self($ran, $output, $exitCode);
    }
}
