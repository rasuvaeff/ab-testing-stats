<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * Difference between a variant and the control in units of the metric.
 *
 * @api
 */
final readonly class Interval
{
    public function __construct(
        public float $estimate,
        public float $lower,
        public float $upper,
    ) {}
}
