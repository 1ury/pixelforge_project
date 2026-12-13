<?php

namespace App\Pixelforge;

/**
 * Verifies the Pixelforge-Signature header: "t=<unix seconds>,v1=<hex>",
 * where v1 = HMAC-SHA256(secret, "<t>.<raw request body>").
 */
final class WebhookSignature
{
    public function __construct(
        private readonly string $secret,
        private readonly int $toleranceSeconds,
    ) {}

    public function verify(string $payload, ?string $header, int $now): bool
    {
        if ($this->secret === '' || $header === null || $header === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        // Rejecting old timestamps stops a captured request from being replayed later.
        if ($timestamp === null || abs($now - $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $expected = $this->sign($payload, $timestamp);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    public function sign(string $payload, int $timestamp): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$payload, $this->secret);
    }

    public function header(string $payload, int $timestamp): string
    {
        return 't='.$timestamp.',v1='.$this->sign($payload, $timestamp);
    }
}
