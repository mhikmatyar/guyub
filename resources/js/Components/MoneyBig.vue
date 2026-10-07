<script setup>
import { computed } from 'vue';
import { formatNumber } from '@/lib/format';

// Angka uang besar (DESIGN.md §3): "Rp" kecil terangkat seperti superscript, lalu angkanya.
const props = defineProps({
    amount: {
        type: Number,
        required: true,
    },
    // Ukuran angka dalam px sesuai mockup: 36 (progres), 40 (saldo), 44 (ringkasan), 50 (konfirmasi)
    size: {
        type: Number,
        default: 44,
        validator: (value) => [36, 40, 44, 50].includes(value),
    },
    // 'default' = warna teks; 'primary' = hijau (uang masuk / berhasil)
    tone: {
        type: String,
        default: 'default',
        validator: (value) => ['default', 'primary'].includes(value),
    },
});

const sizes = {
    36: { number: 'text-[36px]', prefix: 'text-[14px]' },
    40: { number: 'text-[40px]', prefix: 'text-[15px]' },
    44: { number: 'text-[44px]', prefix: 'text-[16px]' },
    50: { number: 'text-[50px]', prefix: 'text-[18px]' },
};

const current = computed(() => sizes[props.size]);
</script>

<template>
    <span :class="['inline-block leading-[1.1] font-extrabold tracking-[-0.03em]', current.number, tone === 'primary' ? 'text-primary-text' : 'text-ink']">
        <span :class="['mr-1 align-[1.2em] font-semibold tracking-normal', current.prefix, tone === 'primary' ? 'text-primary-text' : 'text-muted']">Rp</span
        >{{ formatNumber(amount) }}
    </span>
</template>
