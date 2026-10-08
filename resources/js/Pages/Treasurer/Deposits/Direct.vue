<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ChevronDown, ChevronLeft, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import BottomSheet from '@/Components/BottomSheet.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import MoneyInput from '@/Components/MoneyInput.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';
import { formatDateLong, formatNumber, formatRupiah, formatSignedBalance } from '@/lib/format';
import { matchesSearch, uuid } from '@/lib/patrolInput';
import { tenantUrl } from '@/lib/tenant';

// B3 — Setor langsung (F-06): warga menitip atau membayar rapel langsung ke bendahara.
const props = defineProps({
    // [{ id, code, block, resident | null, balance | null, status | null }] — saldo per hari ini
    houses: {
        type: Array,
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
    // Tarif iuran per hari yang berlaku hari ini, untuk perkiraan "cukup untuk ±N hari".
    dailyRate: {
        type: Number,
        required: true,
    },
    quickAmounts: {
        type: Array,
        required: true,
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

const listUrl = tenantUrl('bendahara/setoran');

// client_uuid dibuat sekali per form: kiriman ulang (klik ganda) tidak membuat setoran kedua.
const form = useForm({ house_id: null, amount: null, date: props.today, note: '', client_uuid: uuid() });

const house = computed(() => props.houses.find((item) => item.id === form.house_id) ?? null);

const statusLabels = { overpaid: 'Lebih bayar', settled: 'Lunas', arrears: 'Menunggak' };
const statusClasses = { overpaid: 'bg-primary-soft text-primary-text', settled: 'bg-surface-2 text-muted', arrears: 'bg-danger-soft text-danger' };
const statusOf = (balance) => (balance > 0 ? 'overpaid' : balance < 0 ? 'arrears' : 'settled');
const balanceLabel = (item) => (item.balance === 0 ? 'Lunas' : `${statusLabels[item.status]} ${formatSignedBalance(item.balance)}`);

/* ---------- Pemilih rumah ---------- */

const pickerOpen = ref(false);
const search = ref('');

// Pencarian yang sama dengan layar petugas: "7", "A7", "a-07", atau potongan nama.
const matches = computed(() => props.houses.filter((item) => matchesSearch({ code: item.code, occupant: item.resident }, search.value)));

function openPicker() {
    search.value = '';
    pickerOpen.value = true;
}

function pick(item) {
    form.house_id = item.id;
    form.clearErrors('house_id');
    pickerOpen.value = false;
}

/* ---------- Pratinjau saldo setelah setor ---------- */

// Hanya perkiraan untuk layar ini; saldo yang sah selalu dihitung server (BalanceService).
const preview = computed(() => {
    if (house.value === null || form.amount === null || form.amount <= 0) {
        return null;
    }

    const after = house.value.balance + form.amount;
    const status = statusOf(after);
    let hint = 'Pas lunas sampai hari ini.';

    if (after < 0) {
        hint = `Masih menunggak ${formatRupiah(-after)}.`;
    } else if (after > 0 && props.dailyRate > 0) {
        hint = `Cukup untuk ±${formatNumber(Math.floor(after / props.dailyRate))} hari ke depan.`;
    }

    return { title: after === 0 ? 'Lunas' : `${formatSignedBalance(after)} · ${statusLabels[status]}`, hint, arrears: after < 0 };
});

const blockedReason = computed(() => {
    if (house.value === null) {
        return 'Pilih rumah dulu';
    }

    return form.amount === null || form.amount <= 0 ? 'Isi nominal setoran' : null;
});

function submit() {
    form.post(tenantUrl('bendahara/setoran/langsung'), { preserveScroll: true });
}
</script>

<template>
    <TreasurerLayout title="Setor langsung">
        <Link :href="listUrl" class="-mt-1 flex min-h-11 items-center gap-1 self-start text-[15px] font-bold text-muted">
            <ChevronLeft :size="20" :stroke-width="2.2" aria-hidden="true" />
            Setoran
        </Link>

        <div class="px-1">
            <Eyebrow>Setoran</Eyebrow>
            <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]">Setor langsung</h1>
        </div>

        <p
            v-if="houses.length === 0"
            class="rounded-card border border-dashed border-line-strong px-4 py-6 text-center text-[15px] leading-normal text-muted"
            data-testid="direct-empty"
        >
            Belum ada rumah. Minta admin mengisinya di menu Rumah &amp; Penghuni, lalu setoran langsung bisa dicatat di sini.
        </p>

        <form id="direct-deposit" class="flex flex-col gap-4" @submit.prevent="submit">
            <div class="flex flex-col gap-2">
                <span id="house-label" class="text-sm font-bold">Rumah</span>
                <button
                    type="button"
                    aria-labelledby="house-label"
                    :class="[
                        'flex h-[62px] cursor-pointer items-center justify-between gap-2 rounded-input bg-surface pr-3.5 pl-4 text-left',
                        form.errors.house_id ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                    ]"
                    data-testid="house-field"
                    @click="openPicker"
                >
                    <span v-if="house" class="min-w-0 truncate text-base font-extrabold">
                        {{ house.code }} <span class="font-medium text-muted">· {{ house.resident }}</span>
                    </span>
                    <span v-else class="text-[15px] text-muted">Pilih rumah</span>

                    <span v-if="house" :class="['shrink-0 rounded-full px-2.5 py-1 text-[13px] font-bold', statusClasses[house.status]]" data-testid="house-balance">
                        {{ balanceLabel(house) }}
                    </span>
                    <ChevronDown v-else :size="20" class="shrink-0 text-muted" aria-hidden="true" />
                </button>
                <p v-if="form.errors.house_id" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger" data-testid="house-error">
                    {{ form.errors.house_id }}
                </p>
            </div>

            <div class="flex flex-col gap-2">
                <label for="deposit-amount" class="text-sm font-bold">Nominal</label>
                <MoneyInput id="deposit-amount" v-model="form.amount" :max="maxAmount" :invalid="!!form.errors.amount" data-testid="amount-input" />
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="amount in quickAmounts"
                        :key="amount"
                        type="button"
                        :class="[
                            'inline-flex h-11 cursor-pointer items-center rounded-full px-3.5 text-sm font-bold',
                            form.amount === amount ? 'bg-primary text-on-primary' : 'border border-line-strong bg-surface',
                        ]"
                        :aria-pressed="form.amount === amount"
                        data-testid="quick-amount"
                        @click="form.amount = amount"
                    >
                        {{ formatNumber(amount) }}
                    </button>
                </div>
                <p v-if="form.errors.amount" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.amount }}</p>
            </div>

            <div class="flex flex-col gap-2">
                <label for="deposit-date" class="text-sm font-bold">Tanggal</label>
                <input
                    id="deposit-date"
                    v-model="form.date"
                    type="date"
                    :min="minDate ?? undefined"
                    :max="today"
                    required
                    :class="[
                        'h-[54px] w-full rounded-input bg-surface px-4 text-[15px] font-semibold text-ink focus:border-[1.5px] focus:border-primary focus:outline-none',
                        form.errors.date ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                    ]"
                    data-testid="date-input"
                />
                <p v-if="form.date && !form.errors.date" class="px-1 text-[13px] text-muted">{{ formatDateLong(form.date) }}</p>
                <p v-if="form.errors.date" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger" data-testid="date-error">
                    {{ form.errors.date }}
                </p>
            </div>

            <div class="flex flex-col gap-2">
                <label for="deposit-note" class="text-sm font-bold">Keterangan <span class="font-medium text-muted">· boleh kosong</span></label>
                <input
                    id="deposit-note"
                    v-model="form.note"
                    type="text"
                    :maxlength="maxNote"
                    placeholder="Mis. titip sebelum mudik 2 minggu"
                    :class="[
                        'h-[54px] w-full rounded-input bg-surface px-4 text-[15px] text-ink placeholder:text-muted focus:border-[1.5px] focus:border-primary focus:outline-none',
                        form.errors.note ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                    ]"
                    data-testid="note-input"
                />
                <p v-if="form.errors.note" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.note }}</p>
            </div>

            <div v-if="preview" :class="['rounded-tile px-4 py-3.5', preview.arrears ? 'bg-danger-soft text-danger' : 'bg-primary-soft text-primary-text']" data-testid="preview">
                <p class="text-[13px] font-semibold">Saldo setelah setor</p>
                <p class="mt-0.5 text-[22px] font-extrabold">{{ preview.title }}</p>
                <p class="mt-0.5 text-[13px]">{{ preview.hint }}</p>
            </div>

            <p v-if="form.errors.client_uuid" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.client_uuid }}</p>
        </form>

        <template #footer>
            <AppButton v-if="blockedReason" size="lg" disabled data-testid="save-button">{{ blockedReason }}</AppButton>
            <AppButton v-else type="submit" form="direct-deposit" size="lg" :loading="form.processing" data-testid="save-button">Simpan Setoran</AppButton>
        </template>

        <BottomSheet v-model:open="pickerOpen" title="Pilih rumah">
            <label class="flex h-[52px] shrink-0 items-center gap-2.5 rounded-input border border-line-strong bg-surface px-3.5 focus-within:border-[1.5px] focus-within:border-primary">
                <Search :size="18" class="shrink-0 text-muted" aria-hidden="true" />
                <span class="sr-only">Cari nomor rumah atau nama</span>
                <input
                    v-model="search"
                    type="search"
                    placeholder="Cari nomor rumah atau nama"
                    class="w-full min-w-0 bg-transparent text-base text-ink placeholder:text-muted focus:outline-none"
                    data-testid="house-search"
                />
            </label>

            <ul class="-mx-1 flex min-h-[40dvh] flex-col divide-y divide-line overflow-y-auto px-1">
                <li v-for="item in matches" :key="item.id">
                    <button
                        type="button"
                        :disabled="item.resident === null"
                        :class="['flex min-h-14 w-full items-center justify-between gap-3 py-2 text-left', item.resident === null ? 'cursor-not-allowed opacity-60' : 'cursor-pointer']"
                        data-testid="house-option"
                        @click="pick(item)"
                    >
                        <span class="min-w-0 truncate text-base font-extrabold">
                            {{ item.code }} <span class="font-medium text-muted">· {{ item.resident ?? 'tak dihuni' }}</span>
                        </span>
                        <span
                            v-if="item.resident !== null"
                            :class="['shrink-0 rounded-full px-2.5 py-1 text-[13px] font-bold', statusClasses[item.status]]"
                        >
                            {{ balanceLabel(item) }}
                        </span>
                        <span v-else class="shrink-0 rounded-full border border-dashed border-line-strong px-2.5 py-1 text-[13px] font-bold text-muted">Tak dihuni</span>
                    </button>
                </li>
                <li v-if="matches.length === 0" class="py-8 text-center text-[15px] text-muted">{{ houses.length === 0 ? 'Belum ada rumah.' : 'Tidak ada rumah yang cocok.' }}</li>
            </ul>
        </BottomSheet>
    </TreasurerLayout>
</template>
