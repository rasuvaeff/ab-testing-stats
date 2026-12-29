<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Support;

use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;

final readonly class ShopperGenerators
{
    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function one(): array
    {
        return ['shoppers' => self::shoppers(minSize: 0, maxSize: 60)];
    }

    /**
     * Rows of a control and of a variant, large enough for a verdict in most runs.
     *
     * @return array<string, ArbitraryInterface>
     */
    public static function pair(): array
    {
        return [
            'control' => self::shoppers(minSize: 60, maxSize: 200),
            'variant' => self::shoppers(minSize: 60, maxSize: 200),
            'scale' => Gen::intBetween(2, 1_000),
        ];
    }

    private static function shoppers(int $minSize, int $maxSize): ArbitraryInterface
    {
        return Gen::arrayOf(
            Gen::frequency([
                [1, Gen::tuple(Gen::elements([0]), Gen::elements([0]))],
                [2, Gen::tuple(Gen::intBetween(1, 9_999), Gen::intBetween(1, 4))],
            ]),
            minSize: $minSize,
            maxSize: $maxSize,
        );
    }
}
