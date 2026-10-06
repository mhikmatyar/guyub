<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({
    appName: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <AppLayout title="Beranda">
        <div class="rounded-2xl border border-neutral-200 bg-white p-5">
            <h1 class="text-2xl font-extrabold">{{ appName }}</h1>
            <p class="mt-2 text-base text-neutral-600">Aplikasi iuran dan jimpitan perumahan.</p>
        </div>
    </AppLayout>
</template>
