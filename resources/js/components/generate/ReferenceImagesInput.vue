<script setup lang="ts">
import { Plus, X as RemoveIcon } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const urls = defineModel<string[]>({ required: true });
const props = defineProps<{ max: number }>();

// Kept out of the template: vue-tsc misparses '//' inside attribute values.
const PLACEHOLDER = 'https://example.com/reference.png';

const canAdd = computed(() => urls.value.length < props.max);
const rows = computed(() =>
    urls.value.map((url, position) => ({ url, position })),
);

function add() {
    if (canAdd.value) {
        urls.value = [...urls.value, ''];
    }
}

function update(position: number, value: string | number) {
    urls.value = urls.value.map((url, i) =>
        i === position ? String(value) : url,
    );
}

function remove(position: number) {
    urls.value = urls.value.filter((_, i) => i !== position);
}
</script>

<template>
    <div class="grid gap-2">
        <div v-for="row in rows" :key="row.position" class="flex gap-2">
            <Input
                :model-value="row.url"
                type="url"
                :placeholder="PLACEHOLDER"
                :aria-label="`Reference image URL ${row.position + 1}`"
                @update:model-value="
                    (value: string | number) => update(row.position, value)
                "
            />
            <Button
                type="button"
                size="icon"
                variant="ghost"
                aria-label="Remove reference image"
                @click="remove(row.position)"
            >
                <RemoveIcon />
            </Button>
        </div>
        <Button
            v-if="canAdd"
            type="button"
            variant="outline"
            size="sm"
            class="w-fit"
            @click="add"
        >
            <Plus /> Add image URL
        </Button>
    </div>
</template>
