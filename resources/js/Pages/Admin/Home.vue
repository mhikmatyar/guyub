<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowDownLeft, ArrowUpRight, CircleAlert, House, Repeat, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import KpiCard from '@/Components/KpiCard.vue';
import NightManager from '@/Components/NightManager.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { tenantUrl } from '@/lib/tenant';
import { formatDate, formatDateDots, formatDayMonth, formatDayShort, formatMonthLong, formatNumber, formatRupiah, formatSignedBalance, formatSignedRupiah, greeting } from '@/lib/format';

// A1 — Dashboard admin (F-08; mockup v2): sapaan + ringkasan satu kalimat, enam kartu angka,
// grafik pemasukan per malam, dan "Perlu perhatian". Angkanya sama dengan beranda bendahara.
const props = defineProps({
    // App\Services\DashboardService::overview()
    overview: {
        type: Object,
        required: true,
    },
    // DashboardService::monthDetails()
    details: {
        type: Object,
        required: true,
    },
    // DashboardService::nightlyIncome(): [{ date, amount, state: paid | none | no_session | future }]
    bars: {
        type: Array,
        required: true,
    },
    // Bulan tertua yang bukunya belum ditutup ("YYYY-MM"), atau null
    closingDue: {
        type: String,
        default: null,
    },
    // Rekap kelompok ronda periode berjalan (F-14): PatrolGroupRecapService::recap(), atau null
    groupRecap: {
        type: Object,
        default: null,
    },
    // Malam ronda: sesi pengganti dan catatan "tidak ada ronda" (F-03, F-04)
    nights: {
        type: Object,
        required: true,
    },
});

const user = computed(() => usePage().props.auth.user);
const reportUrl = tenantUrl(`laporan/kas/${props.overview.month}`);
const groupReportUrl = tenantUrl('laporan/kelompok');
const averagePresent = (group) => (group.attendance.average_tenths / 10).toLocaleString('id-ID', { maximumFractionDigits: 1 });
const cash = computed(() => props.overview.cash);
const arrears = computed(() => props.overview.arrears);
const houses = computed(() => props.overview.houses);
const monthName = computed(() => formatMonthLong(props.overview.month).split(' ')[0]);
const loanTotal = computed(() => props.overview.loans.reduce((sum, loan) => sum + loan.outstanding, 0));

const tonightText = {
    none: 'Sesi malam ini belum dimulai',
    open: 'Sesi malam ini sedang berjalan',
    submitted: 'Sesi malam ini menunggu serah terima',
    confirmed: 'Sesi malam ini sudah selesai',
    no_session: 'Malam ini dicatat tidak ada ronda',
};

/* ---------- Grafik pemasukan per malam ---------- */

const highest = computed(() => Math.max(0, ...props.bars.map((bar) => bar.amount)));

const chart = computed(() =>
    props.bars.map((bar) => {
        const isHighest = bar.amount > 0 && bar.amount === highest.value;

        return {
            ...bar,
            // Tanpa setoran: batang pendek abu-abu; malam yang belum tiba: garis tipis.
            height: bar.amount > 0 ? `${Math.max(8, Math.round((bar.amount / highest.value) * 100))}%` : bar.state === 'future' ? '2%' : '8%',
            color: bar.amount > 0 ? (isHighest ? 'bg-accent' : 'bg-bar opacity-85') : 'bg-bar-none',
            tip: `${formatDayShort(bar.date)}: ${bar.amount > 0 ? formatRupiah(bar.amount) : bar.state === 'no_session' ? 'tidak ada ronda' : bar.state === 'future' ? 'belum tiba' : 'tanpa sesi'}`,
        };
    }),
);

/* ---------- Perlu perhatian ---------- */

const attention = computed(() => {
    const items = [];
    const { waiting, differences, missed } = props.overview.attention;

    for (const session of waiting) {
        items.push({ key: `w${session.id}`, tone: 'bg-accent', title: `${formatDayMonth(session.date)} menunggu dicocokkan`, sub: `${session.group ?? 'Sesi pengganti'} · ${formatRupiah(session.total)}` });
    }

    for (const item of differences) {
        items.push({ key: `d${item.id}`, tone: 'bg-danger', title: `${formatDayMonth(item.date)} selisih ${formatSignedRupiah(item.difference)}`, sub: item.note ?? 'Tanpa keterangan' });
    }

    if (missed.length > 0) {
        items.push({
            key: 'missed',
            tone: 'bg-danger',
            title: `${missed.length} malam belum ada sesi maupun keterangan`,
            sub: missed.slice(0, 4).map((date) => formatDayShort(date)).join(' · ') + (missed.length > 4 ? ' · …' : ''),
        });
    }

    if (props.closingDue) {
        items.push({ key: 'closing', tone: 'bg-accent', title: `Buku ${formatMonthLong(props.closingDue)} belum ditutup`, sub: 'Bendahara menutupnya dari tab Kas.' });
    }

    if (arrears.value.count > 0) {
        items.push({ key: 'arrears', tone: 'bg-muted', title: `${arrears.value.count} rumah menunggak`, sub: `Total ${formatRupiah(arrears.value.total)}` });
    }

    return items;
});

const summarySentence = computed(() => {
    const parts = [tonightText[props.overview.tonight.status]];
    const missed = props.overview.attention.missed.length;

    if (missed > 0) {
        parts.push(`ada ${missed} malam tanpa keterangan`);
    }

    return parts.join(', dan ') + '.';
});
</script>

<template>
    <AdminLayout title="Beranda" :show-title="false">
        <div class="flex flex-col gap-2.5">
            <Eyebrow>{{ formatDateDots(overview.today, true) }}</Eyebrow>
            <p class="text-[32px] leading-[1.1] font-extrabold tracking-[-0.035em] lg:text-[40px]" data-testid="admin-greeting">
                {{ greeting() }}, <span class="text-primary-text">{{ user.name }}</span>
            </p>
            <p class="max-w-[640px] text-base leading-[1.6] text-muted" data-testid="admin-summary">
                <template v-if="overview.isEmpty">Belum ada transaksi. Angka di bawah terisi setelah ronda pertama diserahkan atau kas pertama dicatat.</template>
                <template v-else>
                    <template v-if="cash.month_change > 0">Kas jimpitan naik <b class="text-primary-text">{{ formatRupiah(cash.month_change) }}</b> bulan ini. </template>
                    <template v-else-if="cash.month_change < 0">Kas jimpitan turun <b class="text-danger">{{ formatRupiah(-cash.month_change) }}</b> bulan ini. </template>
                    {{ summarySentence }}
                </template>
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <KpiCard label="Saldo kas" tone="primary" :pill="cash.month_change === 0 ? null : `${cash.month_change > 0 ? '↗' : '↘'} ${formatSignedBalance(cash.month_change)}`">
                <template #icon><Wallet :size="18" aria-hidden="true" /></template>
                <span class="mr-1 align-[1.2em] text-[15px] font-semibold tracking-normal text-muted">Rp</span><span data-testid="kpi-balance">{{ formatNumber(cash.balance) }}</span>
                <template #note>awal bulan <b class="font-mono text-ink">{{ formatNumber(details.opening_balance) }}</b></template>
            </KpiCard>

            <KpiCard :label="`Masuk ${monthName}`" tone="blue" :pill="`${details.income_nights} malam`">
                <template #icon><ArrowDownLeft :size="18" :stroke-width="2.2" aria-hidden="true" /></template>
                <span class="mr-1 align-[1.2em] text-[15px] font-semibold tracking-normal text-muted">Rp</span><span data-testid="kpi-in">{{ formatNumber(cash.in_month) }}</span>
                <template #note>
                    ronda <b class="font-mono text-ink">{{ formatNumber(details.patrol_deposits) }}</b> · langsung <b class="font-mono text-ink">{{ formatNumber(details.direct_deposits) }}</b>
                </template>
            </KpiCard>

            <KpiCard :label="`Keluar ${monthName}`" tone="warn" :pill="`${details.out_count} transaksi`">
                <template #icon><ArrowUpRight :size="18" :stroke-width="2.2" aria-hidden="true" /></template>
                <span class="mr-1 align-[1.2em] text-[15px] font-semibold tracking-normal text-muted">Rp</span><span data-testid="kpi-out">{{ formatNumber(cash.out_month) }}</span>
                <template #note>
                    <template v-if="details.usage.length > 0">
                        <template v-for="(item, index) in details.usage" :key="item.name"><template v-if="index > 0"> · </template>{{ item.name.toLowerCase() }} <b class="font-mono text-ink">{{ item.percent }}%</b></template>
                    </template>
                    <template v-else>belum ada pengeluaran</template>
                </template>
            </KpiCard>

            <KpiCard label="Total tunggakan" tone="danger" :pill="`${arrears.count} rumah`">
                <template #icon><CircleAlert :size="18" :stroke-width="2.2" aria-hidden="true" /></template>
                <span class="mr-1 align-[1.2em] text-[15px] font-semibold tracking-normal text-muted">Rp</span><span data-testid="kpi-arrears">{{ formatNumber(arrears.total) }}</span>
                <template #note>
                    <template v-if="arrears.top.length > 0">terbesar <b class="font-mono text-ink">{{ arrears.top[0].code }} {{ formatSignedBalance(arrears.top[0].balance) }}</b></template>
                    <template v-else>tidak ada yang menunggak</template>
                </template>
            </KpiCard>

            <KpiCard label="Rumah berpenghuni" tone="violet">
                <template #icon><House :size="18" aria-hidden="true" /></template>
                <span data-testid="kpi-houses">{{ houses.occupied }}</span><span class="text-xl font-bold tracking-normal text-muted">/{{ houses.total }}</span>
                <template #note>
                    <template v-if="houses.vacant > 0"><b class="font-mono text-ink">{{ details.vacant_codes.join(', ') }}</b>{{ houses.vacant > details.vacant_codes.length ? ', …' : '' }} · tak dihuni</template>
                    <template v-else>semua rumah berpenghuni</template>
                </template>
            </KpiCard>

            <KpiCard label="Sisa pinjaman" tone="teal" :pill="overview.loans.length > 0 ? `${overview.loans.length} pinjaman` : null">
                <template #icon><Repeat :size="18" aria-hidden="true" /></template>
                <span class="mr-1 align-[1.2em] text-[15px] font-semibold tracking-normal text-muted">Rp</span><span data-testid="kpi-loans">{{ formatNumber(loanTotal) }}</span>
                <template #note>
                    <template v-if="overview.loans.length > 0">ke <b class="text-ink">{{ overview.loans.map((loan) => loan.lender).join(', ') }}</b></template>
                    <template v-else>tidak ada pinjaman berjalan</template>
                </template>
            </KpiCard>
        </div>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]">
            <section class="flex flex-col gap-[18px] rounded-card border border-line bg-surface px-6 py-[22px]" data-testid="income-chart">
                <div class="flex items-end justify-between gap-3 border-b border-line pb-4">
                    <div>
                        <Eyebrow>Pemasukan per malam</Eyebrow>
                        <h2 class="mt-1 text-[19px] font-extrabold tracking-[-0.02em]">{{ formatMonthLong(overview.month) }}</h2>
                    </div>
                    <Link :href="reportUrl" class="-my-3 flex min-h-11 items-center text-sm font-bold text-primary-text" data-testid="chart-report-link">Lihat laporan →</Link>
                </div>

                <div class="flex h-[190px] items-end gap-1 sm:gap-1.5" role="img" :aria-label="`Grafik pemasukan per malam ${formatMonthLong(overview.month)}, tertinggi ${formatRupiah(highest)}`">
                    <div v-for="bar in chart" :key="bar.date" :title="bar.tip" :class="['flex-1 rounded-t-[5px] rounded-b-sm', bar.color]" :style="{ height: bar.height }" data-testid="chart-bar"></div>
                </div>

                <div class="flex flex-wrap justify-between gap-x-4 gap-y-1 font-mono text-xs text-muted">
                    <span>{{ formatDayShort(bars[0].date).split(', ')[1] }}</span>
                    <span class="flex flex-wrap gap-x-4 gap-y-1">
                        <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-bar"></span>setoran</span>
                        <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-bar-none"></span>tanpa setoran</span>
                        <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-accent"></span>tertinggi</span>
                    </span>
                    <span>{{ formatDayShort(bars[bars.length - 1].date).split(', ')[1] }}</span>
                </div>
            </section>

            <div class="flex flex-col gap-4">
                <section class="flex flex-col gap-1 rounded-card border border-line bg-surface px-6 py-[22px]" data-testid="attention">
                    <Eyebrow>Perlu perhatian</Eyebrow>
                    <ul class="mt-2 divide-y divide-line">
                        <li v-for="item in attention" :key="item.key" class="flex items-start gap-3 py-3" data-testid="attention-item">
                            <span :class="['mt-[7px] size-2 shrink-0 rounded-full', item.tone]" aria-hidden="true"></span>
                            <span class="min-w-0">
                                <span class="block text-[15px] leading-snug font-bold">{{ item.title }}</span>
                                <span class="block text-[13px] leading-normal text-muted">{{ item.sub }}</span>
                            </span>
                        </li>
                    </ul>
                    <p v-if="attention.length === 0" class="py-2 text-[15px] text-muted" data-testid="attention-empty">Tidak ada yang perlu ditindaklanjuti.</p>
                </section>

                <NightManager :nights="nights" />
            </div>
        </div>

        <section v-if="groupRecap && groupRecap.groups.length > 0" class="overflow-hidden rounded-card border border-line bg-surface" data-testid="group-recap">
            <div class="flex items-end justify-between gap-3 px-6 py-[18px]">
                <div>
                    <Eyebrow>Rekap kelompok</Eyebrow>
                    <h2 class="mt-1 text-[19px] font-extrabold tracking-[-0.02em]">
                        Periode {{ formatDate(groupRecap.period.starts_on) }} – {{ formatDate(groupRecap.period.ends_on) }}
                    </h2>
                </div>
                <Link :href="groupReportUrl" class="-my-3 flex min-h-11 items-center text-sm font-bold text-primary-text" data-testid="group-recap-link">Lihat rekap →</Link>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-[15px]">
                    <thead>
                        <tr class="bg-surface-2 font-mono text-[11px] tracking-[0.12em] text-muted uppercase">
                            <th class="px-6 py-2.5 text-left font-medium">Kelompok</th>
                            <th class="px-3 py-2.5 text-right font-medium">Sesi</th>
                            <th class="px-3 py-2.5 text-right font-medium">Terkumpul</th>
                            <th class="px-3 py-2.5 text-right font-medium">Hadir / sesi</th>
                            <th class="px-6 py-2.5 text-right font-medium">Selisih</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="group in groupRecap.groups" :key="group.id" data-testid="group-recap-row">
                            <td class="px-6 py-3"><span class="font-bold">{{ group.name }}</span> <span class="text-[13px] text-muted">· {{ group.weekday }}</span></td>
                            <td class="px-3 py-3 text-right">{{ group.sessions }}</td>
                            <td class="px-3 py-3 text-right">{{ formatNumber(group.recorded) }}</td>
                            <td class="px-3 py-3 text-right">{{ averagePresent(group) }} <span class="text-[13px] text-muted">dari {{ group.members_count }}</span></td>
                            <td :class="['px-6 py-3 text-right', group.differences.count > 0 ? 'font-bold text-danger' : 'text-muted']">
                                <template v-if="group.differences.count > 0">{{ group.differences.count }}× · {{ formatSignedBalance(group.differences.total) }}</template>
                                <template v-else>—</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AdminLayout>
</template>
