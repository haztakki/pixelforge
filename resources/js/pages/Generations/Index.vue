<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ImageOff, RotateCcw, Sparkles } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { onBeforeUnmount, ref, watch } from 'vue';
import GenerationStatusBadge from '@/components/GenerationStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/utils';
import { create, index } from '@/routes/generations';
import type { Generation, Paginated } from '@/types/generation';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'History', href: index() }],
    },
});

const props = defineProps<{
    generations: Paginated<Generation>;
    hasInFlight: boolean;
}>();

let timer: ReturnType<typeof setInterval> | undefined;

const stopPolling = () => {
    clearInterval(timer);
    timer = undefined;
};

watch(
    () => props.hasInFlight,
    (inFlight) => {
        if (inFlight && !timer) {
            timer = setInterval(
                () =>
                    router.reload({
                        only: ['generations', 'hasInFlight', 'availableCredit'],
                    }),
                3000,
            );
        } else if (!inFlight) {
            stopPolling();
        }
    },
    { immediate: true },
);

onBeforeUnmount(stopPolling);

// A signed image link can expire while the page is open: reload once for fresh links.
// Images that fail together share that one reload.
const reloadedImages = new Set<string>();
const unavailableImages = ref<string[]>([]);

const reloadImages = useDebounceFn(
    () => router.reload({ only: ['generations'] }),
    500,
);

const handleImageError = (generation: Generation) => {
    if (reloadedImages.has(generation.id)) {
        unavailableImages.value.push(generation.id);

        return;
    }

    reloadedImages.add(generation.id);
    reloadImages();
};

const showsImage = (generation: Generation) =>
    generation.image_url !== null &&
    !generation.image_expired &&
    !unavailableImages.value.includes(generation.id);
</script>

<template>
    <Head title="History" />

    <div class="mx-auto w-full max-w-6xl space-y-6 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-xl font-semibold">Your generations</h1>
                <p class="text-sm text-muted-foreground">
                    Statuses update live while images are being made.
                </p>
            </div>
            <Button as-child>
                <Link :href="create()"
                    ><Sparkles class="size-4" /> New generation</Link
                >
            </Button>
        </div>

        <div
            v-if="generations.data.length === 0"
            class="rounded-xl border border-dashed p-12 text-center"
        >
            <p class="text-muted-foreground">No generations yet.</p>
            <Link
                :href="create()"
                class="mt-2 inline-block text-sm font-medium underline"
                >Generate your first image</Link
            >
        </div>

        <ul v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <li
                v-for="generation in generations.data"
                :key="generation.id"
                class="flex flex-col overflow-hidden rounded-xl border"
                data-test="generation"
            >
                <div
                    class="relative flex aspect-square items-center justify-center bg-muted"
                >
                    <img
                        v-if="showsImage(generation)"
                        :src="generation.image_url!"
                        :alt="generation.prompt"
                        class="h-full w-full object-contain"
                        loading="lazy"
                        @error="handleImageError(generation)"
                    />
                    <div
                        v-else-if="generation.is_succeeded"
                        class="text-center text-sm text-muted-foreground"
                    >
                        <ImageOff class="mx-auto mb-1 size-6" />
                        Image no longer available
                    </div>
                    <div
                        v-else-if="!generation.is_terminal"
                        class="h-full w-full animate-pulse bg-muted-foreground/10"
                    />
                    <div
                        v-else
                        class="px-6 text-center text-sm text-muted-foreground"
                    >
                        No image
                    </div>
                </div>

                <div class="flex flex-1 flex-col gap-3 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <GenerationStatusBadge :generation="generation" />
                        <span class="text-xs text-muted-foreground capitalize">
                            {{ generation.quality }} · {{ generation.size }}
                        </span>
                    </div>

                    <p class="line-clamp-3 text-sm" :title="generation.prompt">
                        {{ generation.prompt }}
                    </p>

                    <p
                        v-if="generation.error_message"
                        class="rounded-md bg-destructive/5 p-2 text-xs text-destructive"
                        role="status"
                    >
                        {{ generation.error_message }}
                    </p>

                    <Button
                        v-if="generation.can_try_again"
                        as-child
                        variant="outline"
                        size="sm"
                        class="self-start"
                    >
                        <Link :href="create({ query: { from: generation.id } })"
                            ><RotateCcw class="size-4" /> Try again</Link
                        >
                    </Button>

                    <dl
                        class="mt-auto grid grid-cols-2 gap-2 border-t pt-3 text-xs"
                    >
                        <div>
                            <dt class="text-muted-foreground">Estimated</dt>
                            <dd class="tabular-nums">
                                {{ generation.estimate_min }} –
                                {{ generation.estimate_max }}
                            </dd>
                        </div>
                        <div class="text-right">
                            <dt class="text-muted-foreground">Charged</dt>
                            <dd class="font-semibold tabular-nums">
                                <template v-if="generation.charge !== null">{{
                                    generation.charge
                                }}</template>
                                <template v-else>Pending</template>
                            </dd>
                        </div>
                    </dl>
                    <p class="text-xs text-muted-foreground">
                        {{ formatDate(generation.created_at) }}
                    </p>
                </div>
            </li>
        </ul>

        <nav
            v-if="generations.meta.last_page > 1"
            class="flex items-center justify-between text-sm"
        >
            <Link
                v-if="generations.links.prev"
                :href="generations.links.prev"
                class="underline"
                preserve-scroll
                >← Newer</Link
            >
            <span v-else />
            <span class="text-muted-foreground"
                >Page {{ generations.meta.current_page }} of
                {{ generations.meta.last_page }}</span
            >
            <Link
                v-if="generations.links.next"
                :href="generations.links.next"
                class="underline"
                preserve-scroll
                >Older →</Link
            >
            <span v-else />
        </nav>
    </div>
</template>
