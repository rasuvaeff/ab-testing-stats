<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats;

/**
 * One variant of a conversion metric. A participant converts once or not at all, repeated conversions
 * of the same participant are not counted again.
 *
 * @api
 */
final readonly class ConversionData
{
    /**
     * @param int $participants participants whose attribution window has closed, converted or not
     */
    public function __construct(
        public string $variant,
        public int $participants,
        public int $converted,
    ) {
        if ($participants < 0) {
            throw new \InvalidArgumentException(sprintf('Participants of variant "%s" must not be negative', $variant));
        }

        if ($converted < 0 || $converted > $participants) {
            throw new \InvalidArgumentException(sprintf(
                'Converted participants of variant "%s" must be between 0 and %d, got %d',
                $variant,
                $participants,
                $converted,
            ));
        }
    }
}
