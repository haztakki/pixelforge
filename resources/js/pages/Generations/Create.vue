<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { computed, onMounted, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import ReferenceImagesInput from '@/components/ReferenceImagesInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { index as creditsIndex } from '@/routes/credits';
import { create, estimate as estimateRoute, store } from '@/routes/generations';
import type { Estimate, GenerationDraft, Option } from '@/types/generation';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: create() }],
    },
});

const props = defineProps<{
    sizes: Option[];
    qualities: Option[];
    markupInPercent: number;
    draft: GenerationDraft | null;
}>();

const MAX_PROMPT = 4000;
const MAX_REFERENCES = 4;

const page = usePage();

const form = useForm({
    prompt: props.draft?.prompt ?? '',
    size: props.draft?.size ?? props.sizes[0].value,
    quality: props.draft?.quality ?? 'medium',
    reference_images: props.draft?.reference_images ?? ([] as string[]),
});

const promptLength = computed(() => [...form.prompt.trim()].length); // Unicode code points, like the server
const referenceCount = computed(
    () => form.reference_images.filter((url) => url.trim() !== '').length,
);

const estimate = ref<Estimate | null>(null);
const estimateError = ref(false);

let pendingEstimate: AbortController | undefined;

const estimateUrl = () =>
    estimateRoute.url({
        query: {
            prompt_length: promptLength.value,
            size: form.size,
            quality: form.quality,
            reference_image_count: Math.min(
                referenceCount.value,
                MAX_REFERENCES,
            ),
        },
    });

const fetchEstimate = async () => {
    pendingEstimate?.abort();
    pendingEstimate = new AbortController();

    try {
        const response = await fetch(estimateUrl(), {
            headers: { Accept: 'application/json' },
            signal: pendingEstimate.signal,
        });

        if (!response.ok) throw new Error(String(response.status));

        estimate.value = await response.json();
        estimateError.value = false;
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError')
            return;

        estimateError.value = true;
    }
};

const refreshEstimate = useDebounceFn(fetchEstimate, 250);

watch(
    [promptLength, () => form.size, () => form.quality, referenceCount],
    refreshEstimate,
);
onMounted(fetchEstimate);

const canSubmit = computed(
    () =>
        form.prompt.trim() !== '' &&
        promptLength.value <= MAX_PROMPT &&
        (estimate.value?.affordable ?? true) &&
        !form.processing,
);

const submit = () => {
    form.post(store.url(), {
        onSuccess: () => form.reset('prompt', 'reference_images'),
    });
};

const creditsError = computed(
    () => (form.errors as Record<string, string>).credits,
);
const limitError = computed(
    () => (form.errors as Record<string, string>).limit,
);
</script>

<template>
    <Head title="Generate" />

    <div
        class="mx-auto grid w-full max-w-6xl gap-6 p-4 lg:grid-cols-[1fr_320px]"
    >
        <form class="space-y-6" @submit.prevent="submit">
            <div>
                <h1 class="text-xl font-semibold">Generate an image</h1>
                <p class="text-sm text-muted-foreground">
                    Describe what you want. You're only charged if the image is
                    generated.
                </p>
            </div>

            <div class="grid gap-2">
                <div class="flex items-baseline justify-between">
                    <Label for="prompt">Prompt</Label>
                    <span
                        class="text-xs tabular-nums"
                        :class="
                            promptLength > MAX_PROMPT
                                ? 'text-destructive'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ promptLength.toLocaleString() }} /
                        {{ MAX_PROMPT.toLocaleString() }}
                    </span>
                </div>
                <textarea
                    id="prompt"
                    v-model="form.prompt"
                    rows="5"
                    required
                    placeholder="A dog coding on a laptop"
                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    data-test="prompt"
                ></textarea>
                <InputError :message="form.errors.prompt" />
            </div>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">Size</legend>
                <div class="grid grid-cols-3 gap-2">
                    <label
                        v-for="size in sizes"
                        :key="size.value"
                        class="flex cursor-pointer flex-col items-center gap-1 rounded-lg border p-3 text-sm transition has-[:checked]:border-primary has-[:checked]:bg-primary/5"
                    >
                        <input
                            v-model="form.size"
                            type="radio"
                            name="size"
                            :value="size.value"
                            class="sr-only"
                        />
                        <span class="font-medium">{{ size.label }}</span>
                        <span class="text-xs text-muted-foreground">{{
                            size.value
                        }}</span>
                    </label>
                </div>
                <InputError :message="form.errors.size" />
            </fieldset>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">Quality</legend>
                <div class="grid grid-cols-3 gap-2">
                    <label
                        v-for="quality in qualities"
                        :key="quality.value"
                        class="cursor-pointer rounded-lg border p-3 text-center text-sm font-medium capitalize transition has-[:checked]:border-primary has-[:checked]:bg-primary/5"
                    >
                        <input
                            v-model="form.quality"
                            type="radio"
                            name="quality"
                            :value="quality.value"
                            class="sr-only"
                        />
                        {{ quality.label }}
                    </label>
                </div>
                <InputError :message="form.errors.quality" />
            </fieldset>

            <ReferenceImagesInput
                v-model="form.reference_images"
                :max="MAX_REFERENCES"
                :errors="form.errors as Record<string, string>"
            />

            <div
                v-if="creditsError"
                class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                role="alert"
            >
                {{ creditsError }}
                <Link :href="creditsIndex()" class="font-medium underline"
                    >Buy credits</Link
                >
            </div>

            <div
                v-if="limitError"
                class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                role="alert"
            >
                {{ limitError }}
            </div>

            <Button
                type="submit"
                size="lg"
                class="w-full sm:w-auto"
                :disabled="!canSubmit"
                data-test="submit"
            >
                {{ form.processing ? 'Submitting…' : 'Generate' }}
            </Button>
        </form>

        <aside class="lg:sticky lg:top-4 lg:self-start">
            <div class="space-y-4 rounded-xl border p-5" data-test="estimate">
                <div>
                    <p class="text-sm text-muted-foreground">Estimated cost</p>
                    <p
                        v-if="estimate"
                        class="text-2xl font-semibold tabular-nums"
                    >
                        {{ estimate.charge_min }} –
                        {{ estimate.charge_max }}
                    </p>
                    <p
                        v-else-if="estimateError"
                        class="text-sm text-destructive"
                    >
                        Couldn't load the estimate.
                    </p>
                    <p v-else class="h-8 w-40 animate-pulse rounded bg-muted" />
                </div>

                <p class="text-xs leading-relaxed text-muted-foreground">
                    The final price depends on the exact text tokens and how
                    much the model reasons, which Pixelforge only reports once
                    the image is done. You'll be charged the exact cost
                    <span class="whitespace-nowrap"
                        >(+{{ markupInPercent }}% fee)</span
                    >, never more than
                    <strong class="text-foreground">{{
                        estimate?.charge_max ?? '…'
                    }}</strong
                    >. Failed generations are free.
                </p>

                <dl class="space-y-1 border-t pt-4 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">Available credit</dt>
                        <dd class="font-medium tabular-nums">
                            {{
                                estimate?.available_credit ??
                                page.props.availableCredit
                            }}
                        </dd>
                    </div>
                </dl>

                <p
                    v-if="estimate && !estimate.affordable"
                    class="text-sm text-destructive"
                >
                    Not enough credit for this generation.
                    <Link :href="creditsIndex()" class="font-medium underline"
                        >Buy credits</Link
                    >
                </p>
            </div>
        </aside>
    </div>
</template>
