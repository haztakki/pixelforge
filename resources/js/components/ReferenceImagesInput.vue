<script setup lang="ts">
import { Plus, X } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = withDefaults(
    defineProps<{ max?: number; errors?: Record<string, string> }>(),
    {
        max: 4,
        errors: () => ({}),
    },
);

const urls = defineModel<string[]>({ required: true });

// vue-tsc 3.3 fails on a literal "https://" attribute inside v-for.
const PLACEHOLDER = 'https://example.com/reference.png';

const add = () => {
    if (urls.value.length < props.max) urls.value = [...urls.value, ''];
};

const remove = (index: number) => {
    urls.value = urls.value.filter((_, i) => i !== index);
};

const update = (index: number, value: string | number) => {
    urls.value = urls.value.map((url, i) =>
        i === index ? String(value) : url,
    );
};
</script>

<template>
    <div class="grid gap-2">
        <div class="flex items-center justify-between">
            <Label>
                Reference images
                <span class="font-normal text-muted-foreground"
                    >(optional, up to {{ max }})</span
                >
            </Label>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                :disabled="urls.length >= max"
                @click="add"
            >
                <Plus class="size-4" /> Add URL
            </Button>
        </div>

        <div v-for="(url, index) in urls" :key="index" class="grid gap-1">
            <div class="flex gap-2">
                <Input
                    :model-value="url"
                    type="url"
                    :placeholder="PLACEHOLDER"
                    @update:model-value="update(index, $event)"
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label="Remove reference"
                    @click="remove(index)"
                >
                    <X class="size-4" />
                </Button>
            </div>
            <InputError :message="errors[`reference_images.${index}`]" />
        </div>

        <p v-if="urls.length" class="text-xs text-muted-foreground">
            Each reference image adds a fixed amount to the price.
        </p>
        <InputError :message="errors.reference_images" />
    </div>
</template>
