<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import EmptyState from '@/Components/EmptyState.vue';
import NightManager from '@/Components/NightManager.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';

// Ringkasan sementara; kartu angka dan grafik dibuat di T-42.
defineProps({
    // Malam ronda: sesi pengganti dan catatan "tidak ada ronda" (F-03, F-04).
    nights: {
        type: Object,
        required: true,
    },
});

const tenant = computed(() => usePage().props.tenant);
</script>

<template>
    <AdminLayout title="Ringkasan" :subtitle="`Perumahan ${tenant.name}`">
        <div class="w-full max-w-[480px]">
            <NightManager :nights="nights" />
        </div>

        <EmptyState message="Ringkasan belum tersedia" description="Saldo kas, pemasukan, dan tunggakan warga akan tampil di sini." />
    </AdminLayout>
</template>
