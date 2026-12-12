<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';
import { home } from '@/routes';

const props = defineProps<{
    status: 403 | 404 | 500 | 503;
}>();

const messages = {
    403: {
        title: 'Not allowed',
        description: 'You do not have access to this page.',
    },
    404: {
        title: 'Page not found',
        description: 'This page does not exist.',
    },
    500: {
        title: 'Something went wrong',
        description: 'We could not load this page. Please try again.',
    },
    503: {
        title: 'Down for maintenance',
        description: 'We will be back in a few minutes.',
    },
};

const message = computed(() => messages[props.status]);
</script>

<template>
    <Head :title="message.title" />

    <AuthLayout :title="message.title" :description="message.description">
        <Button as-child class="w-full">
            <Link :href="home()">Go to Hazforge Studio</Link>
        </Button>
    </AuthLayout>
</template>
