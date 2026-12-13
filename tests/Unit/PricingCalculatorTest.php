<?php

namespace Tests\Unit;

use App\Billing\Pricing;
use App\Billing\PricingCalculator;
use App\Billing\TokenUsage;
use PHPUnit\Framework\TestCase;

class PricingCalculatorTest extends TestCase
{
    private const RATES = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ];

    private PricingCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new PricingCalculator(markupPercent: 25);
    }

    public function test_provider_cost_matches_the_documented_maximum_cost_example(): void
    {
        // High quality, 1536x1024, 400-character prompt (+15%), 2 reference images, max reasoning.
        $usage = new TokenUsage(inputTextTokens: 115, inputImageTokens: 1530, outputTokens: 6450, reasoningTokens: 8000);

        $this->assertSame(373_875_000, $this->calculator->providerCost($usage, self::RATES)); // $0.373875
    }

    public function test_provider_cost_matches_the_documented_usage_report_example(): void
    {
        $usage = new TokenUsage(41, 0, 3300, 2950);

        $this->assertSame(169_080_000, $this->calculator->providerCost($usage, self::RATES)); // "0.169080000"
    }

    public function test_a_single_token_is_charged_exactly(): void
    {
        $usage = new TokenUsage(1, 0, 0, 0);

        $this->assertSame(5_000, $this->calculator->providerCost($usage, self::RATES)); // $0.000005
    }

    public function test_user_charge_adds_the_markup(): void
    {
        $this->assertSame(467_343_750, $this->calculator->userCharge(373_875_000));
        $this->assertSame(0, $this->calculator->userCharge(0));
    }

    public function test_user_charge_rounds_fractions_of_a_nanodollar_up(): void
    {
        $this->assertSame(2, $this->calculator->userCharge(1)); // 1.25 → 2
        $this->assertSame(5, $this->calculator->userCharge(4)); // exactly 5
    }

    public function test_estimate_brackets_every_possible_actual_cost(): void
    {
        $pricing = $this->pricing();
        $prompt = str_repeat('a', 400);

        $estimate = $this->calculator->estimate($pricing, $prompt, '1536x1024', 'high', 2);

        // Max matches the documented worst case exactly.
        $this->assertSame(373_875_000, $estimate->maxProviderCostNano);
        $this->assertSame(467_343_750, $estimate->maxChargeNano);
        $this->assertSame(115, $estimate->maxTokens->inputTextTokens);

        // Min: 85 text tokens, 1000 reasoning tokens.
        $this->assertSame(85, $estimate->minTokens->inputTextTokens);
        $this->assertSame(1000, $estimate->minTokens->reasoningTokens);

        // Any actual usage within the documented bounds lands inside the range.
        foreach ([[85, 1000], [100, 4000], [115, 8000]] as [$text, $reasoning]) {
            $charge = $this->calculator->userCharge(
                $this->calculator->providerCost(new TokenUsage($text, 1530, 6450, $reasoning), self::RATES),
            );
            $this->assertGreaterThanOrEqual($estimate->minChargeNano, $charge);
            $this->assertLessThanOrEqual($estimate->maxChargeNano, $charge);
        }
    }

    public function test_estimate_counts_unicode_characters_not_bytes(): void
    {
        $estimate = $this->calculator->estimate($this->pricing(), 'ééééé', '1024x1024', 'low', 0);

        // 5 characters → ceil(5/4) = 2 tokens → max ceil(2 × 1.15) = 3.
        $this->assertSame(3, $estimate->maxTokens->inputTextTokens);
    }

    private function pricing(): Pricing
    {
        return Pricing::fromArray([
            'rates' => self::RATES,
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                    'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                    'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
                ],
                'reasoning' => [
                    'low' => ['min' => 0, 'max' => 500],
                    'medium' => ['min' => 200, 'max' => 2000],
                    'high' => ['min' => 1000, 'max' => 8000],
                ],
            ],
        ]);
    }
}
