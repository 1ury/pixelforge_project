<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ChevronDown, ImageOff, RotateCcw } from '@lucide/vue';
import { computed, ref } from 'vue';
import { retry } from '@/actions/App/Http/Controllers/GenerationController';
import StatusBadge from '@/components/generate/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { Generation, TokenType } from '@/types';

const props = defineProps<{ generation: Generation }>();

const showDetails = ref(false);
const retrying = ref(false);

const aspect = computed(() => {
    const [width, height] = props.generation.size.split('x').map(Number);

    return `${width} / ${height}`;
});

const isActive = computed(() =>
    ['submitting', 'queued', 'processing'].includes(props.generation.status),
);

const tokenLabels: Record<TokenType, string> = {
    input_text_tokens: 'Text input',
    input_image_tokens: 'Image input',
    output_tokens: 'Output',
    reasoning_tokens: 'Reasoning',
};

const created = computed(() =>
    new Date(props.generation.created_at).toLocaleString(),
);

function retryGeneration() {
    router.post(
        retry(props.generation.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (retrying.value = true),
            onFinish: () => (retrying.value = false),
        },
    );
}
</script>

<template>
    <article
        class="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border"
    >
        <div
            class="relative flex items-center justify-center bg-muted/50"
            :style="{ aspectRatio: aspect }"
        >
            <img
                v-if="generation.image_url"
                :src="generation.image_url"
                :alt="generation.prompt"
                class="size-full object-cover"
                loading="lazy"
            />
            <div
                v-else-if="isActive"
                class="flex flex-col items-center gap-2 text-sm text-muted-foreground"
            >
                <Spinner class="size-6" />
                <span>{{
                    generation.status === 'processing'
                        ? 'Generating…'
                        : (generation.status_detail ?? 'Waiting to start…')
                }}</span>
            </div>
            <div
                v-else-if="generation.image_expired"
                class="flex flex-col items-center gap-2 px-6 text-center text-sm text-muted-foreground"
            >
                <ImageOff class="size-6" />
                <span
                    >Image link expired (Pixelforge keeps images for 24 h)</span
                >
            </div>
            <div
                v-else-if="generation.status === 'failed'"
                class="flex flex-col items-center gap-2 px-6 text-center text-sm text-red-700 dark:text-red-300"
            >
                <ImageOff class="size-6" />
                <span>{{
                    generation.error_message ?? 'Generation failed.'
                }}</span>
            </div>
        </div>

        <div class="flex flex-1 flex-col gap-3 p-4">
            <div class="flex items-start justify-between gap-3">
                <p class="line-clamp-2 text-sm" :title="generation.prompt">
                    {{ generation.prompt }}
                </p>
                <StatusBadge :generation="generation" class="shrink-0" />
            </div>

            <div
                class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground"
            >
                <span>{{ generation.size }}</span>
                <span class="capitalize">{{ generation.quality }} quality</span>
                <span v-if="generation.reference_images.length">
                    {{ generation.reference_images.length }} reference image{{
                        generation.reference_images.length > 1 ? 's' : ''
                    }}
                </span>
                <span>{{ created }}</span>
            </div>

            <dl
                class="grid grid-cols-2 gap-2 rounded-lg bg-muted/50 p-3 text-xs"
            >
                <div>
                    <dt class="text-muted-foreground">Estimated</dt>
                    <dd
                        class="font-medium tabular-nums"
                        :title="`${generation.estimated_min.usd} – ${generation.estimated_max.usd} USD`"
                    >
                        {{ generation.estimated_min.formatted }} –
                        {{ generation.estimated_max.formatted }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Actual cost</dt>
                    <dd class="font-medium tabular-nums">
                        <span
                            v-if="generation.charge"
                            :title="`${generation.charge.usd} USD`"
                            >{{ generation.charge.formatted }}</span
                        >
                        <span
                            v-else-if="generation.status === 'failed'"
                            class="text-emerald-700 dark:text-emerald-400"
                            >{{
                                generation.error_code ===
                                'submission_unconfirmed'
                                    ? 'Not charged so far'
                                    : 'Not charged'
                            }}</span
                        >
                        <span v-else class="text-muted-foreground"
                            >Known when it finishes</span
                        >
                    </dd>
                </div>
            </dl>

            <div class="mt-auto flex items-center justify-between gap-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                    @click="showDetails = !showDetails"
                >
                    Details
                    <ChevronDown
                        class="size-3 transition-transform"
                        :class="{ 'rotate-180': showDetails }"
                    />
                </button>
                <Button
                    v-if="generation.status === 'failed'"
                    size="sm"
                    variant="outline"
                    :disabled="retrying"
                    @click="retryGeneration"
                >
                    <RotateCcw /> Try again
                </Button>
            </div>

            <div v-if="showDetails" class="space-y-2 text-xs">
                <table v-if="generation.usage" class="w-full tabular-nums">
                    <tbody>
                        <tr
                            v-for="(label, type) in tokenLabels"
                            :key="type"
                            class="border-b border-border/50 last:border-0"
                        >
                            <td class="py-1 text-muted-foreground">
                                {{ label }} tokens
                            </td>
                            <td class="py-1 text-right">
                                {{ generation.usage[type].toLocaleString() }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="generation.error_code" class="text-muted-foreground">
                    Error code: <code>{{ generation.error_code }}</code>
                </p>
                <p
                    v-if="generation.pixelforge_id"
                    class="text-muted-foreground"
                >
                    Pixelforge id: <code>{{ generation.pixelforge_id }}</code>
                </p>
                <ul
                    v-if="generation.reference_images.length"
                    class="space-y-1 text-muted-foreground"
                >
                    <li
                        v-for="url in generation.reference_images"
                        :key="url"
                        class="truncate"
                    >
                        Ref: {{ url }}
                    </li>
                </ul>
            </div>
        </div>
    </article>
</template>
