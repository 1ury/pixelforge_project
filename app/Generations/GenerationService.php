<?php

namespace App\Generations;

use App\Billing\CreditLedger;
use App\Billing\InsufficientCredits;
use App\Billing\PricingCalculator;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Support\Facades\DB;

final class GenerationService
{
    public function __construct(
        private readonly PixelforgeClient $pixelforge,
        private readonly PricingCalculator $calculator,
        private readonly CreditLedger $ledger,
    ) {}

    /**
     * Record the generation and reserve its maximum cost, then submit it to
     * Pixelforge in the background. The local record exists before Pixelforge
     * hears about it, so even a webhook that beats the POST response finds it.
     *
     * @throws InsufficientCredits
     */
    public function start(User $user, GenerationRequest $request): Generation
    {
        $estimate = $this->calculator->estimate(
            $this->pixelforge->pricing(),
            $request->prompt,
            $request->size,
            $request->quality,
            count($request->referenceImages),
        );

        $generation = DB::transaction(function () use ($user, $request, $estimate) {
            $this->ledger->reserve($user, $estimate->maxChargeNano);

            return $user->generations()->create([
                'status' => GenerationStatus::Submitting,
                'prompt' => $request->prompt,
                'size' => $request->size,
                'quality' => $request->quality,
                'reference_images' => $request->referenceImages,
                'estimated_min_nano' => $estimate->minChargeNano,
                'estimated_max_nano' => $estimate->maxChargeNano,
                'hold_nano' => $estimate->maxChargeNano,
            ]);
        });

        SubmitGeneration::dispatch($generation);

        return $generation;
    }
}
