<?php

namespace App\Http\Controllers;

use App\Generations\WebhookProcessor;
use App\Pixelforge\WebhookSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, WebhookSignature $signature, WebhookProcessor $processor): Response|JsonResponse
    {
        // Verify the exact bytes received, before any JSON decoding.
        $payload = $request->getContent();

        if (! $signature->verify($payload, $request->header('Pixelforge-Signature'), time())) {
            return response()->json(['error' => 'Invalid signature.'], 400);
        }

        $event = json_decode($payload, true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            return response()->json(['error' => 'Malformed event.'], 400);
        }

        $processor->handle($event);

        return response()->noContent();
    }
}
