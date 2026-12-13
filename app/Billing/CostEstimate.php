<?php

namespace App\Billing;

/** The range a generation can cost before we know its exact token usage. */
final readonly class CostEstimate
{
    public function __construct(
        public TokenUsage $minTokens,
        public TokenUsage $maxTokens,
        public int $minProviderCostNano,
        public int $maxProviderCostNano,
        public int $minChargeNano,
        public int $maxChargeNano,
    ) {}
}
