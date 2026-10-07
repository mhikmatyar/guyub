<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { ChevronDown, ChevronRight, Lock } from 'lucide-vue-next';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import CorrectionSheet from '@/Components/CorrectionSheet.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import LoanBalanceCard from '@/Components/LoanBalanceCard.vue';
import MoneyBig from '@/Components/MoneyBig.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';
import { formatDateLong, formatDayShort, formatMonthLong, formatNumber, formatRupiah, formatSignedBalance } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// B4 — Kas (F-16): saldo dan transaksi satu bulan, penggunaan dana, dan tombol "Catat Pengeluaran".
const props = defineProps({
    // "YYYY-MM"
    month: {
        type: String,
        required: true,
    },
    months: {
        type: Array,
        required: true,
    },
    // Bulan sudah tutup buku
    closed: {
        type: Boolean,
        default: false,
    },
    // Bulan tertutup yang datanya dikoreksi sesudahnya
    revised: {
        type: Boolean,
        default: false,
    },
    maxAmount: {
        type: Number,
        default: 1000000000,
    },
    maxReason: {
        type: Number,
        default: 255,
    },
    // Tutup buku bulan ini: { month, state: running | waiting | blocked | ready | closed, message,
    //   blockers: [{ date, reason, session_id }], closed_at, closed_by, revised_at }
    closing: {
        type: Object,
        required: true,
    },
    // { opening, in, out, closing }
    summary: {
        type: Object,
        required: true,
    },
    // [{ key, date, title, amount (+ masuk / − keluar / null = malam tanpa uang), receipt_url, night }]
    // night: null = transaksi; string = alasan "tidak ada ronda"; false = malam terlewat tanpa keterangan
    entries: {
        type: Array,
        required: true,
    },
    // [{ name, amount, percent }]
    usage: {
        type: Array,
        required: true,
    },
    // Pinjaman antar kas yang belum lunas: [{ id, lender, purpose, principal, outstanding }]
    loans: {
        type: Array,
        default: () => [],
    },
});

const cashUrl = tenantUrl('bendahara/kas');
const expenseUrl = tenantUrl('bendahara/kas/pengeluaran');
const loansUrl = tenantUrl('bendahara/kas/pinjaman');
const reportUrl = tenantUrl(`laporan/kas/${props.month}`);

/* ---------- Tutup buku (F-19) ---------- */

const closeForm = useForm({ month: props.month });
const depositsUrl = tenantUrl('bendahara/setoran');
const blockerUrl = (blocker) => (blocker.session_id ? `${depositsUrl}/${blocker.session_id}` : depositsUrl);

function closeBook() {
    const label = formatMonthLong(props.month);
    const message = `Tutup buku ${label} dengan saldo akhir ${formatRupiah(props.summary.closing)}?\n\nSetelah ditutup, transaksi bertanggal ${label} tidak bisa ditambah lagi. Perubahan hanya lewat koreksi dengan alasan.`;

    if (!window.confirm(message)) {
        return;
    }

    closeForm.month = props.month;
    closeForm.post(tenantUrl('bendahara/kas/tutup-buku'), { preserveScroll: true });
}

/* ---------- Koreksi pengeluaran (F-10) ---------- */

const correctionOpen = ref(false);
const correctionTarget = ref(null);

function correctExpense(entry) {
    correctionTarget.value = {
        url: tenantUrl(`bendahara/koreksi/pengeluaran/${entry.expense.id}`),
        title: 'Koreksi pengeluaran',
        subtitle: `${entry.title}, ${formatDayShort(entry.date)}.`,
        amount: entry.expense.amount,
        allowZero: false,
    };
    correctionOpen.value = true;
}

function changeMonth(event) {
    router.get(cashUrl, { bulan: event.target.value }, { preserveScroll: false });
}
</script>

<template>
    <TreasurerLayout title="Kas">
        <div class="flex items-end justify-between gap-3 px-1">
            <div>
                <Eyebrow>{{ formatMonthLong(month) }}</Eyebrow>
                <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]">Kas</h1>
            </div>

            <label class="relative flex h-11 shrink-0 items-center gap-1 rounded-xl border border-line-strong bg-surface px-3 text-[13px] font-bold">
                Ganti bulan
                <ChevronDown :size="14" :stroke-width="2.4" aria-hidden="true" />
                <select :value="month" class="absolute inset-0 cursor-pointer opacity-0" aria-label="Ganti bulan" data-testid="month-select" @change="changeMonth">
                    <option v-for="option in months" :key="option" :value="option">{{ formatMonthLong(option) }}</option>
                </select>
            </label>
        </div>

        <AppCard class="!p-[18px]" data-testid="cash-summary">
            <div class="flex items-center justify-between gap-2">
                <p class="text-sm font-semibold text-muted">Saldo akhir</p>
                <span v-if="closed" class="flex items-center gap-1 rounded-full bg-warn-soft px-2.5 py-1 text-xs font-bold text-warn">
                    <Lock :size="12" aria-hidden="true" /> Tutup buku<template v-if="revised"> · direvisi</template>
                </span>
            </div>
            <p class="mt-0.5" data-testid="closing-balance"><MoneyBig :amount="summary.closing" :size="36" /></p>
            <dl class="mt-3 grid grid-cols-3 gap-2 border-t border-dashed border-line-strong pt-2.5 text-xs text-muted">
                <div>
                    <dt>Awal</dt>
                    <dd class="text-sm font-extrabold text-ink" data-testid="opening-balance">{{ formatNumber(summary.opening) }}</dd>
                </div>
                <div>
                    <dt>Masuk</dt>
                    <dd class="text-sm font-extrabold text-primary-text" data-testid="total-in">{{ formatSignedBalance(summary.in) }}</dd>
                </div>
                <div>
                    <dt>Keluar</dt>
                    <dd class="text-sm font-extrabold text-danger" data-testid="total-out">{{ formatSignedBalance(-summary.out) }}</dd>
                </div>
            </dl>
        </AppCard>

        <p v-if="closing.state === 'closed'" class="px-1 text-[13px] leading-normal text-muted" data-testid="closing-info">
            Buku ditutup oleh {{ closing.closed_by ?? 'bendahara' }} pada {{ formatDateLong(closing.closed_at) }}.
            <template v-if="closing.revised_at">Ada koreksi sesudahnya ({{ formatDateLong(closing.revised_at) }}), jadi angkanya dihitung ulang.</template>
            <template v-else>Angka di atas adalah potret saat ditutup.</template>
        </p>

        <AppCard v-if="closing.state === 'ready'" class="flex flex-col gap-3 !p-[18px]" data-testid="closing-ready">
            <Eyebrow>Tutup buku</Eyebrow>
            <p class="text-[15px] leading-normal text-muted">Semua malam di {{ formatMonthLong(month) }} sudah beres. Setelah ditutup, bulan ini terkunci dan bisa dibagikan sebagai laporan resmi.</p>
            <p v-if="closeForm.errors.month" role="alert" class="rounded-input bg-danger-soft px-3.5 py-3 text-sm font-semibold text-danger" data-testid="closing-error">{{ closeForm.errors.month }}</p>
            <AppButton variant="accent" :loading="closeForm.processing" data-testid="close-button" @click="closeBook">Tutup Buku {{ formatMonthLong(month) }}</AppButton>
        </AppCard>

        <div v-else-if="closing.state === 'blocked'" class="flex flex-col gap-2 rounded-card border border-warn-line bg-warn-soft px-4 py-3.5" data-testid="closing-blocked">
            <p class="text-[15px] leading-snug font-extrabold text-warn">Buku {{ formatMonthLong(month) }} belum bisa ditutup</p>
            <p class="text-sm leading-normal text-warn">Masih ada {{ closing.blockers.length }} malam yang belum beres:</p>
            <ul class="flex flex-col">
                <li v-for="blocker in closing.blockers" :key="blocker.date">
                    <Link :href="blockerUrl(blocker)" class="flex min-h-11 items-center justify-between gap-3 text-sm text-warn" data-testid="closing-blocker">
                        <span><b>{{ formatDayShort(blocker.date) }}</b> · {{ blocker.reason }}</span>
                        <span class="shrink-0 font-extrabold">Buka ›</span>
                    </Link>
                </li>
            </ul>
        </div>

        <p v-else-if="closing.state === 'waiting' && closing.message" class="rounded-card border border-dashed border-line-strong px-4 py-3.5 text-sm leading-normal text-muted" data-testid="closing-waiting">
            {{ closing.message }}
            <Link v-if="closing.next" :href="cashUrl" :data="{ bulan: closing.next }" class="font-bold text-primary-text underline">Buka {{ formatMonthLong(closing.next) }}</Link>
        </p>

        <AppCard v-if="entries.length > 0" class="!px-[18px] !py-1">
            <ul class="divide-y divide-line">
                <li v-for="entry in entries" :key="entry.key" class="flex justify-between gap-2.5 py-3" data-testid="cash-entry">
                    <div class="min-w-0">
                        <p v-if="entry.night === null" class="text-[15px] leading-snug font-bold break-words">{{ entry.title }}</p>
                        <p v-else class="text-[15px] leading-snug font-semibold text-muted italic">{{ entry.title }}</p>

                        <p v-if="entry.night === false" class="text-[13px] font-semibold text-danger">{{ formatDayShort(entry.date) }} · belum ada keterangan</p>
                        <p v-else class="text-[13px] text-muted">
                            {{ formatDayShort(entry.date) }}<template v-if="entry.night"> · {{ entry.night }}</template>
                            <template v-if="entry.receipt_url">
                                ·
                                <a :href="entry.receipt_url" target="_blank" rel="noopener" class="font-bold text-primary-text underline" data-testid="receipt-link">lihat nota</a>
                            </template>
                            <template v-if="entry.expense">
                                ·
                                <button type="button" class="cursor-pointer font-bold text-primary-text underline" data-testid="correct-expense" @click="correctExpense(entry)">koreksi</button>
                            </template>
                        </p>
                    </div>

                    <span v-if="entry.amount === null" class="shrink-0 text-sm text-muted">—</span>
                    <span v-else :class="['shrink-0 font-mono text-sm font-semibold', entry.amount > 0 ? 'text-primary-text' : 'text-danger']">
                        {{ formatSignedBalance(entry.amount) }}
                    </span>
                </li>
            </ul>
        </AppCard>

        <p v-else class="rounded-card border border-dashed border-line-strong px-4 py-8 text-center text-[15px] leading-normal text-muted" data-testid="cash-empty">
            Belum ada transaksi kas di bulan ini.
        </p>

        <AppCard class="flex flex-col gap-3 !px-[18px] !py-4" data-testid="usage">
            <Eyebrow>Penggunaan dana</Eyebrow>

            <div v-for="item in usage" :key="item.name" class="flex flex-col gap-1.5">
                <div class="flex justify-between gap-3 text-sm">
                    <span class="font-semibold">{{ item.name }} <span class="font-normal text-muted">· {{ formatNumber(item.amount) }}</span></span>
                    <span class="font-extrabold">{{ item.percent }}%</span>
                </div>
                <div class="h-1.5 rounded-full bg-surface-2">
                    <div class="h-full rounded-full bg-bar" :style="{ width: `${item.percent}%` }"></div>
                </div>
            </div>

            <p v-if="usage.length === 0" class="text-sm text-muted">Belum ada pengeluaran bulan ini.</p>
            <p v-else class="text-xs leading-normal text-muted">Cicilan pinjaman dihitung ke keperluannya.</p>
        </AppCard>

        <Link
            :href="reportUrl"
            class="flex min-h-14 items-center justify-between gap-3 rounded-card border border-line bg-surface px-[18px] text-[15px] font-bold"
            data-testid="report-link"
        >
            Laporan kas {{ formatMonthLong(month) }}
            <ChevronRight :size="18" class="text-muted" aria-hidden="true" />
        </Link>

        <LoanBalanceCard :loans="loans" />

        <Link
            :href="loansUrl"
            class="flex min-h-14 items-center justify-between gap-3 rounded-card border border-line bg-surface px-[18px] text-[15px] font-bold"
            data-testid="loans-link"
        >
            Pinjaman antar kas
            <ChevronRight :size="18" class="text-muted" aria-hidden="true" />
        </Link>

        <CorrectionSheet v-model:open="correctionOpen" :target="correctionTarget" :max-amount="maxAmount" :max-reason="maxReason" />

        <template #footer>
            <Link
                :href="expenseUrl"
                class="grid min-h-[58px] place-items-center rounded-button bg-primary px-5 text-[17px] font-extrabold text-on-primary"
                data-testid="expense-link"
            >
                Catat Pengeluaran
            </Link>
        </template>
    </TreasurerLayout>
</template>
