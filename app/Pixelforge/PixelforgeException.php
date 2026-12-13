<?php

namespace App\Pixelforge;

use RuntimeException;

/** A request to Pixelforge was rejected or never got an answer. */
class PixelforgeException extends RuntimeException
{
    /** Errors worth retrying later: nothing was created and trying again can succeed. */
    private const RETRYABLE = [
        'rate_limit_exceeded',
        'concurrency_limit_exceeded',
        'overloaded',
        'server_error',
        'connection_error',
    ];

    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public function isRetryable(): bool
    {
        return in_array($this->errorCode, self::RETRYABLE, true);
    }

    /**
     * True when we can't tell whether Pixelforge created the generation
     * (the request may have arrived even though we never saw the response).
     */
    public function isAmbiguous(): bool
    {
        return in_array($this->errorCode, ['connection_error', 'server_error'], true);
    }

    /** What we tell the user when a generation could not be submitted. */
    public function userMessage(): string
    {
        return match ($this->errorCode) {
            'content_policy_violation' => 'Pixelforge rejected this prompt under its content policy.',
            'validation_failed' => 'Pixelforge rejected the request: '.$this->getMessage(),
            'daily_limit_exceeded' => 'Pixelforge\'s daily generation limit was reached. Try again after midnight UTC.',
            'concurrency_limit_exceeded' => 'Pixelforge was busy with other generations for too long.',
            'overloaded', 'server_error' => 'Pixelforge was overloaded and did not accept the request.',
            'rate_limit_exceeded' => 'Too many requests to Pixelforge.',
            'connection_error' => 'Could not reach Pixelforge.',
            'invalid_api_key' => 'The image service is misconfigured. Please contact support.',
            default => $this->getMessage(),
        };
    }
}
