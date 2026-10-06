<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import EmptyState from '@/Components/EmptyState.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';

// Ringkasan sementara; kartu angka dan grafik dibuat di T-42.
const tenant = computed(() => usePage().props.tenant);
</script>

<template>
    <AdminLayout title="Ringkasan" :subtitle="`Perumahan ${tenant.name}`">
        <EmptyState message="Ringkasan belum tersedia" description="Saldo kas, pemasukan, dan tunggakan warga akan tampil di sini." />
    </AdminLayout>
</template>
