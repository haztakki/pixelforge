<script setup lang="ts">
import { computed } from 'vue';
import type { Generation } from '@/types/generation';

const props = defineProps<{ generation: Generation }>();

const WAITING: Record<string, string> = {
    concurrency_limit_exceeded: 'Waiting for a free slot',
    rate_limit_exceeded: 'Rate limited, retrying',
    overloaded: 'Pixelforge busy, retrying',
    connection_error: 'Retrying connection',
    server_error: 'Retrying',
};

const display = computed(() => {
    const g = props.generation;

    switch (g.status) {
        case 'pending':
            return {
                label: g.waiting_reason
                    ? (WAITING[g.waiting_reason] ?? 'Retrying')
                    : 'Submitting',
                tone: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
                busy: true,
            };
        case 'queued':
            return {
                label: 'Queued',
                tone: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                busy: true,
            };
        case 'processing':
            return {
                label: 'Processing',
                tone: 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
                busy: true,
            };
        case 'succeeded':
            return {
                label: 'Succeeded',
                tone: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
                busy: false,
            };
        case 'failed':
            return {
                label: 'Failed',
                tone: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
                busy: false,
            };
        case 'rejected':
            return {
                label: 'Not accepted',
                tone: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
                busy: false,
            };
    }

    return { label: g.status, tone: '', busy: false };
});
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium"
        :class="display.tone"
        data-test="generation-status"
    >
        <span v-if="display.busy" class="relative flex size-2">
            <span
                class="absolute inline-flex h-full w-full animate-ping rounded-full bg-current opacity-50"
            />
            <span class="relative inline-flex size-2 rounded-full bg-current" />
        </span>
        {{ display.label }}
    </span>
</template>
