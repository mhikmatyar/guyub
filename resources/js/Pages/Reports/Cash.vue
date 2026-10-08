<script setup>
import { router } from '@inertiajs/vue3';
import { ChevronDown } from 'lucide-vue-next';
import { computed } from 'vue';
import ReportTabs from '@/Components/ReportTabs.vue';
import ReportLayout from '@/Layouts/ReportLayout.vue';
import { formatDateLong, formatDateShort, formatDayMonthShort, formatMonthLong, formatNumber, formatRupiah } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// L1 — Laporan kas bulanan (F-09): Tanggal · Keterangan · Masuk · Keluar · Saldo, ditutup
// ringkasan, penggunaan dana, sisa pinjaman, dan kolom tanda tangan. Istilah Masuk/Keluar.
const props = defineProps({
    // App\Services\ReportService::cashMonthly()
    report: {
        type: Object,
        required: true,
    },
    months: {
        type: Array,
        required: true,
    },
    // { treasurer }
    signers: {
        type: Object,
        required: true,
    },
    backUrl: {
        type: String,
        required: true,
    },
});

const period = computed(() => `${formatMonthLong(props.report.month)} · ${formatDayMonthShort(props.report.from).split(' ')[0]}–${formatDayMonthShort(props.report.to)}`);

const badge = computed(() => {
    const closing = props.report.closing;

    if (!closing.closed) {
        return { text: 'Belum tutup buku', tone: 'bg-[#F0F2EE] text-[#5F6A62]' };
    }

    const closedOn = formatDateLong(closing.closed_at).split(', ')[1];

    return closing.revised
        ? { text: `Tutup buku · ${closedOn} · direvisi`, tone: 'bg-[#FDF3E1] text-[#9A5B00]' }
        : { text: `Tutup buku · ${closedOn}`, tone: 'bg-[#E6F2EB] text-[#17603D]' };
});

function changeMonth(event) {
    router.get(tenantUrl(`laporan/kas/${event.target.value}`));
}

const columns = 'grid grid-cols-[52px_minmax(0,1fr)_68px_68px_78px] gap-1.5 sm:grid-cols-[76px_minmax(0,1fr)_96px_96px_104px] sm:gap-2';
const rowTone = { in: '', out: 'text-[#B42318]', night: 'text-[#5F6A62] italic' };
</script>

<template>
    <ReportLayout
        :title="`Laporan kas ${formatMonthLong(report.month)}`"
        heading="Laporan Kas Jimpitan"
        :period="period"
        :back-url="backUrl"
        :pdf-url="tenantUrl(`laporan/kas/${report.month}/pdf`)"
        :excel-url="tenantUrl(`laporan/kas/${report.month}/excel`)"
    >
        <template #tools>
            <label class="relative flex h-11 items-center gap-1 rounded-xl border border-line-strong bg-surface px-3 text-sm font-bold">
                {{ formatMonthLong(report.month) }}
                <ChevronDown :size="14" :stroke-width="2.4" aria-hidden="true" />
                <select :value="report.month" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Pilih bulan" data-testid="report-month" @change="changeMonth">
                    <option v-for="option in months" :key="option" :value="option">{{ formatMonthLong(option) }}</option>
                </select>
            </label>
        </template>

        <template #tabs><ReportTabs current="kas" :month="report.month" /></template>

        <template #badge>
            <span :class="['rounded-full px-3 py-[5px] text-xs font-bold', badge.tone]" data-testid="report-badge">{{ badge.text }}</span>
        </template>

        <div class="overflow-hidden rounded-[10px] border border-[#E4E7E1] text-[12px] sm:text-[13px]" role="table" aria-label="Buku kas" data-testid="ledger">
            <div :class="[columns, 'bg-[#1F5C3F] px-2.5 py-2.5 font-bold text-white sm:px-3.5']" role="row">
                <span role="columnheader">Tanggal</span>
                <span role="columnheader">Keterangan</span>
                <span class="text-right" role="columnheader">Masuk</span>
                <span class="text-right" role="columnheader">Keluar</span>
                <span class="text-right" role="columnheader">Saldo</span>
            </div>

            <div :class="[columns, 'border-b border-[#E4E7E1] bg-[#F4F5F2] px-2.5 py-2 font-bold sm:px-3.5']" role="row" data-testid="ledger-opening">
                <span role="cell">{{ formatDateShort(report.from) }}</span>
                <span role="cell">Saldo awal</span>
                <span role="cell"></span>
                <span role="cell"></span>
                <span class="text-right" role="cell">{{ formatNumber(report.opening_balance) }}</span>
            </div>

            <div
                v-for="row in report.rows"
                :key="row.key"
                :class="[columns, 'border-b border-[#E4E7E1] px-2.5 py-2 last:border-b-0 sm:px-3.5', rowTone[row.type]]"
                role="row"
                data-testid="ledger-row"
            >
                <span role="cell">{{ formatDateShort(row.date) }}</span>
                <span class="break-words" role="cell">{{ row.description }}</span>
                <span class="text-right" role="cell">{{ row.in > 0 ? formatNumber(row.in) : '' }}</span>
                <span class="text-right" role="cell">{{ row.out > 0 ? formatNumber(row.out) : '' }}</span>
                <span class="text-right" role="cell">{{ row.balance === null ? '' : formatNumber(row.balance) }}</span>
            </div>

            <p v-if="report.rows.length === 0" class="px-3.5 py-6 text-center text-[#5F6A62]" data-testid="ledger-empty">Belum ada transaksi kas di bulan ini.</p>
        </div>

        <div class="print-keep grid gap-4 text-sm sm:grid-cols-2 print:grid-cols-2">
            <section class="flex flex-col gap-2 rounded-[10px] border border-[#E4E7E1] px-[18px] py-4" data-testid="report-summary">
                <h2 class="mb-0.5 font-mono text-[11px] tracking-[0.18em] text-[#5F6A62] uppercase">Ringkasan</h2>
                <p class="flex justify-between gap-3"><span>Saldo awal</span><b>{{ formatRupiah(report.summary.opening) }}</b></p>
                <p class="flex justify-between gap-3"><span>Total masuk</span><b class="text-[#17603D]">{{ formatRupiah(report.summary.in) }}</b></p>
                <p class="flex justify-between gap-3"><span>Total keluar</span><b class="text-[#B42318]">{{ formatRupiah(report.summary.out) }}</b></p>
                <p class="flex justify-between gap-3 border-t border-dashed border-[#D3D8D0] pt-2 text-[15px] font-extrabold"><span>Saldo akhir</span><span data-testid="summary-closing">{{ formatRupiah(report.summary.closing) }}</span></p>
                <p v-for="loan in report.loans" :key="loan.id" class="flex justify-between gap-3 text-[#9A5B00]" data-testid="report-loan">
                    <span>Sisa pinjaman ke {{ loan.lender }}</span><b>{{ formatRupiah(loan.outstanding) }}</b>
                </p>
            </section>

            <section class="flex flex-col gap-2 rounded-[10px] border border-[#E4E7E1] px-[18px] py-4" data-testid="report-usage">
                <h2 class="mb-0.5 font-mono text-[11px] tracking-[0.18em] text-[#5F6A62] uppercase">Penggunaan dana</h2>
                <p v-for="item in report.usage" :key="item.name" class="flex justify-between gap-3">
                    <span>{{ item.name }}</span><b>{{ formatNumber(item.amount) }} · {{ item.percent }}%</b>
                </p>
                <p v-if="report.usage.length === 0" class="text-[#5F6A62]">Belum ada pengeluaran bulan ini.</p>
                <p class="border-t border-dashed border-[#D3D8D0] pt-2 text-xs leading-normal text-[#5F6A62]" data-testid="report-usage-note">
                    Cicilan pinjaman dihitung ke keperluannya.
                    <template v-if="report.policy_notes.length > 0">Kebijakan: {{ report.policy_notes[0].body }}</template>
                    Malam ada setoran {{ report.income_nights.with }}/{{ report.income_nights.of }}.
                </p>
            </section>
        </div>

        <div class="print-keep mt-4 grid grid-cols-2 gap-4 pt-6 text-center text-sm">
            <div class="flex flex-col gap-14">
                <span class="text-[#5F6A62]">Bendahara</span>
                <span class="mx-4 border-t border-[#131A15] pt-1.5 font-bold sm:mx-10" data-testid="signer-treasurer">{{ signers.treasurer ?? ' ' }}</span>
            </div>
            <div class="flex flex-col gap-14">
                <span class="text-[#5F6A62]">Ketua RT</span>
                <span class="mx-4 border-t border-[#131A15] pt-1.5 font-bold sm:mx-10">&nbsp;</span>
            </div>
        </div>

        <template #footnote><span>{{ formatMonthLong(report.month) }}</span></template>
    </ReportLayout>
</template>
