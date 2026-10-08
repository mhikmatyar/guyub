<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { CircleAlert, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppCard from '@/Components/AppCard.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import LoanBalanceCard from '@/Components/LoanBalanceCard.vue';
import LogoutButton from '@/Components/LogoutButton.vue';
import MoneyBig from '@/Components/MoneyBig.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';
import { formatDateDots, formatDayMonth, formatMonthLong, formatRupiah, formatSignedBalance, formatSignedRupiah, greeting } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// B1 — Beranda bendahara (F-08): saldo kas, sesi malam ini, yang perlu perhatian
// (selisih, malam terlewat), tunggakan terbesar, dan sisa pinjaman.
const props = defineProps({
    // Lihat App\Services\DashboardService::overview()
    overview: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);

const depositsUrl = tenantUrl('bendahara/setoran');
const residentsUrl = tenantUrl('bendahara/warga');
const sessionUrl = (id) => `${depositsUrl}/${id}`;

const cash = computed(() => props.overview.cash);
const tonight = computed(() => props.overview.tonight);
const attention = computed(() => props.overview.attention);
const arrears = computed(() => props.overview.arrears);

const badges = {
    none: { label: 'Belum mulai', tone: 'neutral' },
    open: { label: 'Berjalan', tone: 'warning' },
    submitted: { label: 'Menunggu serah terima', tone: 'warning' },
    confirmed: { label: 'Selesai', tone: 'success' },
    no_session: { label: 'Tidak ada ronda', tone: 'neutral' },
};

// Sesi lain (bukan malam ini) yang masih menunggu dicocokkan.
const otherWaiting = computed(() => attention.value.waiting.filter((session) => session.id !== tonight.value.session_id));
</script>

<template>
    <TreasurerLayout title="Beranda">
        <div class="flex items-start justify-between gap-3 px-1 pb-1">
            <div>
                <Eyebrow>{{ formatDateDots(overview.today) }}</Eyebrow>
                <h1 class="mt-1 text-[26px] leading-[1.2] font-extrabold tracking-[-0.03em]">
                    {{ greeting() }},<br />
                    <span class="text-primary-text">{{ user.name }}</span>
                </h1>
            </div>
            <ThemeToggle />
        </div>

        <p v-if="overview.isEmpty" class="rounded-card border border-dashed border-line-strong px-4 py-5 text-center text-[15px] leading-normal text-muted" data-testid="home-empty">
            Belum ada transaksi. Angka di bawah akan terisi setelah ronda pertama diserahkan atau kas pertama dicatat.
        </p>

        <AppCard class="!p-[18px]" data-testid="cash-card">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span class="grid size-9 place-items-center rounded-[11px] bg-primary-soft text-primary-text"><Wallet :size="18" aria-hidden="true" /></span>
                    <span class="text-[15px] font-semibold text-muted">Saldo kas jimpitan</span>
                </div>
                <span
                    v-if="cash.month_change !== 0"
                    :class="['rounded-full px-2 py-[3px] font-mono text-xs font-semibold', cash.month_change > 0 ? 'bg-primary-soft text-primary-text' : 'bg-danger-soft text-danger']"
                    :title="`Perubahan saldo sepanjang ${formatMonthLong(overview.month)}`"
                    data-testid="cash-change"
                >
                    {{ cash.month_change > 0 ? '↗' : '↘' }} {{ formatSignedBalance(cash.month_change) }}
                </span>
            </div>
            <p class="mt-3" data-testid="cash-balance"><MoneyBig :amount="cash.balance" :size="40" /></p>
            <dl class="mt-3.5 grid grid-cols-2 border-t border-dashed border-line-strong pt-3 text-[13px] text-muted">
                <div>
                    <dt>Masuk hari ini</dt>
                    <dd class="mt-0.5 text-base font-extrabold text-ink" data-testid="in-today">{{ formatRupiah(cash.in_today) }}</dd>
                </div>
                <div>
                    <dt>Masuk {{ formatMonthLong(overview.month).split(' ')[0] }}</dt>
                    <dd class="mt-0.5 text-base font-extrabold text-ink" data-testid="in-month">{{ formatRupiah(cash.in_month) }}</dd>
                </div>
            </dl>
        </AppCard>

        <AppCard class="flex flex-col gap-3 !p-[18px]" data-testid="tonight-card">
            <div class="flex items-center justify-between gap-2">
                <Eyebrow>Sesi malam ini</Eyebrow>
                <AppBadge :tone="badges[tonight.status].tone" data-testid="tonight-status">{{ badges[tonight.status].label }}</AppBadge>
            </div>

            <div v-if="tonight.status === 'no_session'" class="text-[15px] leading-normal text-muted">{{ formatDayMonth(tonight.date) }} · {{ tonight.reason }}</div>
            <div v-else class="flex items-baseline justify-between gap-3">
                <span class="text-base font-bold">
                    {{ tonight.group ?? 'Tidak ada jadwal' }}
                    <span v-if="tonight.status !== 'none'" class="font-medium text-muted">· {{ tonight.checked }}/{{ tonight.houses }}</span>
                </span>
                <span v-if="tonight.status !== 'none'" class="text-[22px] font-extrabold" data-testid="tonight-total">{{ formatRupiah(tonight.total) }}</span>
            </div>

            <Link
                v-if="tonight.status === 'submitted'"
                :href="sessionUrl(tonight.session_id)"
                class="grid min-h-[54px] place-items-center rounded-tile bg-accent px-5 text-[17px] font-extrabold text-on-accent"
                data-testid="tonight-reconcile"
            >
                Cocokkan ›
            </Link>
            <Link
                v-else-if="tonight.status === 'none'"
                :href="depositsUrl"
                class="grid min-h-12 place-items-center rounded-input border border-line-strong bg-surface px-4 text-base font-bold"
                data-testid="tonight-manage"
            >
                Sesi pengganti / tidak ada ronda ›
            </Link>
            <Link v-else-if="tonight.session_id" :href="sessionUrl(tonight.session_id)" class="-my-3 flex min-h-11 items-center text-sm font-bold text-primary-text" data-testid="tonight-open">Lihat catatan malam ini ›</Link>
        </AppCard>

        <Link
            v-for="session in otherWaiting"
            :key="`w${session.id}`"
            :href="sessionUrl(session.id)"
            class="flex items-center justify-between gap-3 rounded-card border border-warn-line bg-warn-soft px-4 py-3.5"
            data-testid="waiting-alert"
        >
            <span class="text-sm leading-[1.45] font-semibold text-warn">{{ formatDayMonth(session.date) }} menunggu dicocokkan · {{ formatRupiah(session.total) }}</span>
            <span class="shrink-0 text-sm font-extrabold text-warn">Cocokkan ›</span>
        </Link>

        <Link
            v-for="item in attention.differences"
            :key="`d${item.id}`"
            :href="sessionUrl(item.id)"
            class="flex items-center justify-between gap-3 rounded-card bg-danger-soft px-4 py-3.5"
            data-testid="difference-alert"
        >
            <span class="flex items-start gap-2.5">
                <CircleAlert :size="18" :stroke-width="2.2" class="mt-0.5 shrink-0 text-danger" aria-hidden="true" />
                <span class="text-sm leading-[1.45] font-semibold text-danger">{{ formatDayMonth(item.date) }} selisih {{ formatSignedRupiah(item.difference) }}</span>
            </span>
            <span class="shrink-0 text-sm font-extrabold text-danger">Lihat ›</span>
        </Link>

        <Link
            v-for="date in attention.missed.slice(0, 3)"
            :key="`m${date}`"
            :href="depositsUrl"
            class="flex items-center justify-between gap-3 rounded-card bg-danger-soft px-4 py-3.5"
            data-testid="missed-alert"
        >
            <span class="flex items-start gap-2.5">
                <CircleAlert :size="18" :stroke-width="2.2" class="mt-0.5 shrink-0 text-danger" aria-hidden="true" />
                <span class="text-sm leading-[1.45] font-semibold text-danger">{{ formatDayMonth(date) }} belum ada sesi maupun keterangan</span>
            </span>
            <span class="shrink-0 text-sm font-extrabold text-danger">Catat ›</span>
        </Link>
        <Link v-if="attention.missed.length > 3" :href="depositsUrl" class="min-h-11 text-center text-sm leading-[44px] font-bold text-danger" data-testid="missed-more">
            {{ attention.missed.length - 3 }} malam lain belum ada keterangan ›
        </Link>

        <AppCard class="!px-[18px] !py-1.5" data-testid="arrears-card">
            <div class="flex items-center justify-between gap-3 pt-3 pb-2">
                <span class="text-base font-extrabold">Tunggakan terbesar</span>
                <Link v-if="arrears.count > 0" :href="residentsUrl" :data="{ status: 'arrears' }" class="-my-3 flex min-h-11 items-center text-sm font-bold text-primary-text" data-testid="arrears-link">{{ arrears.count }} rumah ›</Link>
            </div>
            <ul>
                <li v-for="row in arrears.top" :key="row.house_id" class="border-t border-line" data-testid="arrears-row">
                    <Link :href="`${residentsUrl}/${row.house_id}`" class="flex items-center justify-between gap-3 py-[11px]">
                        <span class="min-w-0 truncate text-[15px]">
                            <b>{{ row.code }}</b> <span class="text-muted">· {{ row.resident }}</span>
                        </span>
                        <span class="shrink-0 font-mono text-sm font-semibold text-danger">{{ formatSignedBalance(row.balance) }}</span>
                    </Link>
                </li>
            </ul>
            <p v-if="arrears.count === 0" class="border-t border-line py-3 text-[15px] text-muted" data-testid="arrears-empty">Tidak ada rumah yang menunggak.</p>
        </AppCard>

        <LoanBalanceCard :loans="overview.loans" />

        <LogoutButton />
    </TreasurerLayout>
</template>
