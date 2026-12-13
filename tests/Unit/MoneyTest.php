<?php

namespace Tests\Unit;

use App\Billing\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_converts_between_usd_strings_and_nanodollars(): void
    {
        $this->assertSame(169_080_000, Money::usdToNano('0.169080000'));
        $this->assertSame(5_000_000_000, Money::usdToNano(5));
        $this->assertSame('0.169080000', Money::nanoToUsd(169_080_000));
    }

    public function test_formats_for_display(): void
    {
        $this->assertSame('$0.4673', Money::format(467_343_750));
        $this->assertSame('$2.0000', Money::format(2_000_000_000));
        $this->assertSame('<$0.0001', Money::format(5_000));
        $this->assertSame('$0.0000', Money::format(0));
        $this->assertSame('-$0.0785', Money::format(-78_512_500));
    }
}
