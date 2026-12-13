<?php

namespace Tests\Support;

use App\Models\Generation;

/** Builds Pixelforge API payloads shaped like the documented examples. */
trait PixelforgeFixtures
{
    protected const RATES = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ];

    /** @return array<string, mixed> */
    protected function remoteGeneration(Generation $generation, string $status, array $overrides = []): array
    {
        $base = [
            'id' => 'gen_'.substr(md5($generation->id), 0, 26),
            'object' => 'generation',
            'status' => $status,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images,
            'metadata' => ['local_id' => $generation->id],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => self::RATES,
            'error' => null,
            'created_at' => '2026-12-13T10:00:00Z',
            'started_at' => in_array($status, ['processing', 'succeeded', 'failed']) ? '2026-12-13T10:00:03Z' : null,
            'completed_at' => null,
        ];

        if ($status === 'succeeded') {
            $base['usage'] = [
                'input_text_tokens' => 12,
                'input_image_tokens' => 0,
                'output_tokens' => 1100,
                'reasoning_tokens' => 1500,
                'total_tokens' => 2612,
            ];
            $base['image_url'] = 'https://pixelforge.promptedit.dev/images/x.png?expires=1&signature=abc';
            $base['image_url_expires_at'] = '2026-12-14T10:00:20Z';
            $base['completed_at'] = '2026-12-13T10:00:20Z';
        }

        if ($status === 'failed') {
            $base['error'] = ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'];
            $base['completed_at'] = '2026-12-13T10:00:20Z';
        }

        return array_replace($base, $overrides);
    }

    /** Provider cost of the default succeeded usage above, in nanodollars:
     *  12×5 + 1100×40 + 1500×12.5 = 62,810 millionths of a dollar. */
    protected const SUCCEEDED_PROVIDER_COST_NANO = 62_810_000;

    /** That cost plus the 25% markup. */
    protected const SUCCEEDED_CHARGE_NANO = 78_512_500;

    /** @return array<string, mixed> */
    protected function webhookEvent(string $eventId, array $remote): array
    {
        return [
            'id' => $eventId,
            'object' => 'event',
            'type' => 'generation.'.$remote['status'],
            'created_at' => '2026-12-13T10:00:20Z',
            'data' => ['object' => $remote],
        ];
    }
}
