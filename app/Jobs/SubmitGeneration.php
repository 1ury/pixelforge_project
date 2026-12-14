<?php

namespace App\Jobs;

use App\Enums\GenerationStatus;
use App\Generations\GenerationStateMachine;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends a generation to Pixelforge, waiting out its limits.
 *
 * Every attempt reuses the generation's id as the Idempotency-Key, so retrying
 * after a timeout or a crash can never create (or bill) a second generation.
 *
 * - concurrency or rate limit: wait as Pixelforge asks, until the submit deadline.
 * - overloaded / server / network errors: retry with backoff, a few times.
 * - anything else (content policy, validation, daily limit): fail now, free of charge.
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    /** Don't promise more than we know: a late success would still be charged. */
    private const UNCONFIRMED_NOTICE = 'You have not been charged. If the image was created after all, it will appear here and be charged.';

    /** Releases are counted as attempts; retryUntil() is the real bound. */
    public int $tries = 0;

    /**
     * Backoff after unexpected exceptions (Pixelforge rejections are handled in handle()).
     *
     * @var list<int>
     */
    public array $backoff = [5, 15, 30, 60];

    public function __construct(public Generation $generation)
    {
        $this->afterCommit();
    }

    public function retryUntil(): CarbonInterface
    {
        return $this->deadline()->addMinutes(2);
    }

    public function handle(PixelforgeClient $pixelforge, GenerationStateMachine $stateMachine): void
    {
        $generation = $this->generation->refresh();

        if ($generation->status !== GenerationStatus::Submitting) {
            return; // Already accepted (a webhook or the reconciler got there first) or given up.
        }

        $generation->forceFill(['last_submit_attempt_at' => now()])->save();

        // Don't spend requests we know Pixelforge will refuse: wait locally while our
        // own running generations already fill the account's concurrency limit.
        if ($this->slotsAreFull() && $this->beforeDeadline()) {
            $this->waitForSlot($generation, 5);

            return;
        }

        try {
            $remote = $pixelforge->createGeneration($generation->toPixelforgeRequest(), $generation->id);
        } catch (PixelforgeException $e) {
            $this->handleRejection($generation, $e, $stateMachine);

            return;
        }

        $stateMachine->apply($generation, $remote);
    }

    public function failed(?Throwable $exception): void
    {
        // An unexpected error kept us from ever confirming the submission.
        app(GenerationStateMachine::class)->failSubmission(
            $this->generation,
            'submission_unconfirmed',
            'We could not confirm the generation with Pixelforge. '.self::UNCONFIRMED_NOTICE,
        );
    }

    private function handleRejection(Generation $generation, PixelforgeException $e, GenerationStateMachine $stateMachine): void
    {
        if (! $e->isRetryable()) {
            $stateMachine->failSubmission($generation, $e->errorCode, $e->userMessage().' You were not charged.');

            return;
        }

        // Limits that clear by themselves: wait as long as Pixelforge asks, until the deadline.
        if (in_array($e->errorCode, ['concurrency_limit_exceeded', 'rate_limit_exceeded'], true)) {
            if (! $this->beforeDeadline()) {
                $stateMachine->failSubmission($generation, $e->errorCode, $e->userMessage().' You were not charged.');

                return;
            }

            $this->waitForSlot($generation, max($e->retryAfter ?? 5, 3));

            return;
        }

        $failures = $generation->transient_failures + 1;
        $generation->forceFill([
            'transient_failures' => $failures,
            'status_detail' => 'Pixelforge is busy, retrying',
        ])->save();

        if ($failures > config('pixelforge.max_transient_failures')) {
            // After a network error the request may have reached Pixelforge anyway.
            // If it did, its `succeeded` webhook still settles (and charges) it. The
            // reconciler can't: without a Pixelforge id there is nothing to poll.
            $code = $e->isAmbiguous() ? 'submission_unconfirmed' : $e->errorCode;
            $notice = $e->isAmbiguous() ? self::UNCONFIRMED_NOTICE : 'You were not charged.';
            $stateMachine->failSubmission($generation, $code, $e->userMessage().' '.$notice);

            return;
        }

        // Exponential backoff (2, 4, 8, 16, 32 s), never sooner than Pixelforge asks.
        $this->release(max($e->retryAfter ?? 0, 2 ** $failures));
    }

    private function waitForSlot(Generation $generation, int $seconds): void
    {
        $generation->forceFill(['status_detail' => 'Waiting for a free Pixelforge slot'])->save();
        $this->release($seconds);
    }

    private function slotsAreFull(): bool
    {
        return Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->count() >= config('pixelforge.max_concurrent_generations');
    }

    private function beforeDeadline(): bool
    {
        return now()->lessThan($this->deadline());
    }

    private function deadline(): CarbonInterface
    {
        return $this->generation->created_at->copy()->addMinutes(config('pixelforge.submit_deadline_minutes'));
    }
}
