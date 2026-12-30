<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Tests\Support;

use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Seeded stream of visitors: the same tests in every run and on every PHP version.
 */
final readonly class SimulatedVisitors
{
    private Randomizer $random;

    public function __construct(int $seed)
    {
        $this->random = new Randomizer(new Xoshiro256StarStar($seed));
    }

    /**
     * How many of the visitors convert. Jumps from one conversion to the next instead of asking everybody.
     */
    public function converted(int $visitors, float $rate): int
    {
        $converted = 0;

        for ($visitor = $this->gap($rate); $visitor < $visitors; $visitor += 1 + $this->gap($rate)) {
            ++$converted;
        }

        return $converted;
    }

    /**
     * How a batch of visitors falls to the variants: each variant takes a binomial part of those left.
     *
     * @param non-empty-array<array-key, int|float> $weights variant => weight of the real split
     *
     * @return non-empty-array<array-key, int> variant => visitors
     */
    public function split(int $visitors, array $weights): array
    {
        $rest = array_sum($weights);
        $batch = [];

        foreach ($weights as $variant => $weight) {
            $batch[$variant] = $weight < $rest ? $this->converted($visitors, $weight / $rest) : $visitors;
            $visitors -= $batch[$variant];
            $rest -= $weight;
        }

        return $batch;
    }

    /**
     * Log-normal order amount in minor units with a median of 20.00.
     */
    public function amount(float $sigma): int
    {
        $normal = sqrt(-2.0 * log($this->uniform())) * cos(2.0 * M_PI * $this->uniform());

        return (int) round(2_000.0 * exp($sigma * $normal));
    }

    private function gap(float $rate): int
    {
        return (int) (log($this->uniform()) / log(1.0 - $rate));
    }

    private function uniform(): float
    {
        return 1.0 - $this->random->nextFloat();
    }
}
