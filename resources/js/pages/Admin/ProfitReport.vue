<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CircleCheck, CircleX } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { profitReport } from '@/routes/admin';
import type { ProfitReport } from '@/types/admin';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Admin report', href: profitReport() }],
    },
});

const props = defineProps<{
    start: string;
    end: string;
    report: ProfitReport;
}>();

const range = ref({ start: props.start, end: props.end });
const today = new Date().toISOString().slice(0, 10);
const expanded = ref<string[]>([]);

const apply = () =>
    router.get(profitReport.url(), range.value, { preserveState: true });

const toggle = (date: string) => {
    expanded.value = expanded.value.includes(date)
        ? expanded.value.filter((expandedDate) => expandedDate !== date)
        : [...expanded.value, date];
};
</script>

<template>
    <Head title="Admin report" />

    <div class="mx-auto w-full max-w-6xl space-y-6 p-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold">Spend, cost, and profit</h1>
                <p class="text-sm text-muted-foreground">
                    Grouped by the UTC day each generation finished, the same
                    days as Pixelforge's usage figures. Exact amounts.
                </p>
            </div>
            <form class="flex items-end gap-2" @submit.prevent="apply">
                <div class="grid gap-1">
                    <Label for="start" class="text-xs">From</Label>
                    <Input
                        id="start"
                        v-model="range.start"
                        type="date"
                        :max="today"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="end" class="text-xs">To</Label>
                    <Input
                        id="end"
                        v-model="range.end"
                        type="date"
                        :max="today"
                    />
                </div>
                <Button type="submit" variant="outline">Apply</Button>
            </form>
        </div>

        <p
            v-if="report.usage_error"
            class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200"
        >
            {{ report.usage_error }}
        </p>

        <div class="grid gap-4 sm:grid-cols-4">
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Generations</p>
                <p class="text-xl font-semibold tabular-nums">
                    {{ report.totals.generation_count }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Credit spend</p>
                <p class="font-mono text-lg font-semibold">
                    {{ report.totals.spend }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Pixelforge cost</p>
                <p class="font-mono text-lg font-semibold">
                    {{ report.totals.provider_cost }}
                </p>
                <p
                    v-if="report.pixelforge"
                    class="mt-1 flex items-center gap-1 text-xs"
                    :class="
                        report.pixelforge.matches
                            ? 'text-emerald-600'
                            : 'text-destructive'
                    "
                >
                    <component
                        :is="report.pixelforge.matches ? CircleCheck : CircleX"
                        class="size-3.5"
                    />
                    Pixelforge: {{ report.pixelforge.cost }}
                </p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-xs text-muted-foreground">Profit</p>
                <p class="font-mono text-lg font-semibold">
                    {{ report.totals.profit }}
                </p>
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2 font-medium">Day / user</th>
                        <th class="px-4 py-2 text-right font-medium">Gens</th>
                        <th class="px-4 py-2 text-right font-medium">
                            Credit spend
                        </th>
                        <th class="px-4 py-2 text-right font-medium">
                            Pixelforge cost
                        </th>
                        <th class="px-4 py-2 text-right font-medium">Profit</th>
                        <th class="px-4 py-2 text-right font-medium">
                            Pixelforge
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="day in report.days" :key="day.date">
                        <tr
                            class="border-t"
                            :class="
                                day.users.length
                                    ? 'cursor-pointer hover:bg-muted/30'
                                    : 'text-muted-foreground'
                            "
                            @click="day.users.length && toggle(day.date)"
                        >
                            <td class="px-4 py-2 font-medium">
                                <span class="mr-1 inline-block w-3">{{
                                    day.users.length
                                        ? expanded.includes(day.date)
                                            ? '▾'
                                            : '▸'
                                        : ''
                                }}</span>
                                {{ day.date }}
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ day.totals.generation_count }}
                            </td>
                            <td class="px-4 py-2 text-right font-mono">
                                {{ day.totals.spend }}
                            </td>
                            <td class="px-4 py-2 text-right font-mono">
                                {{ day.totals.provider_cost }}
                            </td>
                            <td class="px-4 py-2 text-right font-mono">
                                {{ day.totals.profit }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                <span
                                    v-if="day.pixelforge"
                                    class="inline-flex items-center gap-1 text-xs"
                                    :class="
                                        day.pixelforge.matches
                                            ? 'text-emerald-600'
                                            : 'text-destructive'
                                    "
                                    :title="`Pixelforge: ${day.pixelforge.generation_count} generations, ${day.pixelforge.cost}`"
                                >
                                    <component
                                        :is="
                                            day.pixelforge.matches
                                                ? CircleCheck
                                                : CircleX
                                        "
                                        class="size-3.5"
                                    />
                                    {{
                                        day.pixelforge.matches
                                            ? 'Match'
                                            : day.pixelforge.cost
                                    }}
                                </span>
                                <span
                                    v-else
                                    class="text-xs text-muted-foreground"
                                    >n/a</span
                                >
                            </td>
                        </tr>
                        <template v-if="expanded.includes(day.date)">
                            <tr
                                v-for="row in day.users"
                                :key="`${day.date}-${row.user?.id ?? 'deleted'}`"
                                class="border-t bg-muted/20 text-xs"
                            >
                                <td v-if="row.user" class="py-2 pr-4 pl-11">
                                    {{ row.user.name }}
                                    <span class="text-muted-foreground">{{
                                        row.user.email
                                    }}</span>
                                </td>
                                <td
                                    v-else
                                    class="py-2 pr-4 pl-11 text-muted-foreground"
                                >
                                    Deleted account
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    {{ row.totals.generation_count }}
                                </td>
                                <td class="px-4 py-2 text-right font-mono">
                                    {{ row.totals.spend }}
                                </td>
                                <td class="px-4 py-2 text-right font-mono">
                                    {{ row.totals.provider_cost }}
                                </td>
                                <td class="px-4 py-2 text-right font-mono">
                                    {{ row.totals.profit }}
                                </td>
                                <td />
                            </tr>
                        </template>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</template>
