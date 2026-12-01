<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppPagination from '@/Components/AppPagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatDateLong, formatEyebrowDate, formatRupiah } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Riwayat ronda kelompok: hanya sesi milik kelompok yang sedang masuk.
defineProps({
    // Paginator: data = [{ id, date, status, total, houses_paid, houses_empty, attendees }]
    sessions: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const homeUrl = tenantUrl('ronda');
const historyUrl = tenantUrl('ronda/riwayat');

const statusBadges = {
    open: { label: 'Belum diserahkan', tone: 'warning' },
    submitted: { label: 'Sudah diserahkan', tone: 'success' },
    confirmed: { label: 'Dikonfirmasi bendahara', tone: 'success' },
};
</script>

<template>
    <AppLayout title="Riwayat Ronda" brand>
        <div class="flex flex-col gap-3">
            <Link :href="homeUrl" class="flex min-h-11 items-center self-start text-[15px] font-bold text-primary-text underline">‹ Beranda</Link>

            <div class="flex flex-col gap-0.5">
                <h1 class="text-[26px] leading-tight font-extrabold">Riwayat Ronda</h1>
                <p class="text-[15px] text-muted">{{ group.name }} · {{ sessions.total }} malam tercatat</p>
            </div>

            <EmptyState v-if="sessions.data.length === 0" message="Belum ada riwayat ronda" description="Malam ronda kelompok ini akan muncul di sini setelah dimulai." />

            <ul v-else class="flex flex-col gap-2">
                <li v-for="session in sessions.data" :key="session.id">
                    <Link
                        :href="`${historyUrl}/${session.id}`"
                        class="flex flex-col gap-1.5 rounded-card border border-line bg-surface px-4 py-3"
                        :aria-label="`Rincian ronda ${formatDateLong(session.date)}`"
                        data-testid="history-row"
                    >
                        <span class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-mono text-[15px] font-semibold tracking-[0.12em] text-muted">{{ formatEyebrowDate(session.date) }}</span>
                            <AppBadge :tone="statusBadges[session.status]?.tone">{{ statusBadges[session.status]?.label }}</AppBadge>
                        </span>
                        <span class="flex items-baseline justify-between gap-2">
                            <span class="rounded-[10px] bg-primary-soft px-2.5 py-1 font-mono text-[18px] font-bold text-primary-text">{{ formatRupiah(session.total) }}</span>
                            <span class="text-sm text-muted">{{ session.houses_paid }} setor · {{ session.houses_empty }} kosong</span>
                        </span>
                        <span class="text-sm text-muted">Petugas: {{ session.attendees.join(', ') || '-' }}</span>
                    </Link>
                </li>
            </ul>

            <AppPagination v-if="sessions.last_page > 1" :paginator="sessions" noun="malam" />
        </div>
    </AppLayout>
</template>
