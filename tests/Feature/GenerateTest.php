<?php

namespace Tests\Feature;

use App\Billing\Money;
use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class GenerateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake(['*/pricing' => Http::response(['object' => 'pricing', ...config('pixelforge.fallback_pricing')])]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('generations.index'))->assertRedirect(route('login'));
    }

    public function test_the_page_shows_pricing_and_the_users_generations(): void
    {
        $user = User::factory()->create();
        Generation::factory()->for($user)->create();
        Generation::factory()->create(); // someone else's

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Generate')
                ->has('generations', 1)
                ->where('pricing.rates.output_tokens', '40.00')
                ->where('markupPercent', 25));
    }

    public function test_the_page_falls_back_to_the_configured_pricing_when_pixelforge_is_down(): void
    {
        Http::swap(new Factory);
        Http::fake(['*/pricing' => Http::response([], 503)]);

        $this->actingAs(User::factory()->create())
            ->get(route('generations.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('pricing.rates.output_tokens', config('pixelforge.fallback_pricing.rates.output_tokens')));

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/pricing'));
    }

    public function test_starting_a_generation_reserves_its_maximum_cost(): void
    {
        $user = User::factory()->create(['balance_nano' => 1_000_000_000]);

        $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png', ''],
        ])->assertRedirect(route('generations.index'));

        $generation = Generation::query()->sole();
        $this->assertSame(GenerationStatus::Submitting, $generation->status);
        $this->assertSame(['https://example.com/a.png', 'https://example.com/b.png'], $generation->reference_images);
        // The documented worst case ($0.373875) plus 25%.
        $this->assertSame(467_343_750, $generation->estimated_max_nano);
        $this->assertSame(467_343_750, $generation->hold_nano);
        $this->assertSame(467_343_750, $user->fresh()->reserved_nano);
        $this->assertSame(1_000_000_000, $user->fresh()->balance_nano);

        Queue::assertPushed(SubmitGeneration::class);
    }

    public function test_a_user_who_cannot_afford_the_maximum_cost_is_blocked(): void
    {
        $user = User::factory()->create(['balance_nano' => 100_000_000]); // $0.10

        $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => 'A castle',
            'size' => '1536x1024',
            'quality' => 'high',
        ])->assertSessionHasErrors('credits');

        $this->assertDatabaseCount('generations', 0);
        Queue::assertNothingPushed();
    }

    public function test_credits_held_by_running_generations_are_not_available(): void
    {
        $user = User::factory()->create(['balance_nano' => 1_000_000_000, 'reserved_nano' => 900_000_000]);

        $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => 'A castle', 'size' => '1024x1024', 'quality' => 'high',
        ])->assertSessionHasErrors('credits');
    }

    public function test_requests_are_validated_against_pixelforges_limits(): void
    {
        $user = User::factory()->create(['balance_nano' => 10_000_000_000]);

        $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => str_repeat('a', 4001),
            'size' => '800x600',
            'quality' => 'ultra',
            'reference_images' => array_fill(0, 5, 'https://example.com/a.png'),
        ])->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images']);

        $this->actingAs($user)->post(route('generations.store'), [
            'prompt' => 'ok', 'size' => '1024x1024', 'quality' => 'low',
            'reference_images' => ['ftp://example.com/a.png'],
        ])->assertSessionHasErrors('reference_images.0');

        $this->assertDatabaseCount('generations', 0);
    }

    public function test_a_failed_generation_can_be_retried(): void
    {
        $user = User::factory()->create(['balance_nano' => 1_000_000_000]);
        $failed = Generation::factory()->for($user)->create(['status' => GenerationStatus::Failed, 'prompt' => 'Again']);

        $this->actingAs($user)->post(route('generations.retry', $failed))->assertRedirect();

        $this->assertSame(2, Generation::query()->where('prompt', 'Again')->count());
    }

    public function test_users_cannot_retry_other_users_generations(): void
    {
        $other = Generation::factory()->create();

        $this->actingAs(User::factory()->create(['balance_nano' => 1_000_000_000]))
            ->post(route('generations.retry', $other))
            ->assertNotFound();
    }

    public function test_buying_credits_adds_to_the_balance(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('credits.store'), ['amount' => 10])->assertRedirect();

        $this->assertSame(Money::usdToNano(10), $user->fresh()->balance_nano);
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $user->id,
            'type' => CreditTransactionType::Purchase->value,
            'amount_nano' => 10_000_000_000,
        ]);
    }

    public function test_only_the_offered_credit_packs_can_be_bought(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('credits.store'), ['amount' => 1_000_000])->assertSessionHasErrors('amount');
        $this->assertSame(0, $user->fresh()->balance_nano);
    }

    public function test_new_accounts_get_welcome_credits(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'new@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::query()->where('email', 'new@example.com')->sole();
        $this->assertSame(2_000_000_000, $user->balance_nano);
        $this->assertSame(1, $user->creditTransactions()->where('type', CreditTransactionType::Bonus)->count());
    }
}
