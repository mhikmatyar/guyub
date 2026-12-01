<script setup>
import { Head } from '@inertiajs/vue3';
import BrandHeader from '@/Components/BrandHeader.vue';

defineProps({
    title: {
        type: String,
        default: null,
    },
    // Tampilkan header merek (logo G + Guyub) di atas halaman.
    brand: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <Head :title="title" />

    <div class="min-h-screen">
        <BrandHeader v-if="brand" />
        <main class="mx-auto w-full max-w-[480px] px-4 py-6">
            <slot />
        </main>
    </div>
</template>
