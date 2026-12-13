<?php

namespace App\Billing;

use RuntimeException;

class InsufficientCredits extends RuntimeException
{
    public function __construct(public readonly int $requiredNano, public readonly int $availableNano)
    {
        parent::__construct(sprintf(
            'This generation can cost up to %s, but you have %s available.',
            Money::format($requiredNano),
            Money::format($availableNano),
        ));
    }
}
