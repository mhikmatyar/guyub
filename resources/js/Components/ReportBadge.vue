<script setup>
import { computed } from 'vue';
import { formatDateLong } from '@/lib/format';

// Label status tutup buku di kop laporan: belum tutup buku / tutup buku · tanggal / … · direvisi.
const props = defineProps({
    // { closed, closed_at, revised, revised_at, from_snapshot }
    closing: {
        type: Object,
        required: true,
    },
});

const badge = computed(() => {
    if (!props.closing.closed) {
        return { text: 'Belum tutup buku', tone: 'bg-[#F0F2EE] text-[#5F6A62]' };
    }

    const closedOn = formatDateLong(props.closing.closed_at).split(', ')[1];

    return props.closing.revised
        ? { text: `Tutup buku · ${closedOn} · direvisi`, tone: 'bg-[#FDF3E1] text-[#9A5B00]' }
        : { text: `Tutup buku · ${closedOn}`, tone: 'bg-[#E6F2EB] text-[#17603D]' };
});
</script>

<template>
    <span :class="['rounded-full px-3 py-[5px] text-xs font-bold', badge.tone]" data-testid="report-badge">{{ badge.text }}</span>
</template>
