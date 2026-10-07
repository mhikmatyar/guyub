<script setup>
// Chip status kirim di top bar layar petugas (PRD F-13, mockup P2–P5). Selalu tampil.
//   pending = 0  → "Terkirim ke server"
//   pending > 0  → "Tersimpan di HP, menunggu sinyal"; diketuk = coba kirim sekarang
defineProps({
    pending: {
        type: Number,
        default: 0,
    },
});

defineEmits(['retry']);
</script>

<template>
    <span
        v-if="pending === 0"
        role="status"
        class="flex shrink-0 items-center gap-2 rounded-full bg-primary-soft px-3 py-[7px] text-[13px] leading-tight font-bold text-primary-text"
        data-testid="sync-chip"
        data-state="synced"
    >
        <span class="size-2 shrink-0 rounded-full bg-primary" aria-hidden="true"></span>
        Terkirim ke server
    </span>
    <button
        v-else
        type="button"
        class="flex min-h-11 max-w-[200px] shrink-0 cursor-pointer items-center gap-2 rounded-full border border-warn-line bg-warn-soft px-[11px] py-1.5 text-left text-[13px] leading-[1.2] font-bold text-warn"
        :aria-label="`${pending} catatan tersimpan di HP, menunggu sinyal. Ketuk untuk mencoba mengirim.`"
        data-testid="sync-chip"
        data-state="pending"
        @click="$emit('retry')"
    >
        <span class="size-2 shrink-0 rounded-full bg-accent" aria-hidden="true"></span>
        Tersimpan di HP, menunggu sinyal
    </button>
</template>
