<?php

namespace App\Generations;

/** What a user asked for. */
final readonly class GenerationRequest
{
    /** @param list<string> $referenceImages */
    public function __construct(
        public string $prompt,
        public string $size,
        public string $quality,
        public array $referenceImages = [],
    ) {}
}
