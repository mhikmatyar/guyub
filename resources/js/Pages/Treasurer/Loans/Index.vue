<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ChevronLeft } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import BottomSheet from '@/Components/BottomSheet.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import MoneyBig from '@/Components/MoneyBig.vue';
import MoneyInput from '@/Components/MoneyInput.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';
import { formatDateLong, formatDayShort, formatNumber, formatRupiah } from '@/lib/format';
import { uuid } from '@/lib/patrolInput';
import { tenantUrl } from '@/lib/tenant';

// Pinjaman antar kas (F-20): sisa utang tiap pinjaman, riwayat cicilan, dan "Bayar Cicilan".
const props = defineProps({
    // [{ id, lender, purpose, category, principal, outstanding, borrowed_on, disbursed_to_cash, status, note, repayments: [{ id, date, amount }] }]
    loans: {
        type: Array,
        required: true,
    },
    totalOutstanding: {
        type: Number,
        required: true,
    },
    today: {
        type: String,
        required: true,
    },
    minDate: {
        type: String,
        default: null,
    },
    maxAmount: {
        type: Number,
        required: true,
    },
    maxNote: {
        type: Number,
        required: true,
    },
});

const cashUrl = tenantUrl('bendahara/kas');
const createUrl = tenantUrl('bendahara/kas/pinjaman/baru');
const base = tenantUrl('bendahara/kas/pinjaman');

const paidPercent = (loan) => (loan.principal > 0 ? Math.round(((loan.principal - loan.outstanding) * 100) / loan.principal) : 0);

/* ---------- Bayar cicilan ---------- */

const sheetOpen = ref(false);
const paying = ref(null);
const form = useForm({ amount: null, date: props.today, note: '', client_uuid: uuid() });

function openRepay(loan) {
    paying.value = loan;
    form.reset();
    form.clearErrors();
    form.date = props.today;
    // UUID baru tiap kali form dibuka: kiriman ulang form yang sama tidak membuat cicilan kedua.
    form.client_uuid = uuid();
    sheetOpen.value = true;
}

const leftAfter = computed(() => (paying.value === null || form.amount === null ? null : paying.value.outstanding - form.amount));

const blockedReason = computed(() => {
    if (form.amount === null || form.amount <= 0) {
        return 'Isi nominal cicilan';
    }

    return leftAfter.value < 0 ? 'Melebihi sisa pinjaman' : null;
});

function submit() {
    form.post(`${base}/${paying.value.id}/cicilan`, {
        preserveScroll: true,
        onSuccess: () => (sheetOpen.value = false),
    });
}
</script>

<template>
    <TreasurerLayout title="Pinjaman antar kas">
        <Link :href="cashUrl" class="-mt-1 flex min-h-11 items-center gap-1 self-start text-[15px] font-bold text-muted">
            <ChevronLeft :size="20" :stroke-width="2.2" aria-hidden="true" />
            Kas
        </Link>

        <div class="px-1">
            <Eyebrow>Kas</Eyebrow>
            <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]">Pinjaman antar kas</h1>
        </div>

        <AppCard class="!p-[18px]" data-testid="loans-total">
            <p class="text-sm font-semibold text-muted">Total sisa pinjaman</p>
            <p class="mt-0.5"><MoneyBig :amount="totalOutstanding" :size="36" /></p>
        </AppCard>

        <AppCard v-for="loan in loans" :key="loan.id" class="flex flex-col gap-3 !p-[18px]" data-testid="loan">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-base leading-snug font-extrabold">{{ loan.lender }}</p>
                    <p class="text-sm leading-snug text-muted">
                        {{ loan.purpose }}<template v-if="loan.category"> · {{ loan.category }}</template>
                    </p>
                </div>
                <AppBadge :tone="loan.status === 'paid' ? 'success' : 'warning'" data-testid="loan-status">{{ loan.status === 'paid' ? 'Lunas' : 'Berjalan' }}</AppBadge>
            </div>

            <div class="flex items-baseline justify-between gap-3">
                <span class="text-sm text-muted">Sisa</span>
                <span :class="['text-[22px] font-extrabold', loan.outstanding > 0 ? 'text-warn' : 'text-primary-text']" data-testid="loan-outstanding">
                    {{ formatRupiah(loan.outstanding) }}
                </span>
            </div>

            <div class="h-1.5 rounded-full bg-surface-2" role="img" :aria-label="`${paidPercent(loan)}% sudah dibayar`">
                <div class="h-full rounded-full bg-bar" :style="{ width: `${paidPercent(loan)}%` }"></div>
            </div>

            <p class="text-[13px] leading-normal text-muted">
                Pinjam {{ formatRupiah(loan.principal) }} pada {{ formatDateLong(loan.borrowed_on) }} ·
                {{ loan.disbursed_to_cash ? 'uangnya masuk kas jimpitan' : 'dibayarkan langsung oleh kas lain, tidak masuk kas' }}
            </p>
            <p v-if="loan.note" class="text-[13px] leading-normal text-muted italic">{{ loan.note }}</p>

            <ul v-if="loan.repayments.length > 0" class="divide-y divide-line border-t border-dashed border-line-strong">
                <li v-for="repayment in loan.repayments" :key="repayment.id" class="flex justify-between gap-3 py-2.5 text-sm" data-testid="repayment">
                    <span class="text-muted">Cicilan · {{ formatDayShort(repayment.date) }}</span>
                    <span class="font-mono font-semibold text-danger">−{{ formatNumber(repayment.amount) }}</span>
                </li>
            </ul>

            <AppButton v-if="loan.status !== 'paid'" variant="accent" size="sm" data-testid="repay-open" @click="openRepay(loan)">Bayar Cicilan</AppButton>
        </AppCard>

        <p v-if="loans.length === 0" class="rounded-card border border-dashed border-line-strong px-4 py-8 text-center text-[15px] leading-normal text-muted" data-testid="loans-empty">
            Belum ada pinjaman antar kas.
        </p>

        <template #footer>
            <Link
                :href="createUrl"
                class="grid min-h-[58px] place-items-center rounded-button border border-line-strong bg-surface px-5 text-[17px] font-bold"
                data-testid="loan-create-link"
            >
                Catat Pinjaman Baru
            </Link>
        </template>

        <BottomSheet v-model:open="sheetOpen" title="Bayar cicilan">
            <form v-if="paying" class="flex flex-col gap-3.5" @submit.prevent="submit">
                <p class="text-[15px] leading-normal text-muted">
                    <b class="text-ink">{{ paying.lender }}</b> · {{ paying.purpose }}. Sisa pinjaman <b class="text-ink">{{ formatRupiah(paying.outstanding) }}</b>.
                </p>

                <div class="flex flex-col gap-2">
                    <label for="repay-amount" class="text-sm font-bold">Nominal cicilan</label>
                    <MoneyInput id="repay-amount" v-model="form.amount" :max="maxAmount" :invalid="!!form.errors.amount || (leftAfter !== null && leftAfter < 0)" data-testid="repay-amount" />
                    <button
                        type="button"
                        :class="[
                            'inline-flex h-11 cursor-pointer items-center self-start rounded-full px-3.5 text-sm font-bold',
                            form.amount === paying.outstanding ? 'bg-primary text-on-primary' : 'border border-line-strong bg-surface',
                        ]"
                        data-testid="repay-all"
                        @click="form.amount = paying.outstanding"
                    >
                        Lunasi {{ formatNumber(paying.outstanding) }}
                    </button>
                    <p v-if="leftAfter !== null && leftAfter < 0" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger" data-testid="repay-over">
                        Melebihi sisa pinjaman ({{ formatRupiah(paying.outstanding) }}).
                    </p>
                    <p v-else-if="leftAfter !== null && form.amount > 0" class="rounded-xl bg-primary-soft px-3 py-2 text-sm font-semibold text-primary-text" data-testid="repay-left">
                        {{ leftAfter === 0 ? 'Pinjaman lunas setelah cicilan ini.' : `Sisa setelah cicilan ini ${formatRupiah(leftAfter)}.` }}
                    </p>
                    <p v-if="form.errors.amount" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger" data-testid="repay-error">
                        {{ form.errors.amount }}
                    </p>
                </div>

                <div class="flex flex-col gap-2">
                    <label for="repay-date" class="text-sm font-bold">Tanggal</label>
                    <input
                        id="repay-date"
                        v-model="form.date"
                        type="date"
                        :min="minDate ?? undefined"
                        :max="today"
                        required
                        :class="[
                            'h-[54px] w-full rounded-input bg-surface px-4 text-[15px] font-semibold text-ink focus:border-[1.5px] focus:border-primary focus:outline-none',
                            form.errors.date ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                        ]"
                        data-testid="repay-date"
                    />
                    <p v-if="form.errors.date" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.date }}</p>
                </div>

                <div class="flex flex-col gap-2">
                    <label for="repay-note" class="text-sm font-bold">Catatan <span class="font-medium text-muted">· boleh kosong</span></label>
                    <input
                        id="repay-note"
                        v-model="form.note"
                        type="text"
                        :maxlength="maxNote"
                        class="h-[54px] w-full rounded-input border border-line-strong bg-surface px-4 text-[15px] text-ink placeholder:text-muted focus:border-[1.5px] focus:border-primary focus:outline-none"
                    />
                </div>

                <p class="text-[13px] leading-normal text-muted">Cicilan tercatat sebagai kas keluar "Pengembalian pinjaman" dan hanya bisa diubah lewat koreksi.</p>

                <AppButton v-if="blockedReason" size="lg" disabled data-testid="repay-submit">{{ blockedReason }}</AppButton>
                <AppButton v-else type="submit" size="lg" :loading="form.processing" data-testid="repay-submit">Simpan Cicilan</AppButton>
            </form>
        </BottomSheet>
    </TreasurerLayout>
</template>
