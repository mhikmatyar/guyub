<script setup>
// Kartu angka dashboard admin (mockup v2 A1): chip ikon berwarna lembut + label + pil kecil,
// angka besar, garis putus-putus, lalu catatan kaki.
defineProps({
    label: {
        type: String,
        required: true,
    },
    // primary | blue | warn | danger | violet | teal
    tone: {
        type: String,
        default: 'primary',
    },
    pill: {
        type: String,
        default: null,
    },
});

const tones = {
    primary: 'bg-primary-soft text-primary-text',
    blue: 'bg-blue-soft text-blue',
    warn: 'bg-warn-soft text-warn',
    danger: 'bg-danger-soft text-danger',
    violet: 'bg-violet-soft text-violet',
    teal: 'bg-teal-soft text-teal',
};
</script>

<template>
    <div class="rounded-card border border-line bg-surface px-[22px] py-5" data-testid="kpi-card">
        <div class="flex items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-3">
                <span :class="['grid size-[38px] shrink-0 place-items-center rounded-[11px]', tones[tone]]"><slot name="icon" /></span>
                <span class="truncate text-[15px] font-semibold text-muted">{{ label }}</span>
            </div>
            <span v-if="pill" :class="['shrink-0 rounded-full px-2 py-[3px] font-mono text-xs font-semibold', tones[tone]]">{{ pill }}</span>
        </div>
        <p class="mt-3.5 text-[38px] leading-[1.1] font-extrabold tracking-[-0.035em]"><slot /></p>
        <p class="mt-3.5 border-t border-dashed border-line-strong pt-3 text-sm text-muted"><slot name="note" /></p>
    </div>
</template>
