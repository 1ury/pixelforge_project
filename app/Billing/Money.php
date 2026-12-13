<?php

namespace App\Billing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Money is handled as integer nanodollars (1 USD = 1,000,000,000 nano).
 *
 * That is the precision Pixelforge reports costs in (GET /v1/usage returns
 * 9 decimal places), so every provider cost is stored exactly, with no floats.
 */
final class Money
{
    public const NANO_PER_USD = 1_000_000_000;

    /** "0.169080000" or "5" → 169080000 / 5000000000. Throws if the value has more than 9 decimals. */
    public static function usdToNano(string|int $usd): int
    {
        return BigDecimal::of($usd)
            ->multipliedBy(self::NANO_PER_USD)
            ->toScale(0, RoundingMode::Unnecessary)
            ->toInt();
    }

    /**
     * 169080000 → "0.169080000"
     *
     * @param  int<0, 9>  $scale
     */
    public static function nanoToUsd(int $nano, int $scale = 9): string
    {
        return (string) BigDecimal::ofUnscaledValue($nano, 9)->toScale($scale, RoundingMode::HalfUp);
    }

    /**
     * Human-friendly amount: "$0.3214". Amounts smaller than the shown
     * precision render as "<$0.0001" rather than a misleading "$0.0000".
     *
     * @param  int<0, 9>  $decimals
     */
    public static function format(int $nano, int $decimals = 4): string
    {
        $sign = $nano < 0 ? '-' : '';
        $abs = abs($nano);
        $smallest = 10 ** (9 - $decimals);

        if ($abs > 0 && $abs < $smallest / 2) {
            return $sign.'<$'.self::nanoToUsd($smallest, $decimals);
        }

        return $sign.'$'.self::nanoToUsd($abs, $decimals);
    }

    /**
     * Serialised for the frontend: exact value plus display strings.
     *
     * @return array{nano: int, usd: string, formatted: string}|null
     */
    public static function toArray(?int $nano): ?array
    {
        if ($nano === null) {
            return null;
        }

        return [
            'nano' => $nano,
            'usd' => self::nanoToUsd($nano),
            'formatted' => self::format($nano),
        ];
    }
}
