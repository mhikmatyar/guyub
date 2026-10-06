<script setup>
import { computed } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';

// Badge status saldo penghuni. Status dihitung di server (BalanceService);
// komponen ini hanya memetakan status ke label dan warna.
const props = defineProps({
    status: {
        type: String,
        required: true,
        validator: (value) => ['overpaid', 'settled', 'arrears', 'vacant'].includes(value),
    },
});

const statuses = {
    overpaid: { label: 'Lebih bayar', tone: 'success' },
    settled: { label: 'Lunas', tone: 'neutral' },
    arrears: { label: 'Menunggak', tone: 'danger' },
    vacant: { label: 'Tidak berpenghuni', tone: 'neutral' },
};

const current = computed(() => statuses[props.status]);
</script>

<template>
    <AppBadge :tone="current.tone">{{ current.label }}</AppBadge>
</template>
