<?php

namespace App\Http\Controllers;

use App\Billing\InsufficientCredits;
use App\Generations\GenerationRequest;
use App\Generations\GenerationService;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function index(Request $request, PixelforgeClient $pixelforge): Response
    {
        return Inertia::render('Generate', [
            'pricing' => fn () => $pixelforge->pricing()->toArray(),
            'markupPercent' => config('pixelforge.markup_percent'),
            'sizes' => StoreGenerationRequest::SIZES,
            'qualities' => StoreGenerationRequest::QUALITIES,
            'generations' => fn () => GenerationResource::collection(
                $request->user()->generations()->latest()->limit(50)->get()
            )->resolve(),
        ]);
    }

    public function store(StoreGenerationRequest $request, GenerationService $generations): RedirectResponse
    {
        return $this->start($request, $generations, $request->toGenerationRequest());
    }

    /** Start a new generation with the same parameters as a previous one. */
    public function retry(Request $request, Generation $generation, GenerationService $generations): RedirectResponse
    {
        abort_unless($generation->user_id === $request->user()->id, 404);

        return $this->start($request, $generations, new GenerationRequest(
            $generation->prompt,
            $generation->size,
            $generation->quality,
            $generation->reference_images,
        ));
    }

    private function start(Request $request, GenerationService $generations, GenerationRequest $generationRequest): RedirectResponse
    {
        try {
            $generations->start($request->user(), $generationRequest);
        } catch (InsufficientCredits $e) {
            return back()->withErrors(['credits' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Generation started.']);

        return to_route('generations.index');
    }
}
