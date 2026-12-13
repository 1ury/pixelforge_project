<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import { store as buyCredits } from '@/actions/App/Http/Controllers/CreditController';
import { Button } from '@/components/ui/button';

const page = usePage();
const credits = computed(() => page.props.credits);
const buying = ref<number | null>(null);

function buy(amount: number) {
    router.post(
        buyCredits(),
        { amount },
        {
            preserveScroll: true,
            onStart: () => (buying.value = amount),
            onFinish: () => (buying.value = null),
        },
    );
}
</script>

<template>
    <section
        v-if="credits"
        class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
    >
        <div class="flex items-start justify-between gap-4">
            <div>
                <p
                    class="flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <Wallet class="size-4" /> Available credits
                </p>
                <p
                    class="mt-1 text-2xl font-semibold tabular-nums"
                    :title="`${credits.available.usd} USD`"
                >
                    {{ credits.available.formatted }}
                </p>
                <p
                    v-if="credits.reserved.nano > 0"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    {{ credits.balance.formatted }} balance −
                    {{ credits.reserved.formatted }} reserved for running
                    generations
                </p>
            </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <span class="text-xs text-muted-foreground">Buy credits:</span>
            <Button
                v-for="pack in credits.packs"
                :key="pack"
                size="sm"
                variant="outline"
                :disabled="buying !== null"
                @click="buy(pack)"
            >
                +${{ pack }}
            </Button>
        </div>
    </section>
</template>
