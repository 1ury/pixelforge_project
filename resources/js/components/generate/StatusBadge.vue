<script setup lang="ts">
import { CheckCircle2, CircleAlert, Clock, Loader2 } from '@lucide/vue';
import { computed } from 'vue';
import type { Generation } from '@/types';

const props = defineProps<{ generation: Generation }>();

const presentation = computed(() => {
    switch (props.generation.status) {
        case 'submitting':
            return {
                label: props.generation.status_detail ?? 'Sending',
                icon: Clock,
                spin: false,
                classes:
                    'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300',
            };
        case 'queued':
            return {
                label: 'Queued',
                icon: Clock,
                spin: false,
                classes:
                    'bg-sky-100 text-sky-800 dark:bg-sky-500/15 dark:text-sky-300',
            };
        case 'processing':
            return {
                label: 'Processing',
                icon: Loader2,
                spin: true,
                classes:
                    'bg-violet-100 text-violet-800 dark:bg-violet-500/15 dark:text-violet-300',
            };
        case 'succeeded':
            return {
                label: 'Succeeded',
                icon: CheckCircle2,
                spin: false,
                classes:
                    'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
            };
        default:
            return {
                label: 'Failed',
                icon: CircleAlert,
                spin: false,
                classes:
                    'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300',
            };
    }
});
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
        :class="presentation.classes"
    >
        <component
            :is="presentation.icon"
            class="size-3"
            :class="{ 'animate-spin': presentation.spin }"
        />
        {{ presentation.label }}
    </span>
</template>
