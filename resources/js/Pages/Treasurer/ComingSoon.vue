<script setup>
import Eyebrow from '@/Components/Eyebrow.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';

// Tab bendahara yang halamannya belum dibuat (Kas: T-36, Warga: T-38).
const props = defineProps({
    tab: {
        type: String,
        required: true,
        validator: (value) => ['kas', 'warga'].includes(value),
    },
});

const pages = {
    kas: { title: 'Kas', text: 'Daftar transaksi kas dan pencatatan pengeluaran akan tampil di sini.' },
    warga: { title: 'Warga', text: 'Saldo dan status iuran tiap rumah akan tampil di sini.' },
};

const current = pages[props.tab];
</script>

<template>
    <TreasurerLayout :title="current.title">
        <div class="px-1">
            <Eyebrow>Bendahara</Eyebrow>
            <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]">{{ current.title }}</h1>
        </div>

        <div class="rounded-card border border-dashed border-line-strong px-4 py-8 text-center">
            <p class="text-base font-bold">Halaman ini belum tersedia</p>
            <p class="mt-1 text-[15px] leading-normal text-muted">{{ current.text }}</p>
        </div>
    </TreasurerLayout>
</template>
