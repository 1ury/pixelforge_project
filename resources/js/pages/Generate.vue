<script setup lang="ts">
import { Head, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { ImagePlus, Info, Sparkles } from '@lucide/vue';
import { computed, watch } from 'vue';
import { store } from '@/actions/App/Http/Controllers/GenerationController';
import CreditsPanel from '@/components/generate/CreditsPanel.vue';
import GenerationCard from '@/components/generate/GenerationCard.vue';
import ReferenceImagesInput from '@/components/generate/ReferenceImagesInput.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatUsd } from '@/lib/money';
import { characterCount, estimateCharge } from '@/lib/pricing';
import { index as generateIndex } from '@/routes/generations';
import type { Generation, Pricing } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: generateIndex() }],
    },
});

const props = defineProps<{
    pricing: Pricing;
    markupPercent: number;
    sizes: string[];
    qualities: string[];
    generations: Generation[];
}>();

const MAX_PROMPT = 4000;
const MAX_REFERENCES = 4;
const TEST_KEYWORDS = [
    '[fail]',
    '[slow]',
    '[duplicate]',
    '[succeed]',
    '[blocked]',
    '[overloaded]',
];

const page = usePage();

const composer = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [] as string[],
});

const promptLength = computed(() => characterCount(composer.prompt));

const estimate = computed(() =>
    estimateCharge(
        props.pricing,
        props.markupPercent,
        composer.prompt,
        composer.size,
        composer.quality,
        composer.reference_images.filter((url) => url.trim() !== '').length,
    ),
);

const processing = computed(() => composer.processing);
const available = computed(() => page.props.credits?.available.nano ?? 0);
const cannotAfford = computed(() => estimate.value.max > available.value);
const canSubmit = computed(
    () =>
        promptLength.value > 0 &&
        promptLength.value <= MAX_PROMPT &&
        !cannotAfford.value &&
        !composer.processing,
);

const allErrors = computed(() => composer.errors as Record<string, string>);
const creditsError = computed(() => allErrors.value.credits);
const referenceErrors = computed(() =>
    Object.entries(allErrors.value)
        .filter(([key]) => key.startsWith('reference_images'))
        .map(([, message]) => message),
);

function addKeyword(keyword: string) {
    composer.prompt = `${composer.prompt.trim()} ${keyword}`.trim();
}

function submit() {
    composer.submit(store(), {
        preserveScroll: true,
        onSuccess: () => composer.clearErrors(),
    });
}

// Live status: poll only while something is still running.
const hasActive = computed(() =>
    props.generations.some((g) =>
        ['submitting', 'queued', 'processing'].includes(g.status),
    ),
);
const poll = usePoll(
    2000,
    { only: ['generations', 'credits'] },
    { autoStart: false },
);
watch(hasActive, (active) => (active ? poll.start() : poll.stop()), {
    immediate: true,
});
</script>

<template>
    <Head title="Generate" />

    <div class="flex flex-1 flex-col gap-6 p-4 lg:flex-row lg:items-start">
        <!-- Composer -->
        <div
            class="flex w-full flex-col gap-4 lg:sticky lg:top-4 lg:w-[400px] lg:shrink-0"
        >
            <CreditsPanel />

            <form
                class="space-y-5 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
                @submit.prevent="submit"
            >
                <div class="grid gap-2">
                    <div class="flex items-baseline justify-between">
                        <Label for="prompt">Prompt</Label>
                        <span
                            class="text-xs tabular-nums"
                            :class="
                                promptLength > MAX_PROMPT
                                    ? 'text-red-600'
                                    : 'text-muted-foreground'
                            "
                            >{{ promptLength }} / {{ MAX_PROMPT }}</span
                        >
                    </div>
                    <textarea
                        id="prompt"
                        v-model="composer.prompt"
                        rows="5"
                        placeholder="A lighthouse on a cliff at dusk, painted in watercolor"
                        class="w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                        @keydown.meta.enter="canSubmit && submit()"
                        @keydown.ctrl.enter="canSubmit && submit()"
                    ></textarea>
                    <InputError :message="composer.errors.prompt" />
                    <details class="text-xs text-muted-foreground">
                        <summary class="cursor-pointer select-none">
                            Test keywords
                        </summary>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <button
                                v-for="keyword in TEST_KEYWORDS"
                                :key="keyword"
                                type="button"
                                class="rounded border px-1.5 py-0.5 font-mono hover:bg-accent"
                                @click="addKeyword(keyword)"
                            >
                                {{ keyword }}
                            </button>
                        </div>
                    </details>
                </div>

                <div class="grid gap-2">
                    <Label>Size</Label>
                    <div class="grid grid-cols-3 gap-2">
                        <button
                            v-for="size in sizes"
                            :key="size"
                            type="button"
                            class="flex flex-col items-center gap-1.5 rounded-md border px-2 py-2 text-xs transition-colors"
                            :class="
                                composer.size === size
                                    ? 'border-primary bg-primary/5 font-medium'
                                    : 'border-input hover:bg-accent'
                            "
                            :aria-pressed="composer.size === size"
                            @click="composer.size = size"
                        >
                            <span
                                class="block rounded-sm border-2 border-current opacity-60"
                                :class="{
                                    'h-4 w-4': size === '1024x1024',
                                    'h-4 w-6': size === '1536x1024',
                                    'h-6 w-4': size === '1024x1536',
                                }"
                            />
                            {{ size }}
                        </button>
                    </div>
                    <InputError :message="composer.errors.size" />
                </div>

                <div class="grid gap-2">
                    <Label>Quality</Label>
                    <div class="grid grid-cols-3 gap-2">
                        <button
                            v-for="quality in qualities"
                            :key="quality"
                            type="button"
                            class="rounded-md border px-2 py-2 text-xs capitalize transition-colors"
                            :class="
                                composer.quality === quality
                                    ? 'border-primary bg-primary/5 font-medium'
                                    : 'border-input hover:bg-accent'
                            "
                            :aria-pressed="composer.quality === quality"
                            @click="composer.quality = quality"
                        >
                            {{ quality }}
                        </button>
                    </div>
                    <InputError :message="composer.errors.quality" />
                </div>

                <div class="grid gap-2">
                    <div class="flex items-center justify-between">
                        <Label>Reference images</Label>
                        <span class="text-xs text-muted-foreground"
                            >Optional, up to {{ MAX_REFERENCES }}</span
                        >
                    </div>
                    <ReferenceImagesInput
                        v-model="composer.reference_images"
                        :max="MAX_REFERENCES"
                    />
                    <InputError
                        v-for="message in referenceErrors"
                        :key="message"
                        :message="message"
                    />
                </div>

                <!-- Price -->
                <div class="rounded-lg bg-muted/60 p-3 text-sm">
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-muted-foreground"
                            >Estimated cost</span
                        >
                        <span class="font-semibold tabular-nums">
                            {{ formatUsd(estimate.min) }} –
                            {{ formatUsd(estimate.max) }}
                        </span>
                    </div>
                    <p class="mt-2 flex gap-1.5 text-xs text-muted-foreground">
                        <Info class="mt-0.5 size-3.5 shrink-0" />
                        <span>
                            The exact price depends on tokens Pixelforge only
                            reports when the image is done. We reserve
                            {{ formatUsd(estimate.max) }} now and charge the
                            exact amount when it finishes: never more. Failed
                            generations are free.
                        </span>
                    </p>
                </div>

                <InputError :message="creditsError" />
                <p
                    v-if="cannotAfford && !creditsError"
                    class="text-sm text-red-600 dark:text-red-400"
                >
                    You need {{ formatUsd(estimate.max) }} available to start
                    this generation. Buy credits above.
                </p>

                <Button type="submit" class="w-full" :disabled="!canSubmit">
                    <Spinner v-if="processing" />
                    <Sparkles v-else />
                    Generate
                </Button>
            </form>
        </div>

        <!-- History -->
        <section class="min-w-0 flex-1">
            <h2 class="mb-3 text-sm font-medium text-muted-foreground">
                Your generations
            </h2>
            <div
                v-if="generations.length === 0"
                class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed py-20 text-center text-sm text-muted-foreground"
            >
                <ImagePlus class="size-8" />
                <p>Your images will appear here.</p>
            </div>
            <div
                v-else
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 2xl:grid-cols-3"
            >
                <GenerationCard
                    v-for="generation in generations"
                    :key="generation.id"
                    :generation="generation"
                />
            </div>
        </section>
    </div>
</template>
