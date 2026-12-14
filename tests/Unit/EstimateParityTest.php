<?php

namespace Tests\Unit;

use App\Billing\Pricing;
use App\Billing\PricingCalculator;
use PHPUnit\Framework\TestCase;

/**
 * The server's half of the parity check: resources/js/lib/pricing.test.ts runs
 * the same cases against the estimate the browser shows.
 */
class EstimateParityTest extends TestCase
{
    public function test_server_estimates_match_the_cases_shared_with_the_browser(): void
    {
        $fixture = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/estimates.json'), true);
        $calculator = new PricingCalculator($fixture['markup_percent']);
        $pricing = Pricing::fromArray($fixture['pricing']);

        foreach ($fixture['cases'] as $case) {
            $estimate = $calculator->estimate($pricing, $case['prompt'], $case['size'], $case['quality'], $case['references']);

            $this->assertSame([$case['min'], $case['max']], [$estimate->minChargeNano, $estimate->maxChargeNano]);
        }
    }
}
