<?php

declare(strict_types=1);

use Rasuvaeff\AbTesting\Stats\ConversionData;
use Rasuvaeff\AbTesting\Stats\Report;
use Rasuvaeff\AbTesting\Stats\RevenueData;
use Rasuvaeff\AbTesting\Stats\TestAnalysis;
use Rasuvaeff\AbTesting\Stats\TestPlan;

require dirname(__DIR__) . '/vendor/autoload.php';

// Before the start: how many participants does the test need? This is the size for the purchase metric,
// forRevenue() gives the one for net revenue, and a real test takes the larger of the two.
$sized = TestPlan::forConversion(
    control: 'control',
    weights: ['control' => 1, 'green' => 1],
    decidingMetrics: ['purchase', 'net_revenue'],
    baselineRate: 0.03,
    minimalLift: 0.15,
);
printf("Planned: %d participants, %s\n", $sized->plannedParticipants, json_encode($sized->participantsPerVariant()));

// Store these five values with the test and build the same plan at every look.
$plan = new TestPlan(
    control: 'control',
    weights: ['control' => 1, 'green' => 1],
    plannedParticipants: $sized->plannedParticipants,
    decidingMetrics: ['purchase', 'net_revenue'],
    errorLevel: 0.05,
);

$show = static function (string $title, Report $report): void {
    printf("\n%s\n  split as planned: %s (p = %.3g)\n", $title, $report->sampleRatio->passed ? 'yes' : 'NO', $report->sampleRatio->pValue);

    foreach ($report->comparisons as $variant => $comparison) {
        printf("  %s: %s%s\n", $variant, $comparison->outcome->value, $comparison->reason === null ? '' : ', ' . $comparison->reason->value);

        if ($comparison->difference !== null) {
            printf(
                "  difference %+.4f, between %+.4f and %+.4f%s\n",
                $comparison->difference->estimate,
                $comparison->difference->lower,
                $comparison->difference->upper,
                // no lift when the control has nothing to relate to: a rate or a revenue of zero
                $comparison->lift === null ? '' : sprintf(', lift %+.1f%%', 100 * $comparison->lift),
            );
        }
    }
};

$looks = [
    'Day 2' => [2_000, 55, 71],
    'Day 14' => [30_000, 905, 1_010],
    'Day 30' => [70_000, 2_104, 2_465],
];

foreach ($looks as $title => [$participants, $control, $green]) {
    $analysis = new TestAnalysis(plan: $plan, assigned: ['control' => $participants + 500, 'green' => $participants + 480]);
    $show($title . ', purchase', $analysis->conversion(metric: 'purchase', variants: [
        new ConversionData(variant: 'control', participants: $participants, converted: $control),
        new ConversionData(variant: 'green', participants: $participants, converted: $green),
    ]));
}

// A redirect that loses visitors of one variant: no verdict, however good the numbers are.
$show('Broken split, purchase', (new TestAnalysis(plan: $plan, assigned: ['control' => 70_000, 'green' => 66_000]))
    ->conversion(metric: 'purchase', variants: [
        new ConversionData(variant: 'control', participants: 70_000, converted: 2_104),
        new ConversionData(variant: 'green', participants: 66_000, converted: 2_465),
    ]));

// Revenue in cents. Squares and products are taken per participant and added up in SQL.
$report = (new TestAnalysis(plan: $plan, assigned: ['control' => 70_000, 'green' => 70_000]))
    ->revenue(metric: 'net_revenue', variants: [
        new RevenueData(
            variant: 'control',
            participants: 70_000,
            gross: 10_938_000,
            refunds: 541_000,
            net: 10_397_000,
            netSquares: 1.02e11,
            orders: 2_150,
            orderSquares: 2_260.0,
            netOrderProducts: 10_730_000.0,
        ),
        new RevenueData(
            variant: 'green',
            participants: 70_000,
            gross: 13_900_000,
            refunds: 3_080_000,
            net: 10_820_000,
            netSquares: 1.07e11,
            orders: 2_190,
            orderSquares: 2_310.0,
            netOrderProducts: 11_150_000.0,
        ),
    ], problems: []);
$show('Day 30, net revenue per participant, cents', $report);

foreach ($report->revenue as $variant => $summary) {
    printf(
        "  %s: gross %d, refunded %.1f%%, net %d, average order %.0f\n",
        $variant,
        $summary->gross,
        100 * $summary->refundRate,
        $summary->net,
        $summary->averageOrderValue,
    );
}
