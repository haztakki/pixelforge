<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/utils';
import { index, store } from '@/routes/credits';
import type { CreditSummary, LedgerEntry } from '@/types/credits';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Credits', href: index() }],
    },
});

defineProps<{
    credit: CreditSummary;
    creditPacksInDollars: number[];
    entries: LedgerEntry[];
}>();

const buying = ref<number | null>(null);

const buy = (amountInDollars: number) => {
    buying.value = amountInDollars;
    router.post(
        store.url(),
        { amount_in_dollars: amountInDollars },
        {
            preserveScroll: true,
            onError: (errors) => toast.error(Object.values(errors)[0]),
            onFinish: () => (buying.value = null),
        },
    );
};
</script>

<template>
    <Head title="Credits" />

    <div class="mx-auto w-full max-w-4xl space-y-6 p-4">
        <h1 class="text-xl font-semibold">Credits</h1>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl border p-5">
                <p class="text-sm text-muted-foreground">Available</p>
                <p
                    class="text-2xl font-semibold tabular-nums"
                    data-test="available"
                >
                    {{ credit.available_credit }}
                </p>
            </div>
            <div class="rounded-xl border p-5">
                <p class="text-sm text-muted-foreground">Balance</p>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ credit.balance }}
                </p>
            </div>
            <div class="rounded-xl border p-5">
                <p class="text-sm text-muted-foreground">
                    Reserved for running generations
                </p>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ credit.held }}
                </p>
            </div>
        </div>

        <section class="rounded-xl border p-5">
            <h2 class="font-medium">Buy credits</h2>
            <p class="mb-4 text-sm text-muted-foreground">
                Demo checkout: no payment is taken.
            </p>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="pack in creditPacksInDollars"
                    :key="pack"
                    variant="outline"
                    :disabled="buying !== null"
                    @click="buy(pack)"
                >
                    {{ buying === pack ? 'Adding…' : `Buy $${pack}` }}
                </Button>
            </div>
        </section>

        <section>
            <h2 class="mb-2 font-medium">Activity</h2>
            <div class="overflow-hidden rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2 font-medium">Date</th>
                            <th class="px-4 py-2 font-medium">Description</th>
                            <th class="px-4 py-2 text-right font-medium">
                                Amount
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="entry in entries"
                            :key="entry.id"
                            class="border-t"
                        >
                            <td
                                class="px-4 py-2 whitespace-nowrap text-muted-foreground"
                            >
                                {{ formatDate(entry.created_at) }}
                            </td>
                            <td class="px-4 py-2">{{ entry.description }}</td>
                            <td
                                class="px-4 py-2 text-right tabular-nums"
                                :class="{
                                    'text-emerald-600 dark:text-emerald-400':
                                        entry.is_credit,
                                }"
                            >
                                {{ entry.amount }}
                            </td>
                        </tr>
                        <tr v-if="entries.length === 0">
                            <td
                                colspan="3"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                No activity yet.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
