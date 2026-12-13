<?php

namespace App\Billing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Turns token usage into money.
 *
 *   provider cost = Σ tokens × rate / 1,000,000          (rates are USD per 1M tokens)
 *   user charge   = provider cost × (100 + markup) / 100, rounded up to the nanodollar
 *
 * With Pixelforge's published rates both are exact integers of nanodollars,
 * so in practice nothing is rounded at all.
 */
final class PricingCalculator
{
    public function __construct(private readonly int $markupPercent) {}

    /** @param array<string, string> $rates USD per 1M tokens, keyed like TokenUsage::TYPES */
    public function providerCost(TokenUsage $usage, array $rates): int
    {
        $total = BigDecimal::zero();

        foreach ($usage->toArray() as $type => $tokens) {
            // tokens × USD-per-1M × 1e9 nano/USD ÷ 1e6 = tokens × rate × 1000
            $total = $total->plus(BigDecimal::of($rates[$type])->multipliedBy($tokens)->multipliedBy(1000));
        }

        return $total->toScale(0, RoundingMode::HalfUp)->toInt();
    }

    public function userCharge(int $providerCostNano): int
    {
        return BigDecimal::of($providerCostNano)
            ->multipliedBy(100 + $this->markupPercent)
            ->dividedBy(100, 0, RoundingMode::Ceiling)
            ->toInt();
    }

    /**
     * Bounds on what a generation will cost, from what is known before it runs.
     *
     * Known up front: image tokens (fixed per reference image) and output tokens
     * (fixed per quality and size). Known only afterwards: the exact text tokens
     * (within ±variance of ceil(chars / chars_per_token)) and reasoning tokens
     * (within the published min/max for the quality).
     */
    public function estimate(Pricing $pricing, string $prompt, string $size, string $quality, int $referenceImageCount): CostEstimate
    {
        $textEstimate = (int) ceil(mb_strlen($prompt) / $pricing->charactersPerTextToken);
        $variancePercent = (int) round($pricing->textTokenVariance * 100);

        $imageTokens = $referenceImageCount * $pricing->tokensPerReferenceImage;
        $outputTokens = $pricing->outputTokens($quality, $size);
        [$minReasoning, $maxReasoning] = $pricing->reasoningTokenRange($quality);

        $min = new TokenUsage(
            intdiv($textEstimate * (100 - $variancePercent), 100),
            $imageTokens,
            $outputTokens,
            $minReasoning,
        );
        $max = new TokenUsage(
            intdiv($textEstimate * (100 + $variancePercent) + 99, 100), // ceil
            $imageTokens,
            $outputTokens,
            $maxReasoning,
        );

        $minCost = $this->providerCost($min, $pricing->rates);
        $maxCost = $this->providerCost($max, $pricing->rates);

        return new CostEstimate($min, $max, $minCost, $maxCost, $this->userCharge($minCost), $this->userCharge($maxCost));
    }
}
