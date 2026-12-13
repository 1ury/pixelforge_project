<?php

namespace App\Generations;

use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies a verified Pixelforge webhook event exactly once.
 *
 * The event id is recorded in the same transaction as the state change: if
 * processing fails, nothing is recorded and Pixelforge's retry gets a fresh
 * chance; if the event is delivered again later, the unique index skips it.
 */
final class WebhookProcessor
{
    public function __construct(private readonly GenerationStateMachine $stateMachine) {}

    /** @param array<string, mixed> $event */
    public function handle(array $event): void
    {
        $remote = $event['data']['object'] ?? null;
        $isGenerationEvent = str_starts_with($event['type'] ?? '', 'generation.') && is_array($remote);

        DB::transaction(function () use ($event, $remote, $isGenerationEvent) {
            $recorded = WebhookEvent::query()->insertOrIgnore([
                'event_id' => $event['id'],
                'type' => $event['type'],
                'pixelforge_generation_id' => $isGenerationEvent ? $remote['id'] : null,
                'payload' => json_encode($event),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($recorded === 0 || ! $isGenerationEvent) {
                return; // Duplicate delivery, or an event we don't act on (e.g. ping).
            }

            $generation = $this->findGeneration($remote);

            if ($generation === null) {
                Log::warning('Webhook for an unknown generation.', ['event' => $event['id'], 'generation' => $remote['id']]);

                return;
            }

            $this->stateMachine->apply($generation, $remote);
        });
    }

    /** @param array<string, mixed> $remote */
    private function findGeneration(array $remote): ?Generation
    {
        // The webhook can arrive before our POST returned and we stored the
        // Pixelforge id, so fall back to the local id we sent as metadata.
        return Generation::query()->where('pixelforge_id', $remote['id'])->first()
            ?? Generation::query()->whereKey($remote['metadata']['local_id'] ?? null)->first();
    }
}
