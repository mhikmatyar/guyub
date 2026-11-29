<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppCard from '@/Components/AppCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatEyebrowDate, formatNumber, formatRupiah } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Rincian satu malam ronda kelompok: apa yang dicatat petugas, tanpa saldo atau tunggakan rumah.
defineProps({
    // { id, date, status, total, houses_paid, houses_empty, attendees }
    session: {
        type: Object,
        required: true,
    },
    // Rumah yang dicatat malam itu: [{ block, houses: [{ code, number, amount }] }]
    blocks: {
        type: Array,
        required: true,
    },
});

const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const historyUrl = tenantUrl('ronda/riwayat');
const inputUrl = tenantUrl('ronda/input');

const statusBadges = {
    open: { label: 'Belum diserahkan', tone: 'warning' },
    submitted: { label: 'Sudah diserahkan', tone: 'success' },
    confirmed: { label: 'Dikonfirmasi bendahara', tone: 'success' },
};
</script>

<template>
    <AppLayout title="Rincian Ronda">
        <div class="flex flex-col gap-3">
            <Link :href="historyUrl" class="self-start text-[15px] font-bold text-primary underline">‹ Riwayat ronda</Link>

            <div class="flex flex-col gap-1">
                <p class="font-mono text-[13px] font-semibold tracking-[0.16em] text-muted">{{ group.name }} · {{ formatEyebrowDate(session.date) }}</p>
                <h1 class="text-[26px] leading-tight font-extrabold tracking-[-0.03em]">Rincian ronda</h1>
                <AppBadge :tone="statusBadges[session.status]?.tone" class="self-start">{{ statusBadges[session.status]?.label }}</AppBadge>
            </div>

            <!-- Sesi malam sebelumnya yang belum diserahkan bisa dilanjutkan oleh kelompok ini (T-70). -->
            <Link
                v-if="session.status === 'open'"
                :href="`${inputUrl}?sesi=${session.id}`"
                class="flex min-h-16 items-center justify-center rounded-button bg-primary px-5 text-[18px] font-extrabold text-white"
                data-testid="history-continue"
            >
                Lanjutkan dan serahkan
            </Link>

            <AppCard variant="primary">
                <p class="text-[15px] font-semibold opacity-90">Total tercatat</p>
                <p class="text-[36px] leading-tight font-extrabold" data-testid="history-total">{{ formatRupiah(session.total) }}</p>
                <p class="mt-1 text-[15px] font-semibold opacity-90">{{ session.houses_paid }} rumah setor · {{ session.houses_empty }} wadah kosong</p>
            </AppCard>

            <AppCard>
                <div class="flex flex-col gap-1.5">
                    <span class="text-[15px] font-bold">Petugas hadir ({{ session.attendees.length }})</span>
                    <ul class="flex flex-wrap gap-1.5">
                        <li v-for="name in session.attendees" :key="name"><AppBadge>{{ name }}</AppBadge></li>
                    </ul>
                </div>
            </AppCard>

            <EmptyState v-if="blocks.length === 0" message="Belum ada rumah yang dicatat malam itu" />

            <section v-for="block in blocks" :key="block.block" class="flex flex-col gap-2" :aria-label="`Blok ${block.block}`">
                <h2 class="text-[15px] font-extrabold text-muted">BLOK {{ block.block }}</h2>
                <ul class="grid grid-cols-4 gap-2">
                    <li
                        v-for="house in block.houses"
                        :key="house.code"
                        :class="[
                            'flex h-[60px] flex-col items-center justify-center rounded-tile border-2 leading-tight',
                            house.amount > 0 ? 'border-success-line bg-success-soft text-success' : 'border-line-strong bg-surface text-muted',
                        ]"
                        :aria-label="`Rumah ${house.code}: ${formatRupiah(house.amount)}`"
                        data-testid="history-house"
                    >
                        <span class="text-lg font-extrabold">{{ house.number }}</span>
                        <span class="text-[13px] font-bold">{{ formatNumber(house.amount) }}</span>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
