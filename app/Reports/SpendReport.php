<?php

namespace App\Reports;

use App\Billing\Money;
use App\Billing\TokenUsage;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Operator view of the money: what users were charged, what Pixelforge charged
 * us, and the profit, per UTC day and per user.
 *
 * Days are bucketed by completion time in UTC, as Pixelforge bills them, so
 * each day can be checked line by line against GET /v1/usage.
 */
final class SpendReport
{
    public function __construct(private readonly PixelforgeClient $pixelforge) {}

    /** @return array<string, mixed> */
    public function build(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $generations = Generation::query()
            ->with('user:id,name,email')
            ->where('status', GenerationStatus::Succeeded)
            ->where('completed_at', '>=', $start->startOfDay())
            ->where('completed_at', '<', $end->addDay()->startOfDay())
            ->get();

        [$usage, $usageError] = $this->pixelforgeUsage($start, $end);
        $byDay = $generations->groupBy(fn (Generation $g) => $g->completed_at->utc()->toDateString());

        $dates = [];
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }

        $days = collect($dates)
            ->map(function (string $day) use ($byDay, $usage, $usageError) {
                $dayGenerations = $byDay->get($day, collect());
                $ours = $this->totals($dayGenerations);
                // A day Pixelforge leaves out means they billed nothing: if we
                // have generations on it, that is a mismatch, not a day to skip.
                $theirs = $usage[$day]
                    ?? ($usageError === null && $ours['generations'] > 0 ? $this->emptyUsageDay() : null);

                return [
                    'date' => $day,
                    ...$ours,
                    'users' => $dayGenerations
                        ->groupBy('user_id')
                        ->map(fn (Collection $userGenerations) => [
                            'user' => $userGenerations->first()->user->only(['id', 'name', 'email']),
                            ...$this->totals($userGenerations),
                        ])
                        ->sortByDesc('charged.nano')
                        ->values(),
                    'pixelforge' => $theirs === null ? null : $this->compare($ours, $theirs),
                ];
            })
            ->reverse()
            ->values();

        $users = $generations
            ->groupBy('user_id')
            ->map(fn (Collection $userGenerations) => [
                'user' => $userGenerations->first()->user->only(['id', 'name', 'email']),
                ...$this->totals($userGenerations),
            ])
            ->sortByDesc('charged.nano')
            ->values();

        return [
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'totals' => $this->totals($generations),
            'days' => $days,
            'users' => $users,
            'usage_error' => $usageError,
            'reconciled' => $usageError === null && $days->every(fn ($day) => $day['pixelforge'] === null || $day['pixelforge']['matches']),
        ];
    }

    /**
     * @param  Collection<int, Generation>  $generations
     * @return array{generations: int, charged: array<string, mixed>, provider_cost: array<string, mixed>, profit: array<string, mixed>, tokens: array<string, int>}
     */
    private function totals(Collection $generations): array
    {
        $charged = (int) $generations->sum('user_charge_nano');
        $provider = (int) $generations->sum('provider_cost_nano');
        $tokens = [];
        foreach (TokenUsage::TYPES as $type) {
            $tokens[$type] = (int) $generations->sum($type);
        }

        return [
            'generations' => $generations->count(),
            'charged' => Money::toArray($charged),
            'provider_cost' => Money::toArray($provider),
            'profit' => Money::toArray($charged - $provider),
            'tokens' => $tokens,
        ];
    }

    /**
     * @param  array<string, mixed>  $ours
     * @param  array<string, mixed>  $theirs  one day of GET /v1/usage
     * @return array<string, mixed>
     */
    private function compare(array $ours, array $theirs): array
    {
        $theirCost = Money::usdToNano($theirs['cost_usd']);
        $tokens = [];
        foreach (TokenUsage::TYPES as $type) {
            $tokens[$type] = (int) $theirs[$type];
        }

        return [
            'generations' => (int) $theirs['generations'],
            'cost' => Money::toArray($theirCost),
            'tokens' => $tokens,
            'difference' => Money::toArray($ours['provider_cost']['nano'] - $theirCost),
            'matches' => $theirCost === $ours['provider_cost']['nano']
                && (int) $theirs['generations'] === $ours['generations']
                && $tokens === $ours['tokens'],
        ];
    }

    /** @return array<string, int|string> */
    private function emptyUsageDay(): array
    {
        return ['generations' => 0, 'cost_usd' => '0', ...array_fill_keys(TokenUsage::TYPES, 0)];
    }

    /** @return array{0: array<string, array<string, mixed>>, 1: ?string} usage keyed by date, and an error */
    private function pixelforgeUsage(CarbonImmutable $start, CarbonImmutable $end): array
    {
        try {
            $response = $this->pixelforge->usage($start->toDateString(), $end->toDateString());
        } catch (PixelforgeException $e) {
            return [[], 'Could not load Pixelforge usage: '.$e->getMessage()];
        }

        $byDate = [];
        foreach ($response['data'] as $day) {
            $byDate[$day['date']] = $day;
        }

        return [$byDate, null];
    }
}
