<?php

namespace Tests\Unit;

use App\Pixelforge\WebhookSignature;
use PHPUnit\Framework\TestCase;

class WebhookSignatureTest extends TestCase
{
    private const NOW = 1_797_000_000;

    private WebhookSignature $signature;

    protected function setUp(): void
    {
        $this->signature = new WebhookSignature('whsec_test', 300);
    }

    public function test_accepts_a_valid_signature(): void
    {
        $body = '{"id":"evt_1"}';
        $expected = hash_hmac('sha256', self::NOW.'.'.$body, 'whsec_test');

        $this->assertTrue($this->signature->verify($body, 't='.self::NOW.',v1='.$expected, self::NOW));
    }

    public function test_rejects_a_tampered_body(): void
    {
        $header = $this->signature->header('{"id":"evt_1"}', self::NOW);

        $this->assertFalse($this->signature->verify('{"id":"evt_2"}', $header, self::NOW));
    }

    public function test_rejects_a_signature_made_with_another_secret(): void
    {
        $header = (new WebhookSignature('whsec_other', 300))->header('{}', self::NOW);

        $this->assertFalse($this->signature->verify('{}', $header, self::NOW));
    }

    public function test_rejects_old_and_future_timestamps(): void
    {
        $this->assertFalse($this->signature->verify('{}', $this->signature->header('{}', self::NOW - 301), self::NOW));
        $this->assertFalse($this->signature->verify('{}', $this->signature->header('{}', self::NOW + 301), self::NOW));
        $this->assertTrue($this->signature->verify('{}', $this->signature->header('{}', self::NOW - 299), self::NOW));
    }

    public function test_rejects_missing_or_malformed_headers(): void
    {
        $this->assertFalse($this->signature->verify('{}', null, self::NOW));
        $this->assertFalse($this->signature->verify('{}', 'garbage', self::NOW));
        $this->assertFalse($this->signature->verify('{}', 'v1=abc', self::NOW));
    }

    public function test_rejects_everything_when_no_secret_is_configured(): void
    {
        $unconfigured = new WebhookSignature('', 300);

        $this->assertFalse($unconfigured->verify('{}', $unconfigured->header('{}', self::NOW), self::NOW));
    }
}
