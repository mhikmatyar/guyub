<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';
import { computed } from 'vue';
import AppCard from '@/Components/AppCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import MoneyBig from '@/Components/MoneyBig.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { formatDate, formatDateLong, formatMonthLong, formatNumber, formatRupiah } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// W1 — Info kas untuk warga (F-12): tanpa login, hanya total kas perumahan.
// Tidak pernah memuat nama penghuni, saldo, atau tunggakan per rumah.
const props = defineProps({
    // Bulan yang boleh dilihat: bulan berjalan dan bulan yang sudah tutup buku ("YYYY-MM", terbaru dulu).
    months: {
        type: Array,
        required: true,
    },
    // Lihat App\Services\PublicInfoService::overview(); null bila pembukuan belum dimulai.
    overview: {
        type: Object,
        default: null,
    },
    // { date, group, total, houses_paid, houses_empty, status } atau null
    lastDaily: {
        type: Object,
        default: null,
    },
});

const tenant = computed(() => usePage().props.tenant);
const base = tenantUrl('info');

const status = computed(() => {
    if (!props.overview) {
        return '';
    }

    if (!props.overview.closing.closed) {
        return props.overview.is_current ? 'bulan berjalan' : 'belum tutup buku';
    }

    return props.overview.closing.revised ? 'tutup buku · direvisi' : 'tutup buku';
});

const tiles = computed(() => [
    { key: 'in', label: 'Pemasukan', value: formatRupiah(props.overview.summary.in), tone: 'text-primary-text' },
    { key: 'out', label: 'Pengeluaran', value: formatRupiah(props.overview.summary.out), tone: 'text-danger' },
    { key: 'loan', label: 'Bayar pinjaman', value: formatRupiah(props.overview.loan_repayments), note: 'termasuk pengeluaran' },
    {
        key: 'nights',
        label: 'Malam ada setoran',
        value: `${props.overview.income_nights.with}`,
        note: `dari ${props.overview.income_nights.of} malam`,
    },
]);
</script>

<template>
    <Head :title="`Info kas ${tenant.name}`" />

    <div class="min-h-dvh bg-bg text-ink">
        <main class="mx-auto flex w-full max-w-[480px] flex-col gap-4 px-4 pt-5 pb-10">
            <header class="flex items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <img v-if="tenant.logo_url" :src="tenant.logo_url" :alt="`Logo ${tenant.name}`" class="size-11 shrink-0 rounded-xl object-contain" />
                    <div class="min-w-0">
                        <h1 class="truncate text-lg leading-tight font-extrabold tracking-[-0.02em]" data-testid="info-tenant">{{ tenant.name }}</h1>
                        <p class="text-sm text-muted">info kas jimpitan</p>
                    </div>
                </div>
                <ThemeToggle />
            </header>

            <EmptyState
                v-if="!overview"
                message="Belum ada info kas"
                description="Pembukuan kas jimpitan belum dimulai. Silakan buka lagi nanti."
                data-testid="info-empty"
            />

            <template v-else>
                <div class="flex flex-col gap-2">
                    <Eyebrow data-testid="info-period">{{ formatMonthLong(overview.month) }} · {{ status }}</Eyebrow>

                    <nav v-if="months.length > 1" class="-mx-4 flex gap-1.5 overflow-x-auto px-4 pb-1" aria-label="Pilih bulan" data-testid="info-months">
                        <Link
                            v-for="month in months"
                            :key="month"
                            :href="`${base}/${month}`"
                            :aria-current="month === overview.month ? 'page' : undefined"
                            :class="[
                                'flex h-11 shrink-0 items-center rounded-full border px-4 text-sm font-bold whitespace-nowrap',
                                month === overview.month ? 'border-ink bg-ink text-bg' : 'border-line-strong bg-surface text-ink',
                            ]"
                            data-testid="info-month"
                        >
                            {{ formatMonthLong(month) }}
                        </Link>
                    </nav>
                </div>

                <AppCard data-testid="info-balance">
                    <Eyebrow size="sm">{{ overview.is_current ? 'Saldo kas saat ini' : 'Saldo kas akhir bulan' }}</Eyebrow>
                    <div class="mt-1.5"><MoneyBig :amount="overview.summary.closing" :size="44" /></div>
                    <p class="mt-2 text-sm text-muted">Saldo awal bulan {{ formatRupiah(overview.summary.opening) }}</p>
                </AppCard>

                <div class="grid grid-cols-2 gap-3">
                    <AppCard v-for="tile in tiles" :key="tile.key" :data-testid="`info-${tile.key}`">
                        <p class="text-sm text-muted">{{ tile.label }}</p>
                        <p :class="['mt-1 text-xl leading-tight font-extrabold tracking-[-0.02em]', tile.tone]">{{ tile.value }}</p>
                        <p v-if="tile.note" class="mt-0.5 text-xs text-muted">{{ tile.note }}</p>
                    </AppCard>
                </div>

                <AppCard data-testid="info-usage">
                    <Eyebrow size="sm">Dipakai untuk apa</Eyebrow>

                    <ul v-if="overview.usage.length > 0" class="mt-3 flex flex-col gap-3.5">
                        <li v-for="item in overview.usage" :key="item.name" data-testid="info-usage-item">
                            <div class="flex items-baseline justify-between gap-3">
                                <span class="min-w-0 text-[15px] font-bold">{{ item.name }}</span>
                                <span class="shrink-0 font-mono text-sm">{{ formatNumber(item.amount) }} · {{ item.percent }}%</span>
                            </div>
                            <div class="mt-1.5 h-2.5 overflow-hidden rounded-full bg-surface-2" role="presentation">
                                <div class="h-full rounded-full bg-primary" :style="{ width: `${Math.max(item.percent, 2)}%` }" />
                            </div>
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-[15px] text-muted">Belum ada pengeluaran bulan ini.</p>

                    <p
                        v-for="note in overview.policy_notes"
                        :key="note"
                        class="mt-3.5 border-t border-dashed border-line-strong pt-3 text-sm leading-normal text-muted"
                        data-testid="info-policy"
                    >
                        Kebijakan: {{ note }}
                    </p>
                </AppCard>

                <AppCard v-if="overview.loans.length > 0" data-testid="info-loans">
                    <Eyebrow size="sm">Sisa pinjaman</Eyebrow>
                    <ul class="mt-2 flex flex-col gap-2.5">
                        <li v-for="loan in overview.loans" :key="`${loan.lender}-${loan.purpose}`" class="flex items-baseline justify-between gap-3">
                            <span class="min-w-0">
                                <span class="block text-[15px] font-bold">ke {{ loan.lender }}</span>
                                <span class="block text-sm text-muted">untuk {{ loan.purpose }}</span>
                            </span>
                            <span class="shrink-0 text-lg font-extrabold text-warn">{{ formatRupiah(loan.outstanding) }}</span>
                        </li>
                    </ul>
                </AppCard>
                <p v-else class="px-1 text-sm text-muted" data-testid="info-no-loans">Kas jimpitan tidak punya pinjaman.</p>

                <AppCard data-testid="info-daily">
                    <Eyebrow size="sm">Laporan harian terakhir</Eyebrow>
                    <template v-if="lastDaily">
                        <p class="mt-2 text-[15px] font-bold">{{ formatDateLong(lastDaily.date) }} · {{ lastDaily.group }}</p>
                        <p class="mt-1 text-2xl leading-tight font-extrabold tracking-[-0.02em]">{{ formatRupiah(lastDaily.total) }}</p>
                        <p class="mt-1 text-sm text-muted">
                            {{ lastDaily.houses_paid }} rumah setor · {{ lastDaily.houses_empty }} wadah kosong · {{ lastDaily.status }}
                        </p>
                    </template>
                    <p v-else class="mt-2 text-[15px] text-muted">Belum ada laporan ronda.</p>
                </AppCard>

                <!-- Tautan biasa (bukan Inertia): browser langsung mengunduh berkasnya. -->
                <a
                    :href="`${base}/${overview.month}/pdf`"
                    class="flex h-14 items-center justify-center gap-2 rounded-input border-2 border-line-strong bg-surface text-base font-bold"
                    data-testid="info-pdf"
                >
                    <Download :size="18" aria-hidden="true" />
                    Unduh Laporan {{ formatMonthLong(overview.month) }} (PDF)
                </a>

                <p v-if="overview.closing.closed" class="px-1 text-center text-xs text-muted">Tutup buku {{ formatDate(overview.closing.closed_at) }}</p>
            </template>

            <p class="px-1 text-center text-sm text-muted" data-testid="info-footer">Hanya total kas. Data per rumah tidak ditampilkan.</p>
        </main>
    </div>
</template>
