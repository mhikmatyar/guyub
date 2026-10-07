<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ChevronDown, ChevronLeft } from 'lucide-vue-next';
import AppCard from '@/Components/AppCard.vue';
import CorrectionHistory from '@/Components/CorrectionHistory.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';
import { formatDateLong, formatDayMonthShort, formatDayShort, formatMonthLong, formatNumber, formatRupiah, formatSignedBalance } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Detail penghuni (F-07; FLOWS: /bendahara/warga/:id): saldo, statistik bulan, rincian harian,
// dan riwayat penghunian rumah ini. Semua angka dihitung server (BalanceService).
const props = defineProps({
    // { id, code, block }
    house: {
        type: Object,
        required: true,
    },
    // Penghuni yang sedang dilihat, atau null bila rumah belum pernah dihuni:
    // { id, resident, phone, starts_on, ends_on, current, as_of, balance, status, arrears_nights, opening_balance, opening_note,
    //   month, months, summary: { opening_balance, contributed, obligation, closing_balance, paid_days, covered_days, arrears_days, active_days },
    //   days: [{ date, active, obligation, contributed, balance_after, status }] }
    occupancy: {
        type: Object,
        default: null,
    },
    // [{ id, resident, starts_on, ends_on, current, balance, status }]
    history: {
        type: Array,
        required: true,
    },
});

const listUrl = tenantUrl('bendahara/warga');
const pageUrl = `${listUrl}/${props.house.id}`;

const statusLabels = { overpaid: 'Lebih bayar', settled: 'Lunas', arrears: 'Menunggak' };
const statusClasses = { overpaid: 'bg-primary-soft text-primary-text', settled: 'bg-surface-2 text-muted', arrears: 'bg-danger-soft text-danger' };
const balanceTone = { overpaid: 'text-primary-text', settled: 'text-ink', arrears: 'text-danger' };

const dayLabels = { paid: 'Setor', covered: 'Kosong · tertutup saldo', arrears: 'Kosong · menunggak', inactive: 'Tidak aktif' };
const dayTone = { paid: 'text-primary-text', covered: 'text-muted', arrears: 'text-danger', inactive: 'text-muted' };

function visit(query) {
    router.get(pageUrl, query, { preserveScroll: true, preserveState: true, replace: true });
}

function changeMonth(event) {
    visit({ bulan: event.target.value, ...(props.occupancy.current ? {} : { penghuni: props.occupancy.id }) });
}

const period = (item) => `${formatDayMonthShort(item.starts_on)} ${item.starts_on.slice(0, 4)} – ${item.ends_on ? `${formatDayMonthShort(item.ends_on)} ${item.ends_on.slice(0, 4)}` : 'sekarang'}`;
</script>

<template>
    <TreasurerLayout :title="`Rumah ${house.code}`">
        <Link :href="listUrl" class="-mt-1 flex min-h-11 items-center gap-1 self-start text-[15px] font-bold text-muted">
            <ChevronLeft :size="20" :stroke-width="2.2" aria-hidden="true" />
            Warga
        </Link>

        <div class="px-1">
            <Eyebrow>Rumah {{ house.code }}</Eyebrow>
            <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]" data-testid="resident-name">
                {{ occupancy ? occupancy.resident : 'Tidak dihuni' }}
            </h1>
            <p v-if="occupancy && !occupancy.current" class="mt-1 text-sm font-semibold text-warn" data-testid="former-note">
                Penghuni lama · tinggal sampai {{ formatDateLong(occupancy.ends_on) }}
            </p>
        </div>

        <p v-if="!occupancy" class="rounded-card border border-dashed border-line-strong px-4 py-8 text-center text-[15px] leading-normal text-muted" data-testid="never-occupied">
            Rumah ini belum pernah dihuni, jadi tidak ada kewajiban iuran.
        </p>

        <template v-if="occupancy">
            <AppCard class="!p-[18px]" data-testid="balance-card">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-semibold text-muted">Saldo per {{ formatDayMonthShort(occupancy.as_of) }}</p>
                    <span :class="['rounded-full px-2.5 py-1 text-[13px] font-bold', statusClasses[occupancy.status]]" data-testid="balance-status">
                        {{ statusLabels[occupancy.status] }}
                    </span>
                </div>
                <p :class="['mt-1 text-[36px] leading-[1.1] font-extrabold tracking-[-0.03em]', balanceTone[occupancy.status]]" data-testid="balance">
                    {{ formatSignedBalance(occupancy.balance) }}
                </p>
                <p class="mt-3 border-t border-dashed border-line-strong pt-2.5 text-[13px] leading-normal text-muted">
                    <template v-if="occupancy.status === 'arrears'">Kira-kira {{ occupancy.arrears_nights }} malam belum terbayar. </template>
                    Tinggal sejak {{ formatDateLong(occupancy.starts_on) }}<template v-if="occupancy.phone"> · {{ occupancy.phone }}</template>
                </p>
                <p v-if="occupancy.opening_balance !== 0" class="mt-1 text-[13px] leading-normal text-muted" data-testid="opening-note">
                    Saldo awal {{ formatSignedBalance(occupancy.opening_balance) }}<template v-if="occupancy.opening_note"> · {{ occupancy.opening_note }}</template>
                </p>
            </AppCard>

            <div class="flex items-end justify-between gap-3 px-1">
                <Eyebrow as="h2">{{ formatMonthLong(occupancy.month) }}</Eyebrow>
                <label v-if="occupancy.months.length > 1" class="relative flex h-11 shrink-0 items-center gap-1 rounded-xl border border-line-strong bg-surface px-3 text-[13px] font-bold">
                    Ganti bulan
                    <ChevronDown :size="14" :stroke-width="2.4" aria-hidden="true" />
                    <select :value="occupancy.month" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Ganti bulan" data-testid="month-select" @change="changeMonth">
                        <option v-for="option in occupancy.months" :key="option" :value="option">{{ formatMonthLong(option) }}</option>
                    </select>
                </label>
            </div>

            <AppCard class="!px-[18px] !py-1" data-testid="month-summary">
                <dl class="divide-y divide-line text-[15px]">
                    <div class="flex justify-between gap-3 py-3">
                        <dt class="text-muted">Saldo awal bulan</dt>
                        <dd class="font-bold" data-testid="month-opening">{{ formatSignedBalance(occupancy.summary.opening_balance) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3 py-3">
                        <dt class="text-muted">Setoran</dt>
                        <dd class="font-bold text-primary-text" data-testid="month-contributed">{{ formatRupiah(occupancy.summary.contributed) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3 py-3">
                        <dt class="text-muted">Kewajiban · {{ occupancy.summary.active_days }} hari</dt>
                        <dd class="font-bold" data-testid="month-obligation">{{ formatRupiah(occupancy.summary.obligation) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3 py-3">
                        <dt class="font-bold">Saldo akhir</dt>
                        <dd class="font-extrabold" data-testid="month-closing">{{ formatSignedBalance(occupancy.summary.closing_balance) }}</dd>
                    </div>
                </dl>
            </AppCard>

            <dl class="grid grid-cols-3 gap-2" data-testid="month-days">
                <div class="rounded-tile border border-line bg-surface px-3 py-3">
                    <dd class="text-2xl leading-tight font-extrabold text-primary-text">{{ occupancy.summary.paid_days }}</dd>
                    <dt class="text-[13px] leading-tight text-muted">hari setor</dt>
                </div>
                <div class="rounded-tile border border-line bg-surface px-3 py-3">
                    <dd class="text-2xl leading-tight font-extrabold">{{ occupancy.summary.covered_days }}</dd>
                    <dt class="text-[13px] leading-tight text-muted">tertutup saldo</dt>
                </div>
                <div class="rounded-tile border border-line bg-surface px-3 py-3">
                    <dd class="text-2xl leading-tight font-extrabold text-danger">{{ occupancy.summary.arrears_days }}</dd>
                    <dt class="text-[13px] leading-tight text-muted">menunggak</dt>
                </div>
            </dl>

            <Eyebrow as="h2" class="px-1">Rincian harian</Eyebrow>

            <AppCard v-if="occupancy.days.length > 0" class="!px-[18px] !py-1">
                <ul class="divide-y divide-line">
                    <li v-for="day in occupancy.days" :key="day.date" class="flex items-center justify-between gap-3 py-2.5" data-testid="day-row">
                        <span class="min-w-0">
                            <span class="block text-[15px] font-bold">{{ formatDayShort(day.date) }}</span>
                            <span :class="['block text-[13px]', dayTone[day.status]]">
                                {{ dayLabels[day.status] }}<template v-if="day.contributed > 0"> {{ formatNumber(day.contributed) }}</template>
                            </span>
                        </span>
                        <span v-if="day.active || day.contributed > 0" :class="['shrink-0 font-mono text-sm font-semibold', day.balance_after < 0 ? 'text-danger' : 'text-muted']">
                            {{ formatSignedBalance(day.balance_after) }}
                        </span>
                        <span v-else class="shrink-0 text-sm text-muted">—</span>
                    </li>
                </ul>
            </AppCard>
            <p v-else class="rounded-card border border-dashed border-line-strong px-4 py-6 text-center text-[15px] text-muted">Belum ada hari yang dihitung di bulan ini.</p>

            <CorrectionHistory :corrections="occupancy.corrections" />
        </template>

        <template v-if="history.length > 0">
            <Eyebrow as="h2" class="px-1">Riwayat penghunian</Eyebrow>

            <AppCard class="!px-[18px] !py-1" data-testid="history">
                <ul class="divide-y divide-line">
                    <li v-for="item in history" :key="item.id" data-testid="history-row">
                        <Link :href="pageUrl" :data="item.current ? {} : { penghuni: item.id }" preserve-scroll class="flex min-h-14 items-center justify-between gap-3 py-2.5">
                            <span class="min-w-0">
                                <span class="block truncate text-[15px] font-bold">
                                    {{ item.resident }}
                                    <span v-if="occupancy && item.id === occupancy.id" class="font-medium text-primary-text">· sedang dilihat</span>
                                </span>
                                <span class="block text-[13px] text-muted">{{ period(item) }}</span>
                            </span>
                            <span v-if="item.balance !== null" :class="['shrink-0 rounded-full px-2.5 py-1 text-[13px] font-bold', statusClasses[item.status]]">
                                {{ item.balance === 0 ? 'Lunas' : formatSignedBalance(item.balance) }}
                            </span>
                            <span v-else class="shrink-0 text-[13px] text-muted">belum mulai</span>
                        </Link>
                    </li>
                </ul>
            </AppCard>
        </template>
    </TreasurerLayout>
</template>
