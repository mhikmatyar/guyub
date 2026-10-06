<script setup>
import AppCard from '@/Components/AppCard.vue';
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
        <AppCard>
            <h1 class="text-[26px] leading-tight font-extrabold">{{ appName }}</h1>
            <p class="mt-2 text-muted">Aplikasi iuran dan jimpitan perumahan.</p>
        </AppCard>
    </AppLayout>
</template>
