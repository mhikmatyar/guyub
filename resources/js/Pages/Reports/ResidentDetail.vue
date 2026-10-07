<script setup>
import ReportBadge from '@/Components/ReportBadge.vue';
import ReportMonthSelect from '@/Components/ReportMonthSelect.vue';
import ReportLayout from '@/Layouts/ReportLayout.vue';
import { formatDateShort, formatDayMonthShort, formatMonthLong, formatNumber, formatRupiah, formatSignedBalance } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Rincian iuran satu rumah untuk satu bulan (F-09): ringkasan + klasifikasi tiap hari.
const props = defineProps({
    // App\Services\ReportService::residentDetail()
    report: {
        type: Object,
        required: true,
    },
    months: {
        type: Array,
        required: true,
    },
    backUrl: {
        type: String,
        required: true,
    },
});

const monthUrl = (month) => tenantUrl(`laporan/penghuni/${month}/rumah/${props.report.house.id}`);

const dayLabels = { paid: 'Setor', covered: 'Kosong, tertutup saldo', arrears: 'Kosong, menunggak', inactive: 'Tidak aktif' };
const dayTone = { paid: '', covered: 'text-[#5F6A62]', arrears: 'text-[#B42318]', inactive: 'text-[#5F6A62] italic' };
const columns = 'grid grid-cols-[56px_minmax(0,1fr)_64px_64px_72px] gap-1.5 sm:grid-cols-[76px_minmax(0,1fr)_96px_96px_104px] sm:gap-2';
const period = (resident) => `${formatDayMonthShort(resident.starts_on)} ${resident.starts_on.slice(0, 4)} – ${resident.ends_on ? `${formatDayMonthShort(resident.ends_on)} ${resident.ends_on.slice(0, 4)}` : 'sekarang'}`;
</script>

<template>
    <ReportLayout
        :title="`Rincian ${report.house.code} ${formatMonthLong(report.month)}`"
        :heading="`Rincian Iuran Rumah ${report.house.code}`"
        :period="formatMonthLong(report.month)"
        :back-url="backUrl"
        back-label="Rekap penghuni"
    >
        <template #tools><ReportMonthSelect :month="report.month" :months="months" :url-for="monthUrl" /></template>
        <template #badge><ReportBadge :closing="report.closing" /></template>

        <section v-for="resident in report.residents" :key="resident.starts_on" class="flex flex-col gap-4" data-testid="detail-resident">
            <div>
                <h2 class="text-lg font-extrabold">{{ resident.resident }}</h2>
                <p class="text-[13px] text-[#5F6A62]">Tinggal {{ period(resident) }}</p>
            </div>

            <dl class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4" data-testid="detail-summary">
                <div class="rounded-[10px] border border-[#E4E7E1] px-3 py-2.5">
                    <dt class="text-xs text-[#5F6A62]">Saldo awal</dt>
                    <dd class="font-extrabold">{{ formatSignedBalance(resident.summary.opening_balance) }}</dd>
                </div>
                <div class="rounded-[10px] border border-[#E4E7E1] px-3 py-2.5">
                    <dt class="text-xs text-[#5F6A62]">Total setor</dt>
                    <dd class="font-extrabold text-[#17603D]">{{ formatRupiah(resident.summary.contributed) }}</dd>
                </div>
                <div class="rounded-[10px] border border-[#E4E7E1] px-3 py-2.5">
                    <dt class="text-xs text-[#5F6A62]">Kewajiban · {{ resident.summary.active_days }} hari</dt>
                    <dd class="font-extrabold">{{ formatRupiah(resident.summary.obligation) }}</dd>
                </div>
                <div class="rounded-[10px] border border-[#E4E7E1] px-3 py-2.5">
                    <dt class="text-xs text-[#5F6A62]">Saldo akhir</dt>
                    <dd :class="['font-extrabold', resident.summary.closing_balance < 0 ? 'text-[#B42318]' : '']">{{ formatSignedBalance(resident.summary.closing_balance) }}</dd>
                </div>
            </dl>

            <p class="text-sm text-[#5F6A62]" data-testid="detail-days">
                <b class="text-[#131A15]">{{ resident.summary.paid_days }}</b> hari setor ·
                <b class="text-[#131A15]">{{ resident.summary.covered_days }}</b> kosong tertutup saldo ·
                <b class="text-[#B42318]">{{ resident.summary.arrears_days }}</b> kosong menunggak
            </p>

            <div class="overflow-hidden rounded-[10px] border border-[#E4E7E1] text-[12px] sm:text-[13px]" role="table" :aria-label="`Rincian harian ${resident.resident}`">
                <div :class="[columns, 'bg-[#1F5C3F] px-2.5 py-2.5 font-bold text-white sm:px-3.5']" role="row">
                    <span role="columnheader">Tanggal</span>
                    <span role="columnheader">Keterangan</span>
                    <span class="text-right" role="columnheader">Setor</span>
                    <span class="text-right" role="columnheader">Kewajiban</span>
                    <span class="text-right" role="columnheader">Saldo</span>
                </div>
                <div
                    v-for="day in resident.days"
                    :key="day.date"
                    :class="[columns, 'border-b border-[#E4E7E1] px-2.5 py-1.5 last:border-b-0 sm:px-3.5', dayTone[day.status]]"
                    role="row"
                    data-testid="detail-day"
                >
                    <span role="cell">{{ formatDateShort(day.date) }}</span>
                    <span role="cell">{{ dayLabels[day.status] }}</span>
                    <span class="text-right" role="cell">{{ day.contributed > 0 ? formatNumber(day.contributed) : '' }}</span>
                    <span class="text-right" role="cell">{{ day.obligation > 0 ? formatNumber(day.obligation) : '' }}</span>
                    <span class="text-right" role="cell">{{ day.active || day.contributed > 0 ? formatSignedBalance(day.balance_after) : '' }}</span>
                </div>
            </div>
        </section>

        <p v-if="report.residents.length === 0" class="rounded-[10px] border border-dashed border-[#D3D8D0] px-4 py-10 text-center text-[15px] text-[#5F6A62]" data-testid="report-empty">
            Rumah ini tidak berpenghuni di bulan ini.
        </p>

        <template #footnote><span>{{ report.house.code }} · {{ formatMonthLong(report.month) }}</span></template>
    </ReportLayout>
</template>
