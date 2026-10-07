<script setup>
import AppCard from '@/Components/AppCard.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import { formatDateLong, formatDayMonthShort, formatNumber } from '@/lib/format';

// Riwayat koreksi (PRD F-10): nilai lama → nilai baru, siapa, kapan, dan alasannya. Hanya dibaca.
defineProps({
    // [{ id, action, at, by, old, new, reason }]
    corrections: {
        type: Array,
        required: true,
    },
});

const labels = {
    'contribution.corrected': 'Catatan ronda',
    'direct_deposit.corrected': 'Setoran langsung',
    'expense.corrected': 'Pengeluaran',
    'patrol_session.received_corrected': 'Uang diterima',
};

const oldAmount = (item) => item.old?.amount ?? item.old?.received_amount ?? 0;
const newAmount = (item) => item.new?.amount ?? item.new?.received_amount ?? 0;

function subject(item) {
    const parts = [labels[item.action] ?? 'Koreksi'];

    if (item.old?.house) {
        parts.push(item.old.house);
    }

    if (item.old?.date) {
        parts.push(formatDayMonthShort(item.old.date));
    }

    return parts.join(' · ');
}
</script>

<template>
    <section v-if="corrections.length > 0" class="flex flex-col gap-3" data-testid="correction-history">
        <Eyebrow as="h2" class="px-1">Riwayat koreksi</Eyebrow>

        <AppCard class="!px-[18px] !py-1">
            <ul class="divide-y divide-line">
                <li v-for="item in corrections" :key="item.id" class="flex flex-col gap-0.5 py-3" data-testid="correction-row">
                    <span class="flex items-baseline justify-between gap-3">
                        <span class="text-[15px] font-bold">{{ subject(item) }}</span>
                        <span class="shrink-0 font-mono text-sm font-semibold">{{ formatNumber(oldAmount(item)) }} → {{ formatNumber(newAmount(item)) }}</span>
                    </span>
                    <span class="text-[13px] leading-normal text-muted">{{ item.by ?? 'Sistem' }} · {{ formatDateLong(item.at) }}</span>
                    <span class="text-[13px] leading-normal text-muted italic">"{{ item.reason }}"</span>
                </li>
            </ul>
        </AppCard>
    </section>
</template>
