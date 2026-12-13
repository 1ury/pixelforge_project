<?php

namespace App\Enums;

enum GenerationStatus: string
{
    /** Created locally, not yet accepted by Pixelforge (includes waiting for a free slot). */
    case Submitting = 'submitting';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    /**
     * Statuses only ever move forward. Webhooks can arrive out of order, so an
     * update with a lower or equal rank than the current status is stale.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Submitting => 0,
            self::Queued => 1,
            self::Processing => 2,
            self::Succeeded, self::Failed => 3,
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Submitting, self::Queued, self::Processing];
    }
}
