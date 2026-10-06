<script setup>
import { Head } from '@inertiajs/vue3';

defineProps({
    title: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <Head :title="title" />

    <div class="min-h-screen">
        <main class="mx-auto w-full max-w-[480px] px-4 py-6">
            <slot />
        </main>
    </div>
</template>
