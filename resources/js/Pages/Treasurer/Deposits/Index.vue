<script setup>
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { ChevronRight, Plus } from 'lucide-vue-next';
import AppBadge from '@/Components/AppBadge.vue';
import AppCard from '@/Components/AppCard.vue';
import CorrectionSheet from '@/Components/CorrectionSheet.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import NightManager from '@/Components/NightManager.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';
import { formatDayMonth, formatNumber, formatRupiah, formatSignedRupiah } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Tab Setoran (F-05; FLOWS: /bendahara/setoran): sesi yang menunggu dicocokkan di atas,
// lalu sesi yang masih berjalan dan yang sudah dikunci.
defineProps({
    // Tiap sesi: { id, date, status, group, recorded_total, houses_checked, attendees, received_amount, difference }
    waiting: {
        type: Array,
        required: true,
    },
    open: {
        type: Array,
        required: true,
    },
    confirmed: {
        type: Array,
        required: true,
    },
    // Setoran langsung terakhir: [{ id, date, house, resident, amount, note }]
    direct: {
        type: Array,
        required: true,
    },
    // Malam ini, malam terlewat, dan catatan "tidak ada ronda" (lihat NightManager).
    nights: {
        type: Object,
        required: true,
    },
});

const base = tenantUrl('bendahara/setoran');
const sessionUrl = (session) => `${base}/${session.id}`;
const directUrl = `${base}/langsung`;

/* ---------- Koreksi setoran langsung (F-10) ---------- */

const correctionOpen = ref(false);
const correctionTarget = ref(null);

function correctDirect(deposit) {
    correctionTarget.value = {
        url: tenantUrl(`bendahara/koreksi/setoran/${deposit.id}`),
        title: `Koreksi setoran ${deposit.house}`,
        subtitle: `Setoran langsung ${deposit.house} · ${deposit.resident}, ${formatDayMonth(deposit.date)}.`,
        amount: deposit.amount,
        allowZero: false,
    };
    correctionOpen.value = true;
}
</script>

<template>
    <TreasurerLayout title="Setoran">
        <div class="px-1">
            <Eyebrow>Setoran ronda</Eyebrow>
            <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]">Setoran</h1>
        </div>

        <Link
            :href="directUrl"
            class="flex min-h-14 items-center justify-center gap-2 rounded-button border border-line-strong bg-surface px-5 text-[17px] font-bold"
            data-testid="direct-link"
        >
            <Plus :size="20" :stroke-width="2.4" aria-hidden="true" />
            Setor Langsung
        </Link>

        <NightManager :nights="nights" />

        <section class="flex flex-col gap-3" aria-labelledby="waiting-title">
            <Eyebrow id="waiting-title" as="h2" class="px-1">Menunggu dicocokkan · {{ waiting.length }}</Eyebrow>

            <AppCard v-for="session in waiting" :key="session.id" class="flex flex-col gap-3 !p-[18px]" data-testid="waiting-session">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[15px] font-bold">{{ formatDayMonth(session.date) }}</span>
                    <AppBadge tone="warning">Menunggu serah terima</AppBadge>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <span class="text-base font-bold">
                        {{ session.group }} <span class="font-medium text-muted">· {{ session.houses_checked }} rumah</span>
                    </span>
                    <span class="text-[22px] font-extrabold">{{ formatRupiah(session.recorded_total) }}</span>
                </div>
                <Link
                    :href="sessionUrl(session)"
                    class="grid min-h-[54px] place-items-center rounded-tile bg-accent px-5 text-[17px] font-extrabold text-on-accent"
                    data-testid="reconcile-link"
                >
                    Cocokkan ›
                </Link>
            </AppCard>

            <p
                v-if="waiting.length === 0"
                class="rounded-card border border-dashed border-line-strong px-4 py-6 text-center text-[15px] leading-normal text-muted"
                data-testid="waiting-empty"
            >
                Tidak ada setoran yang menunggu dicocokkan.
            </p>
        </section>

        <section v-if="open.length > 0" class="flex flex-col gap-3" aria-labelledby="open-title">
            <Eyebrow id="open-title" as="h2" class="px-1">Belum diserahkan petugas</Eyebrow>

            <AppCard class="!px-[18px] !py-1">
                <ul class="divide-y divide-line">
                    <li v-for="session in open" :key="session.id" data-testid="open-session">
                        <Link :href="sessionUrl(session)" class="flex min-h-14 items-center justify-between gap-3 py-3">
                            <span class="flex flex-col">
                                <span class="text-[15px] font-bold">{{ formatDayMonth(session.date) }}</span>
                                <span class="text-[13px] text-muted">{{ session.group }} · sedang berjalan</span>
                            </span>
                            <span class="flex items-center gap-1 font-mono text-sm font-semibold text-muted">
                                {{ formatRupiah(session.recorded_total) }}
                                <ChevronRight :size="18" aria-hidden="true" />
                            </span>
                        </Link>
                    </li>
                </ul>
            </AppCard>
        </section>

        <section class="flex flex-col gap-3" aria-labelledby="confirmed-title">
            <Eyebrow id="confirmed-title" as="h2" class="px-1">Sudah dikunci</Eyebrow>

            <AppCard v-if="confirmed.length > 0" class="!px-[18px] !py-1">
                <ul class="divide-y divide-line">
                    <li v-for="session in confirmed" :key="session.id" data-testid="confirmed-session">
                        <Link :href="sessionUrl(session)" class="flex min-h-14 items-center justify-between gap-3 py-3">
                            <span class="flex flex-col">
                                <span class="text-[15px] font-bold">{{ formatDayMonth(session.date) }}</span>
                                <span class="text-[13px] text-muted">{{ session.group }}</span>
                                <span v-if="session.difference !== 0" class="text-[13px] font-semibold text-danger">
                                    Selisih {{ formatSignedRupiah(session.difference) }}
                                </span>
                            </span>
                            <span class="flex items-center gap-1 font-mono text-sm font-semibold text-primary-text">
                                +{{ formatNumber(session.received_amount) }}
                                <ChevronRight :size="18" class="text-muted" aria-hidden="true" />
                            </span>
                        </Link>
                    </li>
                </ul>
            </AppCard>

            <p v-else class="rounded-card border border-dashed border-line-strong px-4 py-6 text-center text-[15px] leading-normal text-muted">
                Belum ada setoran yang dikunci.
            </p>
        </section>

        <section v-if="direct.length > 0" class="flex flex-col gap-3" aria-labelledby="direct-title">
            <div class="px-1">
                <Eyebrow id="direct-title" as="h2">Setoran langsung terakhir</Eyebrow>
                <p class="mt-1 text-[13px] leading-normal text-muted">Ketuk untuk mengoreksi nominalnya.</p>
            </div>

            <AppCard class="!px-[18px] !py-1">
                <ul class="divide-y divide-line">
                    <li v-for="deposit in direct" :key="deposit.id">
                        <button type="button" class="flex w-full cursor-pointer items-center justify-between gap-3 py-3 text-left" data-testid="direct-deposit" @click="correctDirect(deposit)">
                        <span class="flex min-w-0 flex-col">
                            <span class="truncate text-[15px] font-bold">{{ deposit.house }} <span class="font-medium text-muted">· {{ deposit.resident }}</span></span>
                            <span class="truncate text-[13px] text-muted">{{ formatDayMonth(deposit.date) }}<template v-if="deposit.note"> · {{ deposit.note }}</template></span>
                        </span>
                        <span class="shrink-0 font-mono text-sm font-semibold text-primary-text">+{{ formatNumber(deposit.amount) }}</span>
                        </button>
                    </li>
                </ul>
            </AppCard>
        </section>

        <CorrectionSheet v-model:open="correctionOpen" :target="correctionTarget" :max-amount="10000000" :max-reason="255" />
    </TreasurerLayout>
</template>
