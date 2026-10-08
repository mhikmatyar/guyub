<script setup>
import { router } from '@inertiajs/vue3';
import { ChevronDown } from 'lucide-vue-next';
import ReportTabs from '@/Components/ReportTabs.vue';
import ReportLayout from '@/Layouts/ReportLayout.vue';
import { formatDate, formatNumber, formatSignedBalance } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Rekap aktivitas per kelompok ronda (F-14): jumlah sesi, total terkumpul, kehadiran anggota, selisih.
const props = defineProps({
    // App\Services\PatrolGroupRecapService::recap(); null bila belum ada periode jadwal.
    report: {
        type: Object,
        default: null,
    },
    // [{ id, starts_on, ends_on, is_active }], terbaru dulu
    periods: {
        type: Array,
        required: true,
    },
    // Bulan untuk tab laporan lain ("YYYY-MM")
    month: {
        type: String,
        required: true,
    },
    backUrl: {
        type: String,
        required: true,
    },
});

const base = tenantUrl('laporan/kelompok');
const periodLabel = (period) => `${formatDate(period.starts_on)} – ${formatDate(period.ends_on)}`;
const columns = 'grid grid-cols-[minmax(0,1fr)_34px_70px_52px_62px] gap-1.5 sm:grid-cols-[minmax(0,1fr)_56px_100px_100px_92px_110px] sm:gap-2';
const average = (group) => (group.attendance.average_tenths / 10).toLocaleString('id-ID', { maximumFractionDigits: 1 });

function choose(event) {
    router.get(base, { periode: event.target.value }, { preserveScroll: true });
}
</script>

<template>
    <ReportLayout
        title="Rekap kelompok ronda"
        heading="Rekap Kelompok Ronda"
        :period="report ? `Periode ${periodLabel(report.period)}${report.period.is_active ? ' · berjalan' : ''}` : null"
        :back-url="backUrl"
    >
        <template v-if="report && periods.length > 1" #tools>
            <label class="relative flex h-11 items-center gap-1 rounded-xl border border-line-strong bg-surface px-3 text-sm font-bold">
                {{ periodLabel(report.period) }}
                <ChevronDown :size="14" :stroke-width="2.4" aria-hidden="true" />
                <select :value="report.period.id" aria-label="Pilih periode jadwal" class="absolute inset-0 cursor-pointer opacity-0" data-testid="period-select" @change="choose">
                    <option v-for="period in periods" :key="period.id" :value="period.id">{{ periodLabel(period) }}{{ period.is_active ? ' (berjalan)' : '' }}</option>
                </select>
            </label>
        </template>
        <template #tabs><ReportTabs current="kelompok" :month="month" /></template>

        <template v-if="report && report.groups.length > 0">
            <div class="overflow-hidden rounded-[10px] border border-[#E4E7E1] text-[12px] sm:text-[13px]" role="table" aria-label="Rekap kelompok ronda" data-testid="group-table">
                <div :class="[columns, 'bg-[#1F5C3F] px-2.5 py-2.5 leading-tight font-bold text-white sm:px-3.5']" role="row">
                    <span role="columnheader">Kelompok</span>
                    <span class="text-right" role="columnheader">Sesi</span>
                    <span class="text-right" role="columnheader">Terkumpul</span>
                    <span class="hidden text-right sm:block" role="columnheader">Diterima</span>
                    <span class="text-right" role="columnheader" title="Rata-rata petugas hadir tiap sesi">Hadir</span>
                    <span class="text-right" role="columnheader">Selisih</span>
                </div>

                <div v-for="group in report.groups" :key="group.id" :class="[columns, 'border-b border-[#E4E7E1] px-2.5 py-2.5 sm:px-3.5']" role="row" data-testid="group-row">
                    <span class="min-w-0" role="cell">
                        <span class="block font-bold">{{ group.name }}</span>
                        <span class="block text-[11px] text-[#5F6A62]">{{ group.weekday }} · {{ group.members_count }} anggota</span>
                    </span>
                    <span class="text-right" role="cell">{{ group.sessions }}</span>
                    <span class="text-right" role="cell">{{ formatNumber(group.recorded) }}</span>
                    <span class="hidden text-right sm:block" role="cell">{{ formatNumber(group.received) }}</span>
                    <span class="text-right" role="cell">
                        {{ average(group) }}
                        <span class="block text-[11px] text-[#5F6A62]">{{ group.attendance.percent }}%</span>
                    </span>
                    <span :class="['text-right', group.differences.count > 0 ? 'font-bold text-[#B42318]' : 'text-[#5F6A62]']" role="cell">
                        <template v-if="group.differences.count > 0">
                            {{ group.differences.count }}×
                            <span class="block text-[11px]">{{ formatSignedBalance(group.differences.total) }}</span>
                        </template>
                        <template v-else>—</template>
                    </span>
                    <!-- Kehadiran tiap anggota: selebar tabel supaya nama tidak terpotong-potong. -->
                    <span v-if="group.members.length > 0" class="col-span-full text-[11px] leading-relaxed break-words text-[#5F6A62]" data-testid="group-members">
                        <template v-for="(member, index) in group.members" :key="`${member.name}-${index}`">
                            <span :class="['whitespace-nowrap', member.removed ? 'italic' : '']">{{ member.name }} {{ member.present }}/{{ group.sessions }}</span
                            >{{ index < group.members.length - 1 ? ' · ' : '' }}
                        </template>
                    </span>
                </div>

                <div :class="[columns, 'bg-[#F4F5F2] px-2.5 py-2.5 font-extrabold sm:px-3.5']" role="row" data-testid="group-total">
                    <span role="cell">Total</span>
                    <span class="text-right" role="cell">{{ report.totals.sessions }}</span>
                    <span class="text-right" role="cell">{{ formatNumber(report.totals.recorded) }}</span>
                    <span class="hidden text-right sm:block" role="cell">{{ formatNumber(report.totals.received) }}</span>
                    <span role="cell"></span>
                    <span :class="['text-right', report.totals.difference_count > 0 ? 'text-[#B42318]' : '']" role="cell">
                        <template v-if="report.totals.difference_count > 0">
                            {{ report.totals.difference_count }}×
                            <span class="block text-[11px]">{{ formatSignedBalance(report.totals.difference_total) }}</span>
                        </template>
                        <template v-else>—</template>
                    </span>
                </div>
            </div>

            <p class="text-xs leading-normal text-[#5F6A62]">
                "Terkumpul" = total yang dicatat petugas; "Diterima" = uang yang dihitung bendahara. "Hadir" = rata-rata petugas yang hadir tiap sesi dan
                persentasenya dari jumlah anggota. Angka di samping nama = berapa kali hadir dari jumlah sesi kelompoknya. "Selisih" = berapa sesi yang
                uangnya tidak cocok, dan jumlah selisihnya.
            </p>
        </template>

        <p v-else class="rounded-[10px] border border-dashed border-[#D3D8D0] px-4 py-10 text-center text-[15px] text-[#5F6A62]" data-testid="report-empty">
            {{ report ? 'Belum ada kelompok ronda di periode ini.' : 'Belum ada periode jadwal ronda.' }}
        </p>

        <template v-if="report" #footnote><span>{{ periodLabel(report.period) }}</span></template>
    </ReportLayout>
</template>
