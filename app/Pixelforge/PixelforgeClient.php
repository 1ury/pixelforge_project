<?php

namespace App\Pixelforge;

use App\Billing\Pricing;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Thin wrapper around the Pixelforge REST API. Retrying is left to the callers. */
class PixelforgeClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly int $timeout,
    ) {}

    /**
     * POST /v1/generations. The idempotency key makes retries safe: replaying it
     * returns the generation already created instead of creating (and billing) another.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed> the generation object
     */
    public function createGeneration(array $payload, string $idempotencyKey): array
    {
        return $this->send(fn (PendingRequest $http) => $http
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/generations', $payload));
    }

    /** @return array<string, mixed> the generation object */
    public function getGeneration(string $pixelforgeId): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/generations/'.rawurlencode($pixelforgeId)));
    }

    /**
     * GET /v1/usage for this API key, per UTC day (by completion date).
     *
     * @return array<string, mixed>
     */
    public function usage(string $startDate, string $endDate): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/usage', [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]));
    }

    /** Current published pricing, cached for an hour, with the configured copy as a fallback. */
    public function pricing(): Pricing
    {
        $data = Cache::remember('pixelforge.pricing', now()->addHour(), function () {
            try {
                return $this->send(fn (PendingRequest $http) => $http->get('/pricing'));
            } catch (Throwable $e) {
                Log::warning('Could not fetch Pixelforge pricing; using fallback.', ['error' => $e->getMessage()]);

                return null;
            }
        });

        return Pricing::fromArray($data ?? config('pixelforge.fallback_pricing'));
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     *
     * @throws PixelforgeException
     */
    private function send(callable $request): array
    {
        try {
            $response = $request($this->http());
        } catch (ConnectionException $e) {
            throw new PixelforgeException('connection_error', $e->getMessage());
        }

        if ($response->successful()) {
            return $response->json();
        }

        $error = $response->json('error') ?? [];
        $retryAfter = $response->header('Retry-After');

        throw new PixelforgeException(
            errorCode: $error['code'] ?? ($response->serverError() ? 'server_error' : 'http_'.$response->status()),
            message: $error['message'] ?? 'Pixelforge returned HTTP '.$response->status().'.',
            httpStatus: $response->status(),
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken((string) $this->apiKey)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout($this->timeout);
    }
}
