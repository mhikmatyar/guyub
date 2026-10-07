<script setup>
import { router } from '@inertiajs/vue3';
import { ChevronDown } from 'lucide-vue-next';
import { computed } from 'vue';
import ReportTabs from '@/Components/ReportTabs.vue';
import ReportLayout from '@/Layouts/ReportLayout.vue';
import { formatDateLong, formatMonthLong, formatNumber, formatRupiah } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Rekap penggunaan dana (F-17): nominal dan persentase per kategori untuk satu bulan atau
// rentang bulan, rincian per bulan, dan catatan kebijakan yang berlaku.
const props = defineProps({
    // App\Services\ReportService::fundUsage()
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

const base = tenantUrl('laporan/penggunaan-dana');
const isRange = computed(() => props.report.from !== props.report.to);
const period = computed(() => (isRange.value ? `${formatMonthLong(props.report.from)} – ${formatMonthLong(props.report.to)}` : formatMonthLong(props.report.from)));

function change(key, event) {
    router.get(base, { dari: props.report.from, sampai: props.report.to, [key]: event.target.value }, { preserveScroll: true });
}

const selectClass = 'relative flex h-11 items-center gap-1 rounded-xl border border-line-strong bg-surface px-3 text-sm font-bold';
</script>

<template>
    <ReportLayout :title="`Penggunaan dana ${period}`" heading="Rekap Penggunaan Dana" :period="`${period} · sampai ${formatDateLong(report.through).split(', ')[1]}`" :back-url="backUrl">
        <template #tools>
            <label :class="selectClass">
                <span class="font-medium text-muted">Dari</span> {{ formatMonthLong(report.from) }}
                <ChevronDown :size="14" :stroke-width="2.4" aria-hidden="true" />
                <select :value="report.from" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Dari bulan" data-testid="usage-from" @change="change('dari', $event)">
                    <option v-for="option in months" :key="option" :value="option">{{ formatMonthLong(option) }}</option>
                </select>
            </label>
            <label :class="selectClass">
                <span class="font-medium text-muted">sampai</span> {{ formatMonthLong(report.to) }}
                <ChevronDown :size="14" :stroke-width="2.4" aria-hidden="true" />
                <select :value="report.to" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Sampai bulan" data-testid="usage-to" @change="change('sampai', $event)">
                    <option v-for="option in months" :key="option" :value="option">{{ formatMonthLong(option) }}</option>
                </select>
            </label>
        </template>

        <template #tabs><ReportTabs current="dana" :month="report.to" /></template>

        <section v-if="report.items.length > 0" class="flex flex-col gap-3" data-testid="usage-items">
            <div v-for="item in report.items" :key="item.name" class="flex flex-col gap-1.5" data-testid="usage-item">
                <div class="flex items-baseline justify-between gap-3 text-[15px]">
                    <span class="font-bold">{{ item.name }}</span>
                    <span class="shrink-0"><b>{{ formatRupiah(item.amount) }}</b> · <b>{{ item.percent }}%</b></span>
                </div>
                <div class="h-2 rounded-full bg-[#F0F2EE]"><div class="h-full rounded-full bg-[#2F8F5B]" :style="{ width: `${item.percent}%` }"></div></div>
                <p v-if="item.loan_repayments > 0" class="text-xs text-[#5F6A62]">
                    termasuk cicilan pinjaman {{ formatRupiah(item.loan_repayments) }}<template v-if="item.expenses > 0"> · pengeluaran langsung {{ formatRupiah(item.expenses) }}</template>
                </p>
            </div>

            <p class="flex justify-between gap-3 border-t border-dashed border-[#D3D8D0] pt-3 text-[15px] font-extrabold">
                <span>Total dana terpakai</span><span data-testid="usage-total">{{ formatRupiah(report.total) }} · 100%</span>
            </p>
            <p class="text-sm text-[#5F6A62]">Pemasukan jimpitan warga pada rentang yang sama: <b class="text-[#131A15]">{{ formatRupiah(report.jimpitan_income) }}</b>.</p>
        </section>

        <p v-else class="rounded-[10px] border border-dashed border-[#D3D8D0] px-4 py-10 text-center text-[15px] text-[#5F6A62]" data-testid="report-empty">
            Belum ada dana yang dipakai pada rentang ini.
        </p>

        <div v-if="isRange && report.items.length > 0" class="overflow-x-auto rounded-[10px] border border-[#E4E7E1]">
            <table class="w-full min-w-[520px] border-collapse text-[12px] sm:text-[13px]" data-testid="usage-months">
                <thead>
                    <tr class="bg-[#1F5C3F] text-white">
                        <th scope="col" class="px-3 py-2.5 text-left font-bold">Bulan</th>
                        <th v-for="item in report.items" :key="item.name" scope="col" class="px-3 py-2.5 text-right font-bold">{{ item.name }}</th>
                        <th scope="col" class="px-3 py-2.5 text-right font-bold">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="month in report.months" :key="month.month" class="border-b border-[#E4E7E1] last:border-b-0" data-testid="usage-month-row">
                        <th scope="row" class="px-3 py-2 text-left font-bold whitespace-nowrap">{{ formatMonthLong(month.month) }}</th>
                        <td v-for="(amount, index) in month.amounts" :key="index" class="px-3 py-2 text-right">{{ formatNumber(amount) }}</td>
                        <td class="px-3 py-2 text-right font-bold">{{ formatNumber(month.total) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <section class="flex flex-col gap-2 rounded-[10px] border border-[#E4E7E1] px-[18px] py-4 text-sm" data-testid="usage-policy">
            <h2 class="mb-0.5 font-mono text-[11px] tracking-[0.18em] text-[#5F6A62] uppercase">Catatan kebijakan</h2>
            <p v-for="note in report.policy_notes" :key="note.effective_from + note.body" :class="['leading-normal', note.current ? '' : 'text-[#5F6A62]']" data-testid="policy-note">
                {{ note.body }}
                <span class="block text-xs text-[#5F6A62]">Berlaku sejak {{ formatDateLong(note.effective_from).split(', ')[1] }}<template v-if="!note.current"> · sudah diganti</template></span>
            </p>
            <p v-if="report.policy_notes.length === 0" class="text-[#5F6A62]">Belum ada catatan kebijakan yang berlaku pada rentang ini.</p>
        </section>

        <p class="text-xs leading-normal text-[#5F6A62]">
            Penggunaan dana dibaca dari kategori pengeluaran; tidak ada bagian pemasukan yang dipotong otomatis. Cicilan pinjaman dihitung ke kategori keperluan
            pinjamannya (mis. pinjaman gapura = pembangunan fasum). Uang pinjaman yang masuk kas bukan penggunaan dana.
        </p>

        <template #footnote><span>{{ period }}</span></template>
    </ReportLayout>
</template>
