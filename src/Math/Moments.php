<?php

declare(strict_types=1);

namespace Rasuvaeff\AbTesting\Stats\Math;

/**
 * One variant seen as a ratio of two per-participant sums. A plain mean is the ratio whose denominator
 * is one for every participant.
 *
 * @internal
 */
final readonly class Moments
{
    private function __construct(
        public int $participants,
        private float $sum,
        private float $squares,
        private float $denominator,
        private float $denominatorSquares,
        private float $products,
        private ?self $complement = null,
    ) {}

    /**
     * Share of participants who converted. Those who did not are events as well: 99% of 1000 is as thin
     * as 1% of 1000.
     */
    public static function rate(int $participants, int $converted): self
    {
        $rest = $participants - $converted;

        return new self(
            participants: $participants,
            sum: $converted,
            squares: $converted,
            denominator: $participants,
            denominatorSquares: $participants,
            products: $converted,
            complement: self::mean(participants: $participants, sum: $rest, squares: $rest),
        );
    }

    public static function mean(int $participants, float $sum, float $squares): self
    {
        return new self(
            participants: $participants,
            sum: $sum,
            squares: $squares,
            denominator: $participants,
            denominatorSquares: $participants,
            products: $sum,
        );
    }

    public static function ratio(
        int $participants,
        float $sum,
        float $squares,
        float $denominator,
        float $denominatorSquares,
        float $products,
    ): self {
        return new self(
            participants: $participants,
            sum: $sum,
            squares: $squares,
            denominator: $denominator,
            denominatorSquares: $denominatorSquares,
            products: $products,
        );
    }

    public function value(): ?float
    {
        return $this->denominator > 0.0 ? $this->sum / $this->denominator : null;
    }

    /**
     * Variance of one participant's contribution to the value, by the delta method.
     */
    public function variance(): float
    {
        $value = $this->sum / $this->denominator;
        $residuals = $this->squares - 2.0 * $value * $this->products + $value * $value * $this->denominatorSquares;
        $scale = (float) $this->participants / $this->denominator;

        return max(0.0, $residuals) / (float) ($this->participants - 1) * $scale * $scale;
    }

    /**
     * How many equal events carry the same information as the denominator: 200 orders by 200 people are
     * 200, the same orders by one person are 1.
     */
    public function denominatorEvents(): float
    {
        return self::effectiveEvents($this->denominator, $this->denominatorSquares);
    }

    /**
     * Effective events of both variants together, as many of them as the smaller variant is expected to
     * hold when nothing differs.
     */
    public function sharedEvents(self $other): float
    {
        $participants = $this->participants + $other->participants;

        if ($participants === 0) {
            return 0.0;
        }

        $events = self::effectiveEvents($this->sum + $other->sum, $this->squares + $other->squares)
            * (float) min($this->participants, $other->participants) / (float) $participants;

        return $this->complement instanceof self && $other->complement instanceof self
            ? min($events, $this->complement->sharedEvents($other->complement))
            : $events;
    }

    private static function effectiveEvents(float $sum, float $squares): float
    {
        return $squares > 0.0 ? $sum * $sum / $squares : 0.0;
    }
}
