<?php

namespace App\Console\Commands;

use App\Enums\GenerationStatus;
use App\Generations\GenerationStateMachine;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Safety net for when webhooks don't arrive (Pixelforge gives up after 6 failed
 * attempts) or a submission job died. Runs every minute from the scheduler.
 */
#[Signature('pixelforge:reconcile {--limit=20 : Most generations to poll per run}')]
#[Description('Poll Pixelforge for generations that have gone quiet, and resubmit stalled ones')]
class ReconcileGenerations extends Command
{
    public function handle(PixelforgeClient $pixelforge, GenerationStateMachine $stateMachine): int
    {
        $this->pollQuietGenerations($pixelforge, $stateMachine);
        $this->resubmitStalledSubmissions();

        return self::SUCCESS;
    }

    /** Accepted by Pixelforge, but no update for a while: ask for the current state. */
    private function pollQuietGenerations(PixelforgeClient $pixelforge, GenerationStateMachine $stateMachine): void
    {
        $generations = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('pixelforge_id')
            ->where('updated_at', '<', now()->subMinutes(2))
            ->oldest('updated_at')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($generations as $generation) {
            try {
                $stateMachine->apply($generation, $pixelforge->getGeneration($generation->pixelforge_id));
                // Mark it as checked so the next run polls the others first.
                $generation->refresh()->touch();
            } catch (PixelforgeException $e) {
                $this->warn("Could not poll {$generation->id}: {$e->getMessage()}");

                if ($e->errorCode === 'rate_limit_exceeded') {
                    return;
                }
            }
        }

        $this->info("Polled {$generations->count()} generation(s).");
    }

    /** Still waiting to be submitted, but no job has tried in a while: the job was lost. */
    private function resubmitStalledSubmissions(): void
    {
        $stalled = Generation::query()
            ->where('status', GenerationStatus::Submitting)
            ->where('created_at', '<', now()->subMinutes(2))
            ->where(fn ($query) => $query
                ->whereNull('last_submit_attempt_at')
                ->orWhere('last_submit_attempt_at', '<', now()->subMinutes(3)))
            ->get();

        // Safe even if the old job is alive: the same Idempotency-Key is reused.
        $stalled->each(fn (Generation $generation) => SubmitGeneration::dispatch($generation));

        $this->info("Resubmitted {$stalled->count()} generation(s).");
    }
}
