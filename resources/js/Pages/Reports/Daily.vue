<script setup>
import ReportBadge from '@/Components/ReportBadge.vue';
import ReportMonthSelect from '@/Components/ReportMonthSelect.vue';
import ReportTabs from '@/Components/ReportTabs.vue';
import ReportLayout from '@/Layouts/ReportLayout.vue';
import { formatDateShort, formatMonthLong, formatNumber, formatSignedBalance } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Rekap harian (F-09): total per malam, kelompok yang bertugas, uang diterima, dan selisih.
defineProps({
    // App\Services\ReportService::daily()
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

const monthUrl = (month) => tenantUrl(`laporan/harian/${month}`);
const columns = 'grid grid-cols-[52px_minmax(0,1fr)_44px_68px_68px_60px] gap-1.5 sm:grid-cols-[76px_minmax(0,1fr)_64px_96px_96px_84px] sm:gap-2';

function note(row) {
    if (row.status === 'no_session') {
        return `Tidak ada setoran — ${row.reason}`;
    }

    if (row.status === 'none') {
        return row.tonight ? 'Belum dimulai' : 'Tidak ada setoran — belum ada keterangan';
    }

    const state = { open: ' · sedang berjalan', submitted: ' · menunggu dicocokkan', confirmed: '' }[row.status];

    return `${row.group}${state}`;
}
</script>

<template>
    <ReportLayout :title="`Rekap harian ${formatMonthLong(report.month)}`" heading="Rekap Jimpitan Harian" :period="formatMonthLong(report.month)" :back-url="backUrl">
        <template #tools><ReportMonthSelect :month="report.month" :months="months" :url-for="monthUrl" /></template>
        <template #tabs><ReportTabs current="harian" :month="report.month" /></template>
        <template #badge><ReportBadge :closing="report.closing" /></template>

        <div v-if="report.rows.length > 0" class="overflow-hidden rounded-[10px] border border-[#E4E7E1] text-[12px] sm:text-[13px]" role="table" aria-label="Rekap jimpitan harian" data-testid="daily-table">
            <div :class="[columns, 'bg-[#1F5C3F] px-2.5 py-2.5 leading-tight font-bold text-white sm:px-3.5']" role="row">
                <span role="columnheader">Malam</span>
                <span role="columnheader">Kelompok</span>
                <span class="text-right" role="columnheader" title="Jumlah rumah yang setor">Rumah</span>
                <span class="text-right" role="columnheader">Catatan</span>
                <span class="text-right" role="columnheader">Diterima</span>
                <span class="text-right" role="columnheader">Selisih</span>
            </div>

            <div
                v-for="row in report.rows"
                :key="row.date"
                :class="[columns, 'border-b border-[#E4E7E1] px-2.5 py-2 sm:px-3.5', row.session_id ? '' : 'text-[#5F6A62] italic']"
                role="row"
                data-testid="daily-row"
            >
                <span role="cell">{{ formatDateShort(row.date) }}</span>
                <span class="break-words" role="cell">
                    {{ note(row) }}
                    <span v-if="row.attendees.length > 0" class="block text-[11px] text-[#5F6A62] not-italic">{{ row.attendees.join(', ') }}</span>
                    <span v-if="row.difference_note" class="block text-[11px] text-[#B42318] not-italic">{{ row.difference_note }}</span>
                </span>
                <span class="text-right" role="cell">{{ row.session_id ? row.houses_paid : '' }}</span>
                <span class="text-right" role="cell">{{ row.session_id ? formatNumber(row.recorded) : '' }}</span>
                <span class="text-right" role="cell">{{ row.received === null ? '' : formatNumber(row.received) }}</span>
                <span :class="['text-right', row.difference ? 'font-bold text-[#B42318]' : '']" role="cell">{{ row.difference === null ? '' : formatSignedBalance(row.difference) }}</span>
            </div>

            <div :class="[columns, 'bg-[#F4F5F2] px-2.5 py-2.5 font-extrabold sm:px-3.5']" role="row" data-testid="daily-total">
                <span role="cell">Total</span>
                <span role="cell">{{ report.totals.nights }} malam ronda</span>
                <span role="cell"></span>
                <span class="text-right" role="cell">{{ formatNumber(report.totals.recorded) }}</span>
                <span class="text-right" role="cell">{{ formatNumber(report.totals.received) }}</span>
                <span :class="['text-right', report.totals.difference !== 0 ? 'text-[#B42318]' : '']" role="cell">{{ formatSignedBalance(report.totals.difference) }}</span>
            </div>
        </div>

        <p v-else class="rounded-[10px] border border-dashed border-[#D3D8D0] px-4 py-10 text-center text-[15px] text-[#5F6A62]" data-testid="report-empty">
            Belum ada malam ronda di bulan ini.
        </p>

        <p class="text-xs leading-normal text-[#5F6A62]">"Catatan" = total yang dicatat petugas; "Diterima" = uang yang dihitung bendahara; selisih = diterima − catatan.</p>

        <template #footnote><span>{{ formatMonthLong(report.month) }}</span></template>
    </ReportLayout>
</template>
