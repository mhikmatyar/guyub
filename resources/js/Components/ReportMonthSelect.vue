<script setup>
import { router } from '@inertiajs/vue3';
import { ChevronDown } from 'lucide-vue-next';
import { formatMonthLong } from '@/lib/format';

// Pilihan bulan di bilah alat laporan. `urlFor(bulan)` mengembalikan alamat laporan untuk bulan itu.
const props = defineProps({
    month: {
        type: String,
        required: true,
    },
    months: {
        type: Array,
        required: true,
    },
    urlFor: {
        type: Function,
        required: true,
    },
});

function change(event) {
    router.get(props.urlFor(event.target.value));
}
</script>

<template>
    <label class="relative flex h-11 items-center gap-1 rounded-xl border border-line-strong bg-surface px-3 text-sm font-bold">
        {{ formatMonthLong(month) }}
        <ChevronDown :size="14" :stroke-width="2.4" aria-hidden="true" />
        <select :value="month" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Pilih bulan" data-testid="report-month" @change="change">
            <option v-for="option in months" :key="option" :value="option">{{ formatMonthLong(option) }}</option>
        </select>
    </label>
</template>
