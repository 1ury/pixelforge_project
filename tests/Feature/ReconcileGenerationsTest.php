<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class ReconcileGenerationsTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    public function test_polls_generations_whose_webhooks_never_arrived(): void
    {
        $user = User::factory()->create(['balance_nano' => 1_000_000_000, 'reserved_nano' => 100_000_000]);
        $quiet = Generation::factory()->for($user)->create(['status' => GenerationStatus::Processing, 'hold_nano' => 100_000_000]);
        $remote = $this->remoteGeneration($quiet, 'succeeded');
        $quiet->forceFill(['pixelforge_id' => $remote['id'], 'updated_at' => now()->subMinutes(5)])->saveQuietly();

        $recent = Generation::factory()->for($user)->create(['status' => GenerationStatus::Processing, 'pixelforge_id' => 'gen_recent']);

        Http::fake(["*/generations/{$remote['id']}" => Http::response($remote)]);

        $this->artisan('pixelforge:reconcile')->assertSuccessful();

        $this->assertSame(GenerationStatus::Succeeded, $quiet->fresh()->status);
        $this->assertSame(self::SUCCEEDED_CHARGE_NANO, $quiet->fresh()->user_charge_nano);
        $this->assertSame(1_000_000_000 - self::SUCCEEDED_CHARGE_NANO, $user->fresh()->balance_nano);
        $this->assertSame(GenerationStatus::Processing, $recent->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_resubmits_generations_whose_submission_job_was_lost(): void
    {
        Queue::fake();
        $stalled = Generation::factory()->create(['created_at' => now()->subMinutes(10), 'last_submit_attempt_at' => now()->subMinutes(9)]);
        Generation::factory()->create(['created_at' => now()->subMinutes(10), 'last_submit_attempt_at' => now()->subSeconds(10)]);

        $this->artisan('pixelforge:reconcile')->assertSuccessful();

        Queue::assertPushed(SubmitGeneration::class, 1);
        Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job) => $job->generation->is($stalled));
    }
}
