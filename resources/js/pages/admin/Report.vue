<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CheckCircle2, ChevronRight, CircleAlert } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { report as reportRoute } from '@/routes/admin';
import type { Money, TokenUsage } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Admin report', href: reportRoute() }],
    },
});

type Totals = {
    generations: number;
    charged: Money;
    provider_cost: Money;
    profit: Money;
    tokens: TokenUsage;
};

type UserTotals = Totals & {
    user: { id: number; name: string; email: string };
};

type Day = Totals & {
    date: string;
    users: UserTotals[];
    pixelforge: {
        generations: number;
        cost: Money;
        tokens: TokenUsage;
        difference: Money;
        matches: boolean;
    } | null;
};

const props = defineProps<{
    report: {
        start: string;
        end: string;
        totals: Totals;
        days: Day[];
        users: UserTotals[];
        usage_error: string | null;
        reconciled: boolean;
    };
}>();

const start = ref(props.report.start);
const end = ref(props.report.end);
const expanded = ref<Set<string>>(new Set());

function apply() {
    router.get(reportRoute({ query: { start: start.value, end: end.value } }));
}

function toggle(date: string) {
    const next = new Set(expanded.value);

    if (next.has(date)) {
        next.delete(date);
    } else {
        next.add(date);
    }

    expanded.value = next;
}
</script>

<template>
    <Head title="Admin report" />

    <div class="flex flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">
                    Credit spend, provider costs and profit
                </h1>
                <p class="text-sm text-muted-foreground">
                    Days are UTC and grouped by completion time, the way
                    Pixelforge bills them. Amounts are exact (9 decimals).
                </p>
            </div>
            <form class="flex items-end gap-2" @submit.prevent="apply">
                <div class="grid gap-1">
                    <Label for="start" class="text-xs">From</Label>
                    <Input id="start" v-model="start" type="date" class="h-8" />
                </div>
                <div class="grid gap-1">
                    <Label for="end" class="text-xs">To</Label>
                    <Input id="end" v-model="end" type="date" class="h-8" />
                </div>
                <Button size="sm" type="submit">Apply</Button>
            </form>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Credit spend</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    ${{ report.totals.charged.usd }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ report.totals.generations }} succeeded generations
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Provider costs</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    ${{ report.totals.provider_cost.usd }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Profit</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    ${{ report.totals.profit.usd }}
                </p>
            </div>
            <div
                class="rounded-xl border p-4"
                :class="
                    report.reconciled
                        ? 'border-emerald-300 dark:border-emerald-800'
                        : 'border-amber-300 dark:border-amber-800'
                "
            >
                <p class="text-sm text-muted-foreground">
                    Matches Pixelforge /v1/usage
                </p>
                <p
                    class="mt-1 flex items-center gap-2 text-lg font-semibold"
                    :class="
                        report.reconciled
                            ? 'text-emerald-700 dark:text-emerald-400'
                            : 'text-amber-700 dark:text-amber-400'
                    "
                >
                    <CheckCircle2 v-if="report.reconciled" class="size-5" />
                    <CircleAlert v-else class="size-5" />
                    {{ report.reconciled ? 'Every day matches' : 'Mismatch' }}
                </p>
                <p v-if="report.usage_error" class="text-xs text-red-600">
                    {{ report.usage_error }}
                </p>
            </div>
        </div>

        <section>
            <h2 class="mb-2 text-sm font-medium">By day</h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm tabular-nums">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-3 py-2">Date (UTC)</th>
                            <th class="px-3 py-2 text-right">Generations</th>
                            <th class="px-3 py-2 text-right">Credit spend</th>
                            <th class="px-3 py-2 text-right">
                                Provider cost (ours)
                            </th>
                            <th class="px-3 py-2 text-right">
                                Pixelforge reports
                            </th>
                            <th class="px-3 py-2 text-right">Profit</th>
                            <th class="px-3 py-2 text-center">Match</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="day in report.days" :key="day.date">
                            <tr
                                class="border-t"
                                :class="{
                                    'cursor-pointer hover:bg-muted/40':
                                        day.users.length,
                                    'text-muted-foreground':
                                        day.generations === 0 &&
                                        !day.pixelforge?.generations,
                                }"
                                @click="day.users.length && toggle(day.date)"
                            >
                                <td class="px-3 py-2">
                                    <span
                                        class="inline-flex items-center gap-1"
                                    >
                                        <ChevronRight
                                            v-if="day.users.length"
                                            class="size-3 transition-transform"
                                            :class="{
                                                'rotate-90': expanded.has(
                                                    day.date,
                                                ),
                                            }"
                                        />
                                        {{ day.date }}
                                    </span>
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{ day.generations }}
                                    <span
                                        v-if="day.pixelforge"
                                        class="text-xs text-muted-foreground"
                                        >/
                                        {{ day.pixelforge.generations }}</span
                                    >
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{ day.charged.usd }}
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{ day.provider_cost.usd }}
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{ day.pixelforge?.cost.usd ?? '—' }}
                                </td>
                                <td class="px-3 py-2 text-right">
                                    {{ day.profit.usd }}
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <span
                                        v-if="!day.pixelforge"
                                        class="text-muted-foreground"
                                        >—</span
                                    >
                                    <CheckCircle2
                                        v-else-if="day.pixelforge.matches"
                                        class="mx-auto size-4 text-emerald-600"
                                    />
                                    <span
                                        v-else
                                        class="text-xs text-amber-700 dark:text-amber-400"
                                        :title="`Tokens ours: ${JSON.stringify(day.tokens)} / Pixelforge: ${JSON.stringify(day.pixelforge.tokens)}`"
                                        >Δ
                                        {{
                                            day.pixelforge.difference.usd
                                        }}</span
                                    >
                                </td>
                            </tr>
                            <template v-if="expanded.has(day.date)">
                                <tr
                                    v-for="row in day.users"
                                    :key="`${day.date}-${row.user.id}`"
                                    class="bg-muted/20 text-xs"
                                >
                                    <td class="py-1.5 pr-3 pl-8">
                                        {{ row.user.name }}
                                        <span class="text-muted-foreground">{{
                                            row.user.email
                                        }}</span>
                                    </td>
                                    <td class="px-3 py-1.5 text-right">
                                        {{ row.generations }}
                                    </td>
                                    <td class="px-3 py-1.5 text-right">
                                        {{ row.charged.usd }}
                                    </td>
                                    <td class="px-3 py-1.5 text-right">
                                        {{ row.provider_cost.usd }}
                                    </td>
                                    <td />
                                    <td class="px-3 py-1.5 text-right">
                                        {{ row.profit.usd }}
                                    </td>
                                    <td />
                                </tr>
                            </template>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>

        <section>
            <h2 class="mb-2 text-sm font-medium">By user</h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm tabular-nums">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-3 py-2">User</th>
                            <th class="px-3 py-2 text-right">Generations</th>
                            <th class="px-3 py-2 text-right">Credit spend</th>
                            <th class="px-3 py-2 text-right">Provider cost</th>
                            <th class="px-3 py-2 text-right">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="report.users.length === 0">
                            <td
                                colspan="5"
                                class="px-3 py-6 text-center text-muted-foreground"
                            >
                                No succeeded generations in this period.
                            </td>
                        </tr>
                        <tr
                            v-for="row in report.users"
                            :key="row.user.id"
                            class="border-t"
                        >
                            <td class="px-3 py-2">
                                {{ row.user.name }}
                                <span class="text-xs text-muted-foreground">{{
                                    row.user.email
                                }}</span>
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ row.generations }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ row.charged.usd }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ row.provider_cost.usd }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ row.profit.usd }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
