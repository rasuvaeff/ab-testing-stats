<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Support;

use Testo\Assert;

/**
 * Values computed by fixtures/reference.py with SciPy, independently of this package.
 */
final readonly class Reference
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function cases(string $section): array
    {
        return self::read('reference.json')[$section];
    }

    /**
     * @return array<string, mixed>
     */
    public static function read(string $file): array
    {
        $json = file_get_contents(\dirname(__DIR__, 2) . '/fixtures/' . $file);

        return json_decode($json, associative: true, flags: \JSON_THROW_ON_ERROR);
    }

    public static function assertClose(float $actual, float $expected, float $tolerance): void
    {
        Assert::true(
            abs($actual - $expected) <= $tolerance * max(1.0, abs($expected)),
            sprintf('%.17g is not within %g of %.17g', $actual, $tolerance, $expected),
        );
    }

    /**
     * For values far from one, where an absolute tolerance would hide everything.
     */
    public static function assertRelativelyClose(float $actual, float $expected, float $tolerance): void
    {
        Assert::true(
            abs($actual - $expected) <= $tolerance * abs($expected),
            sprintf('%.17g is not within a relative %g of %.17g', $actual, $tolerance, $expected),
        );
    }
}
