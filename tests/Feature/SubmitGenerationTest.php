<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class SubmitGenerationTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    private const HOLD = 100_000_000;

    private User $user;

    private Generation $generation;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        $this->user = User::factory()->create(['balance_nano' => 1_000_000_000, 'reserved_nano' => self::HOLD]);
        $this->generation = Generation::factory()->for($this->user)->create([
            'hold_nano' => self::HOLD,
            'reference_images' => ['https://example.com/a.png'],
        ]);
    }

    public function test_submits_with_the_generation_id_as_idempotency_key(): void
    {
        Http::fake(['*/generations' => Http::response($this->remoteGeneration($this->generation, 'queued'), 202)]);

        $this->runJob();

        Http::assertSent(fn (Request $request) => $request->hasHeader('Idempotency-Key', $this->generation->id)
            && $request['metadata'] === ['local_id' => $this->generation->id]
            && $request['reference_images'] === ['https://example.com/a.png']
            && ! isset($request['unknown']));

        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertNotNull($generation->pixelforge_id);
        $this->assertSame(self::RATES, $generation->rates);
    }

    public function test_an_overloaded_response_is_retried_with_backoff(): void
    {
        Http::fake(['*/generations' => Http::response(['error' => [
            'type' => 'api_error', 'code' => 'overloaded', 'message' => 'Overloaded.',
        ]], 503, ['Retry-After' => '2'])]);

        $job = $this->runJob();

        $job->assertReleased(delay: 2);
        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Submitting, $generation->status);
        $this->assertSame(1, $generation->transient_failures);
        $this->assertSame(self::HOLD, $generation->hold_nano);
    }

    public function test_a_rate_limit_waits_as_long_as_pixelforge_asks_without_counting_as_a_failure(): void
    {
        Http::fake(['*/generations' => Http::response(['error' => [
            'type' => 'rate_limit_error', 'code' => 'rate_limit_exceeded', 'message' => 'Slow down.',
        ]], 429, ['Retry-After' => '30'])]);

        $this->runJob()->assertReleased(delay: 30);
        $this->assertSame(0, $this->generation->fresh()->transient_failures);
    }

    public function test_waits_locally_without_calling_pixelforge_while_all_slots_are_busy(): void
    {
        Generation::factory()->count(3)->create(['status' => GenerationStatus::Processing]);

        $this->runJob()->assertReleased(delay: 5);

        Http::assertNothingSent();
        $this->assertSame('Waiting for a free Pixelforge slot', $this->generation->fresh()->status_detail);
    }

    public function test_gives_up_waiting_for_a_slot_after_the_deadline_for_free(): void
    {
        $this->generation->forceFill(['created_at' => now()->subMinutes(20)])->save();
        Http::fake(['*/generations' => Http::response(['error' => [
            'type' => 'rate_limit_error', 'code' => 'concurrency_limit_exceeded', 'message' => 'Busy.',
        ]], 429, ['Retry-After' => '5'])]);

        $this->runJob()->assertNotReleased();

        $this->assertFailedForFree('concurrency_limit_exceeded');
    }

    public function test_waits_for_a_free_slot_when_the_concurrency_limit_is_hit(): void
    {
        Http::fake(['*/generations' => Http::response(['error' => [
            'type' => 'rate_limit_error', 'code' => 'concurrency_limit_exceeded', 'message' => 'Busy.',
        ]], 429, ['Retry-After' => '5'])]);

        $this->runJob()->assertReleased(delay: 5);

        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Submitting, $generation->status);
        $this->assertSame('Waiting for a free Pixelforge slot', $generation->status_detail);
        $this->assertSame(0, $generation->transient_failures);
    }

    public function test_gives_up_after_too_many_transient_failures_without_charging(): void
    {
        $this->generation->update(['transient_failures' => 5]);
        Http::fake(['*/generations' => Http::response(['error' => [
            'type' => 'api_error', 'code' => 'overloaded', 'message' => 'Overloaded.',
        ]], 503)]);

        $this->runJob()->assertNotReleased();

        $this->assertFailedForFree('overloaded');
    }

    public function test_a_content_policy_rejection_fails_immediately_and_is_free(): void
    {
        Http::fake(['*/generations' => Http::response(['error' => [
            'type' => 'invalid_request_error', 'code' => 'content_policy_violation', 'message' => 'Rejected.',
        ]], 400)]);

        $this->runJob()->assertNotReleased();

        $this->assertFailedForFree('content_policy_violation');
        $this->assertStringContainsString('content policy', $this->generation->fresh()->error_message);
    }

    public function test_does_nothing_if_the_generation_was_already_accepted(): void
    {
        $this->generation->update(['status' => GenerationStatus::Processing]);

        $this->runJob();

        Http::assertNothingSent();
    }

    private function runJob(): SubmitGeneration
    {
        $job = (new SubmitGeneration($this->generation))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        return $job;
    }

    private function assertFailedForFree(string $errorCode): void
    {
        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame($errorCode, $generation->error_code);
        $this->assertSame(0, $generation->hold_nano);

        $this->user->refresh();
        $this->assertSame(1_000_000_000, $this->user->balance_nano);
        $this->assertSame(0, $this->user->reserved_nano);
    }
}
