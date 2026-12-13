<?php

namespace App\Generations;

use App\Billing\CreditLedger;
use App\Billing\PricingCalculator;
use App\Billing\TokenUsage;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The single place where a generation's state changes and money moves.
 *
 * Webhooks, POST responses and polling all hand their copy of Pixelforge's
 * generation object to apply(). Updates run under a row lock and statuses only
 * move forward, so duplicate or out-of-order deliveries are harmless, and a
 * generation is settled exactly once: on its transition into a final status.
 */
final class GenerationStateMachine
{
    public function __construct(
        private readonly CreditLedger $ledger,
        private readonly PricingCalculator $calculator,
    ) {}

    /** @param array<string, mixed> $remote Pixelforge's generation object */
    public function apply(Generation $generation, array $remote): Generation
    {
        return DB::transaction(function () use ($generation, $remote) {
            $current = $this->lock($generation);
            $incoming = GenerationStatus::from($remote['status']);

            if ($current->pixelforge_id !== null && $current->pixelforge_id !== $remote['id']) {
                Log::error('Pixelforge id mismatch; ignoring update.', ['generation' => $current->id, 'remote' => $remote['id']]);

                return $current;
            }

            $current->pixelforge_id = $remote['id'];
            $current->rates ??= $remote['rates'] ?? null;

            if ($this->shouldAdvance($current, $incoming)) {
                $this->advance($current, $incoming, $remote);
            } elseif ($current->status === GenerationStatus::Succeeded && $incoming === GenerationStatus::Succeeded) {
                // Polling returns a freshly signed image URL; keep the newest one.
                $current->image_url = $remote['image_url'] ?? $current->image_url;
            }

            $current->save();

            return $current;
        });
    }

    /**
     * Pixelforge never accepted the generation (rejected, or it gave up waiting).
     * Nothing was created on their side, so nothing is charged.
     */
    public function failSubmission(Generation $generation, string $errorCode, string $message): Generation
    {
        return DB::transaction(function () use ($generation, $errorCode, $message) {
            $current = $this->lock($generation);

            if ($current->status !== GenerationStatus::Submitting) {
                return $current;
            }

            $current->status = GenerationStatus::Failed;
            $current->status_detail = null;
            $current->error_code = $errorCode;
            $current->error_message = $message;
            $current->completed_at = now();
            $this->ledger->release($current);
            $current->save();

            return $current;
        });
    }

    private function shouldAdvance(Generation $current, GenerationStatus $incoming): bool
    {
        if ($incoming->rank() > $current->status->rank()) {
            return true;
        }

        // We marked it failed because we never heard back from the POST, but
        // Pixelforge did create it after all and it succeeded: they billed us,
        // and the user got their image, so record the real outcome.
        return $current->status === GenerationStatus::Failed
            && $current->error_code === 'submission_unconfirmed'
            && $incoming === GenerationStatus::Succeeded;
    }

    /** @param array<string, mixed> $remote */
    private function advance(Generation $generation, GenerationStatus $status, array $remote): void
    {
        $generation->status = $status;
        $generation->status_detail = null;
        $generation->started_at ??= $this->time($remote['started_at'] ?? null);

        if ($status === GenerationStatus::Succeeded) {
            $this->settleSuccess($generation, $remote);
        } elseif ($status === GenerationStatus::Failed) {
            $generation->error_code = $remote['error']['code'] ?? 'generation_failed';
            $generation->error_message = $remote['error']['message'] ?? 'The generation failed.';
            $generation->completed_at = $this->time($remote['completed_at'] ?? null) ?? now();
            $this->ledger->release($generation);
        }
    }

    /** @param array<string, mixed> $remote */
    private function settleSuccess(Generation $generation, array $remote): void
    {
        $usage = TokenUsage::fromArray($remote['usage']);
        $providerCost = $this->calculator->providerCost($usage, $remote['rates']);
        $charge = $this->calculator->userCharge($providerCost);

        $generation->fill($usage->toArray());
        $generation->rates = $remote['rates'];
        $generation->provider_cost_nano = $providerCost;
        $generation->user_charge_nano = $charge;
        $generation->error_code = null;
        $generation->error_message = null;
        $generation->image_url = $remote['image_url'] ?? null;
        $generation->image_url_expires_at = $this->time($remote['image_url_expires_at'] ?? null);
        $generation->completed_at = $this->time($remote['completed_at'] ?? null) ?? now();

        $this->ledger->charge($generation, $charge);
    }

    private function lock(Generation $generation): Generation
    {
        return Generation::query()->whereKey($generation->getKey())->lockForUpdate()->firstOrFail();
    }

    private function time(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value)->utc();
    }
}
