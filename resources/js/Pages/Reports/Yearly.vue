<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ChevronDown } from 'lucide-vue-next';
import ReportTabs from '@/Components/ReportTabs.vue';
import ReportLayout from '@/Layouts/ReportLayout.vue';
import { formatDateLong, formatMonthLong, formatNumber, formatRupiah, formatSignedBalance } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Laporan tahunan (F-09): kas tahunan (saldo awal, pemasukan ronda & langsung, pengeluaran per
// kategori, saldo akhir, ringkasan tiap bulan) dan matriks 12 bulan per penghuni + total tahun.
const props = defineProps({
    // App\Services\ReportService::yearly()
    report: {
        type: Object,
        required: true,
    },
    years: {
        type: Array,
        required: true,
    },
    // Bulan tujuan tab laporan bulanan ("YYYY-MM")
    tabMonth: {
        type: String,
        required: true,
    },
    backUrl: {
        type: String,
        required: true,
    },
});

const base = tenantUrl('laporan/tahunan');
const blockUrl = (block) => `${base}/${props.report.year}${block ? `?blok=${encodeURIComponent(block)}` : ''}`;

function changeYear(event) {
    router.get(`${base}/${event.target.value}`);
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const cashColumns = 'grid grid-cols-[minmax(0,1fr)_72px_72px_72px_78px] gap-1.5 sm:grid-cols-[minmax(0,1fr)_110px_110px_110px_120px] sm:gap-2';
const balanceTone = (value) => (value < 0 ? 'text-[#B42318]' : value > 0 ? 'text-[#17603D]' : 'text-[#5F6A62]');
</script>

<template>
    <ReportLayout
        :title="`Laporan tahunan ${report.year}`"
        heading="Laporan Tahunan Jimpitan"
        :period="`Tahun ${report.year} · sampai ${formatDateLong(report.through).split(', ')[1]}${report.block ? ` · Blok ${report.block}` : ''}`"
        :back-url="backUrl"
        :pdf-url="`${base}/${report.year}/pdf${report.block ? `?blok=${encodeURIComponent(report.block)}` : ''}`"
        :excel-url="`${base}/${report.year}/excel${report.block ? `?blok=${encodeURIComponent(report.block)}` : ''}`"
        landscape
    >
        <template #tools>
            <label class="relative flex h-11 items-center gap-1 rounded-xl border border-line-strong bg-surface px-3 text-sm font-bold">
                {{ report.year }}
                <ChevronDown :size="14" :stroke-width="2.4" aria-hidden="true" />
                <select :value="report.year" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Pilih tahun" data-testid="report-year" @change="changeYear">
                    <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
                </select>
            </label>
        </template>

        <template #tabs><ReportTabs current="tahunan" :month="tabMonth" /></template>

        <section class="flex flex-col gap-4" aria-labelledby="yearly-cash">
            <h2 id="yearly-cash" class="text-lg font-extrabold">Kas tahunan</h2>

            <div class="print-keep grid gap-4 text-sm sm:grid-cols-2 print:grid-cols-2">
                <div class="flex flex-col gap-2 rounded-[10px] border border-[#E4E7E1] px-[18px] py-4" data-testid="yearly-cash-in">
                    <h3 class="mb-0.5 font-mono text-[11px] tracking-[0.18em] text-[#5F6A62] uppercase">Saldo awal &amp; pemasukan</h3>
                    <p class="flex justify-between gap-3"><span>Saldo kas awal tahun</span><b>{{ formatRupiah(report.cash.opening) }}</b></p>
                    <p v-if="report.cash.opening_entries > 0" class="flex justify-between gap-3"><span>Saldo awal saat mulai pakai</span><b>{{ formatRupiah(report.cash.opening_entries) }}</b></p>
                    <p class="flex justify-between gap-3"><span>Jimpitan lewat ronda</span><b class="text-[#17603D]">{{ formatRupiah(report.cash.patrol_deposits) }}</b></p>
                    <p class="flex justify-between gap-3"><span>Setoran langsung</span><b class="text-[#17603D]">{{ formatRupiah(report.cash.direct_deposits) }}</b></p>
                    <p v-if="report.cash.loan_disbursements > 0" class="flex justify-between gap-3"><span>Pinjaman masuk kas</span><b>{{ formatRupiah(report.cash.loan_disbursements) }}</b></p>
                    <p v-if="report.cash.other_in > 0" class="flex justify-between gap-3"><span>Koreksi masuk</span><b>{{ formatRupiah(report.cash.other_in) }}</b></p>
                    <p class="flex justify-between gap-3 border-t border-dashed border-[#D3D8D0] pt-2 font-extrabold"><span>Total masuk</span><span>{{ formatRupiah(report.cash.total_in) }}</span></p>
                </div>

                <div class="flex flex-col gap-2 rounded-[10px] border border-[#E4E7E1] px-[18px] py-4" data-testid="yearly-cash-out">
                    <h3 class="mb-0.5 font-mono text-[11px] tracking-[0.18em] text-[#5F6A62] uppercase">Pengeluaran &amp; saldo akhir</h3>
                    <p v-for="item in report.cash.expenses" :key="item.name" class="flex justify-between gap-3">
                        <span>{{ item.name }} <span class="text-[#5F6A62]">· {{ item.percent }}%</span></span><b class="text-[#B42318]">{{ formatRupiah(item.amount) }}</b>
                    </p>
                    <p v-if="report.cash.expenses.length === 0" class="text-[#5F6A62]">Belum ada pengeluaran tahun ini.</p>
                    <p v-if="report.cash.loan_repayments > 0" class="flex justify-between gap-3"><span>Pengembalian pinjaman</span><b class="text-[#B42318]">{{ formatRupiah(report.cash.loan_repayments) }}</b></p>
                    <p v-if="report.cash.other_out > 0" class="flex justify-between gap-3"><span>Koreksi keluar</span><b>{{ formatRupiah(report.cash.other_out) }}</b></p>
                    <p class="flex justify-between gap-3 border-t border-dashed border-[#D3D8D0] pt-2 font-extrabold"><span>Total keluar</span><span>{{ formatRupiah(report.cash.total_out) }}</span></p>
                    <p class="flex justify-between gap-3 text-[15px] font-extrabold"><span>Saldo kas akhir</span><span data-testid="yearly-closing">{{ formatRupiah(report.cash.closing) }}</span></p>
                    <p v-for="loan in report.cash.loans" :key="loan.id" class="flex justify-between gap-3 text-[#9A5B00]"><span>Sisa pinjaman ke {{ loan.lender }}</span><b>{{ formatRupiah(loan.outstanding) }}</b></p>
                </div>
            </div>

            <div class="overflow-hidden rounded-[10px] border border-[#E4E7E1] text-[12px] sm:text-[13px]" role="table" aria-label="Kas per bulan" data-testid="yearly-cash-months">
                <div :class="[cashColumns, 'bg-[#1F5C3F] px-2.5 py-2.5 font-bold text-white sm:px-3.5']" role="row">
                    <span role="columnheader">Bulan</span>
                    <span class="text-right" role="columnheader">Saldo awal</span>
                    <span class="text-right" role="columnheader">Masuk</span>
                    <span class="text-right" role="columnheader">Keluar</span>
                    <span class="text-right" role="columnheader">Saldo akhir</span>
                </div>
                <div
                    v-for="month in report.cash.months"
                    :key="month.month"
                    :class="[cashColumns, 'border-b border-[#E4E7E1] px-2.5 py-2 last:border-b-0 sm:px-3.5', month.closing === null ? 'text-[#5F6A62]' : '']"
                    role="row"
                    data-testid="yearly-cash-row"
                >
                    <span role="cell">
                        <Link v-if="month.closing !== null" :href="tenantUrl(`laporan/kas/${month.month}`)" class="-my-3.5 inline-flex min-h-11 items-center font-bold underline print:no-underline">{{ formatMonthLong(month.month).split(' ')[0] }}</Link>
                        <template v-else>{{ formatMonthLong(month.month).split(' ')[0] }}</template>
                        <span v-if="month.closed" class="ml-1 text-[11px] text-[#17603D]">· tutup buku</span>
                    </span>
                    <template v-if="month.closing !== null">
                        <span class="text-right" role="cell">{{ formatNumber(month.opening) }}</span>
                        <span class="text-right" role="cell">{{ formatNumber(month.in) }}</span>
                        <span class="text-right text-[#B42318]" role="cell">{{ month.out > 0 ? formatNumber(month.out) : '0' }}</span>
                        <span class="text-right font-bold" role="cell">{{ formatNumber(month.closing) }}</span>
                    </template>
                    <span v-else class="col-span-4 text-right italic" role="cell">—</span>
                </div>
            </div>
        </section>

        <section class="flex flex-col gap-4" aria-labelledby="yearly-residents">
            <div>
                <h2 id="yearly-residents" class="text-lg font-extrabold">Iuran per penghuni</h2>
                <p class="text-[13px] text-[#5F6A62]">Tiap bulan: baris atas total setor, baris bawah saldo akhir bulan itu.</p>
            </div>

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

            <!-- Matriks lebar: digeser mendatar di dalam kertas, halamannya sendiri tidak ikut bergeser. -->
            <div v-if="report.rows.length > 0" class="overflow-x-auto rounded-[10px] border border-[#E4E7E1]">
                <table class="w-full min-w-[1040px] border-collapse text-[11px] leading-tight" data-testid="yearly-matrix">
                    <thead>
                        <tr class="bg-[#1F5C3F] text-white">
                            <th scope="col" class="px-2 py-2 text-left font-bold">Rumah</th>
                            <th scope="col" class="px-2 py-2 text-left font-bold">Penghuni</th>
                            <th v-for="(month, index) in report.months" :key="month" scope="col" class="px-1.5 py-2 text-right font-bold">{{ MONTHS[index] }}</th>
                            <th scope="col" class="px-2 py-2 text-right font-bold">Total setor</th>
                            <th scope="col" class="px-2 py-2 text-right font-bold">Saldo akhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in report.rows" :key="`${row.house}-${row.resident}`" class="border-b border-[#E4E7E1]" data-testid="yearly-row">
                            <th scope="row" class="px-2 py-1.5 text-left font-bold whitespace-nowrap">{{ row.house }}</th>
                            <td class="max-w-[120px] truncate px-2 py-1.5">{{ row.resident }}</td>
                            <td v-for="(cell, index) in row.months" :key="index" class="px-1.5 py-1.5 text-right whitespace-nowrap">
                                <template v-if="cell">
                                    <span class="block">{{ formatNumber(cell.contributed) }}</span>
                                    <span :class="['block', balanceTone(cell.closing_balance)]">{{ formatSignedBalance(cell.closing_balance) }}</span>
                                </template>
                                <span v-else class="text-[#D3D8D0]">—</span>
                            </td>
                            <td class="px-2 py-1.5 text-right font-bold whitespace-nowrap">{{ formatNumber(row.contributed) }}</td>
                            <td :class="['px-2 py-1.5 text-right font-bold whitespace-nowrap', balanceTone(row.closing_balance)]">{{ formatSignedBalance(row.closing_balance) }}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="bg-[#F4F5F2] font-extrabold" data-testid="yearly-total">
                            <th scope="row" class="px-2 py-2 text-left">Total</th>
                            <td class="px-2 py-2">{{ report.rows.length }} penghuni</td>
                            <td v-for="(cell, index) in report.totals.months" :key="index" class="px-1.5 py-2 text-right whitespace-nowrap">
                                <template v-if="report.cash.months[index].closing !== null">
                                    <span class="block">{{ formatNumber(cell.contributed) }}</span>
                                    <span class="block">{{ formatSignedBalance(cell.closing_balance) }}</span>
                                </template>
                                <span v-else class="text-[#D3D8D0]">—</span>
                            </td>
                            <td class="px-2 py-2 text-right whitespace-nowrap">{{ formatNumber(report.totals.contributed) }}</td>
                            <td class="px-2 py-2 text-right whitespace-nowrap">{{ formatSignedBalance(report.totals.closing_balance) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <p v-else class="rounded-[10px] border border-dashed border-[#D3D8D0] px-4 py-10 text-center text-[15px] text-[#5F6A62]" data-testid="report-empty">
                Belum ada penghuni yang tercatat di tahun ini.
            </p>
        </section>

        <template #footnote><span>Tahun {{ report.year }}</span></template>
    </ReportLayout>
</template>
