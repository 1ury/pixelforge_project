import type { Pricing, TokenUsage } from '@/types';

/**
 * Live cost estimate for the generate form.
 *
 * Mirrors App\Billing\PricingCalculator::estimate() so users see the price as
 * they type. The server recomputes it on submit and its numbers are the ones
 * that get reserved and recorded.
 */
export type Estimate = {
    min: number; // nanodollars, markup included
    max: number;
    minTokens: TokenUsage;
    maxTokens: TokenUsage;
};

export function estimateCharge(
    pricing: Pricing,
    markupPercent: number,
    prompt: string,
    size: string,
    quality: string,
    referenceImageCount: number,
): Estimate {
    const { tokens } = pricing;
    const characters = characterCount(prompt);
    const textEstimate = Math.ceil(
        characters / tokens.characters_per_text_token,
    );
    const variance = Math.round(tokens.text_token_variance * 100);

    const fixed = {
        input_image_tokens: referenceImageCount * tokens.per_reference_image,
        output_tokens: tokens.output[quality]?.[size] ?? 0,
    };

    const minTokens: TokenUsage = {
        input_text_tokens: Math.floor((textEstimate * (100 - variance)) / 100),
        ...fixed,
        reasoning_tokens: tokens.reasoning[quality]?.min ?? 0,
    };
    const maxTokens: TokenUsage = {
        input_text_tokens: Math.floor(
            (textEstimate * (100 + variance) + 99) / 100,
        ),
        ...fixed,
        reasoning_tokens: tokens.reasoning[quality]?.max ?? 0,
    };

    return {
        min: userCharge(providerCost(minTokens, pricing), markupPercent),
        max: userCharge(providerCost(maxTokens, pricing), markupPercent),
        minTokens,
        maxTokens,
    };
}

/** Σ tokens × (USD per 1M tokens) → nanodollars (= tokens × rate × 1000). */
function providerCost(usage: TokenUsage, pricing: Pricing): number {
    return (Object.keys(usage) as (keyof TokenUsage)[]).reduce(
        (total, type) =>
            total +
            usage[type] * Math.round(Number(pricing.rates[type]) * 1000),
        0,
    );
}

/** Cost plus markup, rounded up to the nanodollar, using integer maths only. */
function userCharge(costNano: number, markupPercent: number): number {
    const scaled = costNano * (100 + markupPercent);

    return Math.floor(scaled / 100) + (scaled % 100 > 0 ? 1 : 0);
}

/** Unicode code points, like PHP's mb_strlen (what Pixelforge counts). */
export function characterCount(text: string): number {
    return Array.from(text.trim()).length;
}
