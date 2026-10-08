<script setup>
import { Link } from '@inertiajs/vue3';
import ReportBadge from '@/Components/ReportBadge.vue';
import ReportMonthSelect from '@/Components/ReportMonthSelect.vue';
import ReportTabs from '@/Components/ReportTabs.vue';
import ReportLayout from '@/Layouts/ReportLayout.vue';
import { formatMonthLong, formatNumber, formatSignedBalance } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Rekap penghuni bulanan (F-09): satu baris per penghuni dengan tujuh kolom PRD + baris total.
const props = defineProps({
    // App\Services\ReportService::residentMonthly()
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

const base = tenantUrl('laporan/penghuni');
const monthUrl = (month) => `${base}/${month}${props.report.block ? `?blok=${encodeURIComponent(props.report.block)}` : ''}`;
const blockUrl = (block) => `${base}/${props.report.month}${block ? `?blok=${encodeURIComponent(block)}` : ''}`;
const houseUrl = (row) => `${base}/${props.report.month}/rumah/${row.house_id}`;

const columns = 'grid grid-cols-[52px_minmax(110px,1fr)_70px_70px_70px_74px_44px_48px_52px] gap-1.5 sm:grid-cols-[58px_minmax(120px,1fr)_78px_78px_78px_82px_48px_52px_58px]';
const balanceTone = (value) => (value < 0 ? 'text-[#B42318]' : value > 0 ? 'text-[#17603D]' : '');
</script>

<template>
    <ReportLayout
        :title="`Rekap penghuni ${formatMonthLong(report.month)}`"
        heading="Rekap Iuran per Penghuni"
        :period="`${formatMonthLong(report.month)}${report.block ? ` · Blok ${report.block}` : ''}`"
        :back-url="backUrl"
        :pdf-url="`${base}/${report.month}/pdf${report.block ? `?blok=${encodeURIComponent(report.block)}` : ''}`"
        :excel-url="`${base}/${report.month}/excel${report.block ? `?blok=${encodeURIComponent(report.block)}` : ''}`"
    >
        <template #tools><ReportMonthSelect :month="report.month" :months="months" :url-for="monthUrl" /></template>
        <template #tabs><ReportTabs current="penghuni" :month="report.month" /></template>
        <template #badge><ReportBadge :closing="report.closing" /></template>

        <div v-if="report.blocks.length > 1" class="flex flex-wrap gap-1.5 print:hidden" role="group" aria-label="Filter blok">
            <Link
                v-for="block in [null, ...report.blocks]"
                :key="block ?? 'all'"
                :href="blockUrl(block)"
                preserve-scroll
                :class="[
                    'inline-flex h-11 min-w-11 items-center justify-center rounded-full px-3 text-[13px] font-bold',
                    report.block === block ? 'bg-[#1F5C3F] text-white' : 'border border-[#D3D8D0] bg-white',
                ]"
                :data-testid="`report-block-${block ?? 'all'}`"
            >
                {{ block === null ? 'Semua blok' : `Blok ${block}` }}
            </Link>
        </div>

        <!-- Tabel lebar: di HP digeser mendatar di dalam kertas, halamannya sendiri tidak ikut bergeser. -->
        <div v-if="report.rows.length > 0" class="overflow-x-auto rounded-[10px] border border-[#E4E7E1]">
            <div class="min-w-[640px] text-[12px] sm:text-[13px]" role="table" aria-label="Rekap iuran per penghuni" data-testid="resident-table">
                <div :class="[columns, 'bg-[#1F5C3F] px-2.5 py-2.5 leading-tight font-bold text-white']" role="row">
                    <span role="columnheader">Rumah</span>
                    <span role="columnheader">Penghuni</span>
                    <span class="text-right" role="columnheader">Saldo awal</span>
                    <span class="text-right" role="columnheader">Setor</span>
                    <span class="text-right" role="columnheader">Kewajiban</span>
                    <span class="text-right" role="columnheader">Saldo akhir</span>
                    <span class="text-right" role="columnheader" title="Jumlah hari setor">Hari setor</span>
                    <span class="text-right" role="columnheader" title="Hari kosong yang tertutup saldo">Ter­tutup</span>
                    <span class="text-right" role="columnheader" title="Hari kosong yang menunggak">Me­nung­gak</span>
                </div>

                <component
                    :is="row.house_id ? Link : 'div'"
                    v-for="row in report.rows"
                    :key="`${row.house}-${row.resident}`"
                    :href="row.house_id ? houseUrl(row) : undefined"
                    :class="[columns, 'min-h-11 items-center border-b border-[#E4E7E1] px-2.5 py-2 print:min-h-0']"
                    role="row"
                    data-testid="resident-report-row"
                >
                    <span class="font-bold" role="cell">{{ row.house }}</span>
                    <span class="truncate" role="cell">{{ row.resident }}</span>
                    <span :class="['text-right', balanceTone(row.opening_balance)]" role="cell">{{ formatSignedBalance(row.opening_balance) }}</span>
                    <span class="text-right" role="cell">{{ formatNumber(row.contributed) }}</span>
                    <span class="text-right" role="cell">{{ formatNumber(row.obligation) }}</span>
                    <span :class="['text-right font-bold', balanceTone(row.closing_balance)]" role="cell">{{ formatSignedBalance(row.closing_balance) }}</span>
                    <span class="text-right" role="cell">{{ row.paid_days }}</span>
                    <span class="text-right" role="cell">{{ row.covered_days }}</span>
                    <span :class="['text-right', row.arrears_days > 0 ? 'text-[#B42318]' : '']" role="cell">{{ row.arrears_days }}</span>
                </component>

                <div :class="[columns, 'bg-[#F4F5F2] px-2.5 py-2.5 font-extrabold']" role="row" data-testid="resident-report-total">
                    <span role="cell">Total</span>
                    <span role="cell">{{ report.rows.length }} penghuni</span>
                    <span class="text-right" role="cell">{{ formatSignedBalance(report.totals.opening_balance) }}</span>
                    <span class="text-right" role="cell">{{ formatNumber(report.totals.contributed) }}</span>
                    <span class="text-right" role="cell">{{ formatNumber(report.totals.obligation) }}</span>
                    <span class="text-right" role="cell">{{ formatSignedBalance(report.totals.closing_balance) }}</span>
                    <span class="text-right" role="cell">{{ report.totals.paid_days }}</span>
                    <span class="text-right" role="cell">{{ report.totals.covered_days }}</span>
                    <span class="text-right" role="cell">{{ report.totals.arrears_days }}</span>
                </div>
            </div>
        </div>

        <p v-else class="rounded-[10px] border border-dashed border-[#D3D8D0] px-4 py-10 text-center text-[15px] text-[#5F6A62]" data-testid="report-empty">
            Belum ada penghuni yang tercatat di bulan ini.
        </p>

        <p class="text-xs leading-normal text-[#5F6A62]">
            Saldo akhir = saldo awal + setor − kewajiban. "Tertutup" = hari tanpa setoran yang masih tertutup saldo; "Menunggak" = hari tanpa setoran saat saldo sudah minus.
            Ketuk satu baris untuk melihat rincian hariannya.
        </p>

        <template #footnote><span>{{ formatMonthLong(report.month) }}</span></template>
    </ReportLayout>
</template>
