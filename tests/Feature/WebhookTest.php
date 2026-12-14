<?php

namespace Tests\Feature;

use App\Billing\CreditLedger;
use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Generations\GenerationStateMachine;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\WebhookSignature;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    private const HOLD = 100_000_000; // $0.10 reserved up front

    private User $user;

    private Generation $generation;

    protected function setUp(): void
    {
        parent::setUp();
        config(['pixelforge.webhook_secret' => 'whsec_test']);

        $this->user = User::factory()->create(['balance_nano' => 1_000_000_000, 'reserved_nano' => self::HOLD]);
        $this->generation = Generation::factory()->for($this->user)->create([
            'status' => GenerationStatus::Queued,
            'hold_nano' => self::HOLD,
            'estimated_max_nano' => self::HOLD,
        ]);
        $this->generation->update(['pixelforge_id' => $this->remoteGeneration($this->generation, 'queued')['id']]);
    }

    public function test_a_succeeded_event_records_the_exact_cost_and_charges_the_user(): void
    {
        $this->deliver($this->webhookEvent('evt_1', $this->remoteGeneration($this->generation, 'succeeded')))
            ->assertNoContent();

        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(self::SUCCEEDED_PROVIDER_COST_NANO, $generation->provider_cost_nano);
        $this->assertSame(self::SUCCEEDED_CHARGE_NANO, $generation->user_charge_nano);
        $this->assertSame(1100, $generation->output_tokens);
        $this->assertNotNull($generation->image_url);
        $this->assertSame(0, $generation->hold_nano);

        $this->user->refresh();
        $this->assertSame(1_000_000_000 - self::SUCCEEDED_CHARGE_NANO, $this->user->balance_nano);
        $this->assertSame(0, $this->user->reserved_nano);
    }

    public function test_the_same_event_delivered_twice_is_recorded_once(): void
    {
        $event = $this->webhookEvent('evt_dup', $this->remoteGeneration($this->generation, 'succeeded'));

        $this->deliver($event)->assertNoContent();
        $this->deliver($event)->assertNoContent();

        $this->assertSame(1, CreditTransaction::query()->where('type', CreditTransactionType::Charge)->count());
        $this->assertSame(1_000_000_000 - self::SUCCEEDED_CHARGE_NANO, $this->user->fresh()->balance_nano);
        $this->assertDatabaseCount('webhook_events', 1);
    }

    public function test_the_same_outcome_reported_twice_under_different_event_ids_is_charged_once(): void
    {
        // E.g. a webhook plus a poll, or a resent event.
        $remote = $this->remoteGeneration($this->generation, 'succeeded');

        $this->deliver($this->webhookEvent('evt_a', $remote))->assertNoContent();
        $this->deliver($this->webhookEvent('evt_b', $remote))->assertNoContent();
        app(GenerationStateMachine::class)->apply($this->generation, $remote);

        $this->assertSame(1, CreditTransaction::query()->where('type', CreditTransactionType::Charge)->count());
        $this->assertSame(1_000_000_000 - self::SUCCEEDED_CHARGE_NANO, $this->user->fresh()->balance_nano);
    }

    public function test_a_late_processing_event_does_not_move_a_finished_generation_back(): void
    {
        $this->deliver($this->webhookEvent('evt_done', $this->remoteGeneration($this->generation, 'succeeded')));
        $this->deliver($this->webhookEvent('evt_late', $this->remoteGeneration($this->generation, 'processing')))
            ->assertNoContent();

        $this->assertSame(GenerationStatus::Succeeded, $this->generation->fresh()->status);
    }

    public function test_a_late_failed_event_does_not_undo_a_success(): void
    {
        $this->deliver($this->webhookEvent('evt_done', $this->remoteGeneration($this->generation, 'succeeded')));
        $this->deliver($this->webhookEvent('evt_odd', $this->remoteGeneration($this->generation, 'failed')));

        $this->assertSame(GenerationStatus::Succeeded, $this->generation->fresh()->status);
        $this->assertSame(1_000_000_000 - self::SUCCEEDED_CHARGE_NANO, $this->user->fresh()->balance_nano);
    }

    public function test_a_failed_generation_is_free_and_releases_its_hold(): void
    {
        $this->deliver($this->webhookEvent('evt_fail', $this->remoteGeneration($this->generation, 'failed')))
            ->assertNoContent();

        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('generation_failed', $generation->error_code);
        $this->assertNull($generation->user_charge_nano);

        $this->user->refresh();
        $this->assertSame(1_000_000_000, $this->user->balance_nano);
        $this->assertSame(0, $this->user->reserved_nano);
        $this->assertSame(0, CreditTransaction::query()->where('type', CreditTransactionType::Charge)->count());
    }

    public function test_a_webhook_that_arrives_before_the_post_response_is_matched_by_local_id(): void
    {
        $pending = Generation::factory()->for($this->user)->create(['status' => GenerationStatus::Submitting]);
        $remote = $this->remoteGeneration($pending, 'processing');

        $this->deliver($this->webhookEvent('evt_early', $remote))->assertNoContent();

        $pending->refresh();
        $this->assertSame(GenerationStatus::Processing, $pending->status);
        $this->assertSame($remote['id'], $pending->pixelforge_id);

        // The POST response (status queued) lands afterwards and must not regress it.
        app(GenerationStateMachine::class)->apply($pending, $this->remoteGeneration($pending, 'queued'));
        $this->assertSame(GenerationStatus::Processing, $pending->fresh()->status);
    }

    public function test_a_success_after_an_unconfirmed_submission_is_charged_once(): void
    {
        // The POST never answered, so we gave up and released the hold.
        $pending = $this->pendingSubmission();
        app(GenerationStateMachine::class)->failSubmission($pending, 'submission_unconfirmed', 'Not confirmed.');
        $this->assertSame(self::HOLD, $this->user->fresh()->reserved_nano); // only the setUp generation's

        // Pixelforge did create it: we were billed and the image exists.
        $remote = $this->remoteGeneration($pending, 'succeeded');
        $this->deliver($this->webhookEvent('evt_late_1', $remote))->assertNoContent();
        $this->deliver($this->webhookEvent('evt_late_2', $remote))->assertNoContent();

        $this->assertSame(GenerationStatus::Succeeded, $pending->fresh()->status);
        $this->assertNull($pending->fresh()->error_code);
        $this->assertSame(1_000_000_000 - self::SUCCEEDED_CHARGE_NANO, $this->user->fresh()->balance_nano);
        $this->assertSame(self::HOLD, $this->user->fresh()->reserved_nano);
        $this->assertSame(1, CreditTransaction::query()->where('type', CreditTransactionType::Charge)->count());
    }

    public function test_a_rejected_submission_is_not_revived_by_a_later_success(): void
    {
        $pending = $this->pendingSubmission();
        app(GenerationStateMachine::class)->failSubmission($pending, 'content_policy_violation', 'Rejected.');

        $this->deliver($this->webhookEvent('evt_odd', $this->remoteGeneration($pending, 'succeeded')));

        $this->assertSame(GenerationStatus::Failed, $pending->fresh()->status);
        $this->assertSame(1_000_000_000, $this->user->fresh()->balance_nano);
    }

    public function test_the_database_refuses_a_second_charge_for_a_generation(): void
    {
        // Backstop below the state machine: call the ledger twice directly.
        $ledger = app(CreditLedger::class);
        $ledger->charge($this->generation, self::SUCCEEDED_CHARGE_NANO);

        try {
            $ledger->charge($this->generation, self::SUCCEEDED_CHARGE_NANO);
            $this->fail('A second charge was accepted.');
        } catch (UniqueConstraintViolationException) {
            // Expected.
        }

        $this->assertSame(1_000_000_000 - self::SUCCEEDED_CHARGE_NANO, $this->user->fresh()->balance_nano);
        $this->assertSame(0, $this->user->fresh()->reserved_nano);
    }

    private function pendingSubmission(): Generation
    {
        $this->user->increment('reserved_nano', self::HOLD);

        return Generation::factory()->for($this->user)->create([
            'status' => GenerationStatus::Submitting,
            'hold_nano' => self::HOLD,
        ]);
    }

    public function test_an_invalid_signature_is_rejected_and_changes_nothing(): void
    {
        $body = json_encode($this->webhookEvent('evt_forged', $this->remoteGeneration($this->generation, 'succeeded')));

        $this->call('POST', '/api/webhooks/pixelforge', [], [], [], [
            'HTTP_PIXELFORGE_SIGNATURE' => 't='.time().',v1='.str_repeat('0', 64),
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(400);

        $this->assertSame(GenerationStatus::Queued, $this->generation->fresh()->status);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_ping_events_are_acknowledged(): void
    {
        $this->deliver(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping', 'data' => []])->assertNoContent();
    }

    public function test_events_for_unknown_generations_are_acknowledged(): void
    {
        $other = Generation::factory()->make(['id' => '00000000-0000-0000-0000-000000000000']);

        $this->deliver($this->webhookEvent('evt_x', $this->remoteGeneration($other, 'succeeded')))->assertNoContent();
        $this->assertSame(0, CreditTransaction::query()->count());
    }

    /** @param array<string, mixed> $event */
    private function deliver(array $event): TestResponse
    {
        $body = json_encode($event);

        return $this->call('POST', '/api/webhooks/pixelforge', [], [], [], [
            'HTTP_PIXELFORGE_SIGNATURE' => app(WebhookSignature::class)->header($body, time()),
            'HTTP_PIXELFORGE_EVENT_ID' => $event['id'],
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }
}
