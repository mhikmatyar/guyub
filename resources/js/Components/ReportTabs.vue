<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { tenantUrl } from '@/lib/tenant';

// Pindah antar jenis laporan untuk bulan yang sama (kas · penghuni · harian · penggunaan dana · tahunan · kelompok).
const props = defineProps({
    // 'kas' | 'penghuni' | 'harian' | 'dana' | 'tahunan' | 'kelompok'
    current: {
        type: String,
        required: true,
    },
    // "YYYY-MM"
    month: {
        type: String,
        required: true,
    },
});

const tabs = computed(() => [
    { key: 'kas', label: 'Kas bulanan', href: tenantUrl(`laporan/kas/${props.month}`) },
    { key: 'penghuni', label: 'Rekap penghuni', href: tenantUrl(`laporan/penghuni/${props.month}`) },
    { key: 'harian', label: 'Rekap harian', href: tenantUrl(`laporan/harian/${props.month}`) },
    { key: 'dana', label: 'Penggunaan dana', href: tenantUrl(`laporan/penggunaan-dana?dari=${props.month}&sampai=${props.month}`) },
    { key: 'tahunan', label: 'Tahunan', href: tenantUrl(`laporan/tahunan/${props.month.slice(0, 4)}`) },
    { key: 'kelompok', label: 'Kelompok ronda', href: tenantUrl('laporan/kelompok') },
]);
</script>

<template>
    <Link
        v-for="tab in tabs"
        :key="tab.key"
        :href="tab.href"
        :aria-current="tab.key === current ? 'page' : undefined"
        :class="[
            'inline-flex h-11 shrink-0 items-center rounded-full px-3.5 text-sm font-bold whitespace-nowrap',
            tab.key === current ? 'bg-ink text-bg' : 'border border-line-strong bg-surface',
        ]"
        :data-testid="`report-tab-${tab.key}`"
    >
        {{ tab.label }}
    </Link>
</template>
