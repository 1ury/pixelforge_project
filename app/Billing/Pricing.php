<?php

namespace App\Billing;

use InvalidArgumentException;

/** Pixelforge's published rates and token constants (the shape of GET /v1/pricing). */
final readonly class Pricing
{
    /**
     * @param  array<string, string>  $rates  USD per 1M tokens
     * @param  array<string, array<string, int>>  $output  quality → size → tokens
     * @param  array<string, array{min: int, max: int}>  $reasoning  quality → bounds
     */
    public function __construct(
        public array $rates,
        public int $charactersPerTextToken,
        public float $textTokenVariance,
        public int $tokensPerReferenceImage,
        public array $output,
        public array $reasoning,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $tokens = $data['tokens'];

        return new self(
            rates: $data['rates'],
            charactersPerTextToken: (int) $tokens['characters_per_text_token'],
            textTokenVariance: (float) $tokens['text_token_variance'],
            tokensPerReferenceImage: (int) $tokens['per_reference_image'],
            output: $tokens['output'],
            reasoning: $tokens['reasoning'],
        );
    }

    public function outputTokens(string $quality, string $size): int
    {
        return $this->output[$quality][$size] ?? throw new InvalidArgumentException("Unknown quality/size {$quality}/{$size}.");
    }

    /** @return array{0: int, 1: int} */
    public function reasoningTokenRange(string $quality): array
    {
        $range = $this->reasoning[$quality] ?? throw new InvalidArgumentException("Unknown quality {$quality}.");

        return [(int) $range['min'], (int) $range['max']];
    }

    /** @return list<string> */
    public function qualities(): array
    {
        return array_keys($this->output);
    }

    /** @return list<string> */
    public function sizes(): array
    {
        return array_keys(array_values($this->output)[0] ?? []);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'rates' => $this->rates,
            'tokens' => [
                'characters_per_text_token' => $this->charactersPerTextToken,
                'text_token_variance' => $this->textTokenVariance,
                'per_reference_image' => $this->tokensPerReferenceImage,
                'output' => $this->output,
                'reasoning' => $this->reasoning,
            ],
        ];
    }
}
