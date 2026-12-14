<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdminReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_see_the_report(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.report'))->assertForbidden();
    }

    public function test_reports_spend_cost_and_profit_per_utc_completion_day_and_reconciles_with_pixelforge(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $alice = User::factory()->create(['name' => 'Alice']);

        // Created on the 1st but completed just after midnight UTC: billed on the 2nd.
        $this->succeeded($alice, '2026-12-02 00:00:05', 169_080_000, [41, 0, 3300, 2950]);
        $this->succeeded($admin, '2026-12-02 13:00:00', 62_810_000, [12, 0, 1100, 1500]);
        // Failed generations never count.
        Generation::factory()->for($alice)->create(['status' => GenerationStatus::Failed, 'completed_at' => '2026-12-02 14:00:00']);

        Http::fake(['*/usage*' => Http::response([
            'object' => 'usage',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-02',
            'data' => [
                $this->usageDay('2026-12-01', 0, [0, 0, 0, 0], '0.000000000'),
                $this->usageDay('2026-12-02', 2, [53, 0, 4400, 4450], '0.231890000'),
            ],
            'total' => [],
        ])]);

        $this->actingAs($admin)
            ->get(route('admin.report', ['start' => '2026-12-01', 'end' => '2026-12-02']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/Report')
                ->where('report.totals.provider_cost.usd', '0.231890000')
                ->where('report.totals.charged.usd', '0.289862500')
                ->where('report.totals.profit.usd', '0.057972500')
                ->where('report.days.0.date', '2026-12-02')
                ->where('report.days.0.generations', 2)
                ->where('report.days.0.pixelforge.matches', true)
                ->where('report.days.1.date', '2026-12-01')
                ->where('report.days.1.generations', 0)
                ->has('report.users', 2)
                ->where('report.users.0.user.name', 'Alice')
                ->where('report.users.0.charged.usd', '0.211350000')
                ->where('report.reconciled', true));
    }

    public function test_flags_days_that_do_not_match_pixelforge(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->succeeded($admin, '2026-12-02 13:00:00', 62_810_000, [12, 0, 1100, 1500]);

        Http::fake(['*/usage*' => Http::response([
            'data' => [$this->usageDay('2026-12-02', 1, [12, 0, 1100, 1500], '0.062815000')],
        ])]);

        $this->actingAs($admin)
            ->get(route('admin.report', ['start' => '2026-12-02', 'end' => '2026-12-02']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('report.days.0.pixelforge.matches', false)
                ->where('report.days.0.pixelforge.difference.nano', -5_000)
                ->where('report.reconciled', false));
    }

    public function test_a_day_pixelforge_leaves_out_does_not_count_as_reconciled(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->succeeded($admin, '2026-12-02 13:00:00', 62_810_000, [12, 0, 1100, 1500]);
        Http::fake(['*/usage*' => Http::response(['data' => []])]);

        $this->actingAs($admin)
            ->get(route('admin.report', ['start' => '2026-12-02', 'end' => '2026-12-02']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('report.days.0.pixelforge.matches', false)
                ->where('report.days.0.pixelforge.difference.nano', 62_810_000)
                ->where('report.reconciled', false));
    }

    public function test_still_reports_our_numbers_when_the_usage_endpoint_is_down(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->succeeded($admin, '2026-12-02 13:00:00', 62_810_000, [12, 0, 1100, 1500]);
        Http::fake(['*/usage*' => Http::response([], 503)]);

        $this->actingAs($admin)
            ->get(route('admin.report', ['start' => '2026-12-02', 'end' => '2026-12-02']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('report.totals.provider_cost.nano', 62_810_000)
                ->where('report.days.0.pixelforge', null)
                ->where('report.reconciled', false)
                ->whereNot('report.usage_error', null));
    }

    /** @param array{0: int, 1: int, 2: int, 3: int} $tokens */
    private function succeeded(User $user, string $completedAt, int $providerCost, array $tokens): void
    {
        Generation::factory()->for($user)->create([
            'status' => GenerationStatus::Succeeded,
            'created_at' => '2026-12-01 23:59:50',
            'completed_at' => $completedAt,
            'provider_cost_nano' => $providerCost,
            'user_charge_nano' => intdiv($providerCost * 125, 100),
            'input_text_tokens' => $tokens[0],
            'input_image_tokens' => $tokens[1],
            'output_tokens' => $tokens[2],
            'reasoning_tokens' => $tokens[3],
        ]);
    }

    /** @param array{0: int, 1: int, 2: int, 3: int} $tokens */
    private function usageDay(string $date, int $generations, array $tokens, string $cost): array
    {
        return [
            'date' => $date,
            'generations' => $generations,
            'input_text_tokens' => $tokens[0],
            'input_image_tokens' => $tokens[1],
            'output_tokens' => $tokens[2],
            'reasoning_tokens' => $tokens[3],
            'cost_usd' => $cost,
        ];
    }
}
