<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests;

use Rasuvaeff\AbTesting\Stats\ConversionData;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(ConversionData::class)]
final class ConversionDataTest
{
    #[DataProvider('validProvider')]
    public function keepsWhatItWasGiven(int $participants, int $converted): void
    {
        $data = new ConversionData(variant: 'green', participants: $participants, converted: $converted);

        Assert::same([$data->variant, $data->participants, $data->converted], ['green', $participants, $converted]);
    }

    public static function validProvider(): iterable
    {
        yield 'some' => [100, 7];
        yield 'none' => [100, 0];
        yield 'everyone' => [100, 100];
        yield 'nobody came' => [0, 0];
    }

    #[DataProvider('invalidProvider')]
    public function rejectsImpossibleCounts(int $participants, int $converted, string $message): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage($message);

        new ConversionData(variant: 'green', participants: $participants, converted: $converted);
    }

    public static function invalidProvider(): iterable
    {
        yield 'more conversions than people' => [10, 11, 'Converted participants of variant "green" must be between 0 and 10, got 11'];
        yield 'negative conversions' => [10, -1, 'Converted participants of variant "green" must be between 0 and 10, got -1'];
        yield 'negative participants' => [-1, 0, 'Participants of variant "green" must not be negative'];
    }
}
