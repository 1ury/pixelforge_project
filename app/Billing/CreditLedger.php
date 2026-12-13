<?php

namespace App\Billing;

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Every change to a user's credits goes through here, under a row lock on the user.
 *
 * - balance_nano is the sum of the user's credit_transactions rows (the ledger).
 * - reserved_nano is the sum of the holds of their unfinished generations.
 *
 * A generation reserves its maximum possible cost up front, so a user can never
 * start more work than they can pay for. When it finishes, the hold is released
 * and the exact actual cost (always ≤ the hold) is charged; a failure charges nothing.
 */
final class CreditLedger
{
    public function credit(User $user, int $amountNano, CreditTransactionType $type, string $description): CreditTransaction
    {
        return DB::transaction(function () use ($user, $amountNano, $type, $description) {
            $locked = $this->lock($user);

            $transaction = $locked->creditTransactions()->create([
                'type' => $type,
                'amount_nano' => $amountNano,
                'description' => $description,
            ]);
            $locked->increment('balance_nano', $amountNano);
            $user->refresh();

            return $transaction;
        });
    }

    /**
     * Reserve credits for a new generation. Must run inside the transaction that
     * creates the generation, so a hold never exists without its generation.
     *
     * @throws InsufficientCredits
     */
    public function reserve(User $user, int $amountNano): void
    {
        $locked = $this->lock($user);

        if ($locked->availableNano() < $amountNano) {
            throw new InsufficientCredits($amountNano, $locked->availableNano());
        }

        $locked->increment('reserved_nano', $amountNano);
    }

    /**
     * Charge a finished generation its actual cost and release its hold.
     * Must be called once, on the transition into `succeeded`; the unique
     * (generation_id, type) index makes a second charge fail loudly instead
     * of silently double-billing.
     */
    public function charge(Generation $generation, int $amountNano): void
    {
        DB::transaction(function () use ($generation, $amountNano) {
            $user = $this->lock($generation->user);

            if ($amountNano > $generation->hold_nano && $generation->hold_nano > 0) {
                // Can't happen with Pixelforge's documented bounds; the actual cost still wins.
                Log::warning('Generation cost exceeded its hold.', [
                    'generation' => $generation->id,
                    'charge_nano' => $amountNano,
                    'hold_nano' => $generation->hold_nano,
                ]);
            }

            $user->creditTransactions()->create([
                'generation_id' => $generation->id,
                'type' => CreditTransactionType::Charge,
                'amount_nano' => -$amountNano,
                'description' => 'Image generation',
            ]);

            $user->balance_nano -= $amountNano;
            $user->reserved_nano -= $generation->hold_nano;
            $user->save();

            $generation->hold_nano = 0;
        });
    }

    /** Release a generation's hold without charging anything (it failed). */
    public function release(Generation $generation): void
    {
        if ($generation->hold_nano === 0) {
            return;
        }

        DB::transaction(function () use ($generation) {
            $user = $this->lock($generation->user);
            $user->decrement('reserved_nano', $generation->hold_nano);

            $generation->hold_nano = 0;
        });
    }

    private function lock(User $user): User
    {
        return User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
    }
}
