<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { Camera, ChevronLeft, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import MoneyInput from '@/Components/MoneyInput.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';
import { formatDateLong } from '@/lib/format';
import { compressImage } from '@/lib/image';
import { uuid } from '@/lib/patrolInput';
import { tenantUrl } from '@/lib/tenant';

// Catat pengeluaran (F-16): tanggal, kategori, nominal, keterangan, dan foto nota (boleh kosong).
const props = defineProps({
    // Kategori aktif: [{ id, name }]
    categories: {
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
    maxAmount: {
        type: Number,
        required: true,
    },
    maxDescription: {
        type: Number,
        required: true,
    },
    maxReceiptKb: {
        type: Number,
        required: true,
    },
});

const cashUrl = tenantUrl('bendahara/kas');

// client_uuid dibuat sekali per form: kiriman ulang (klik ganda) tidak membuat pengeluaran kedua.
const form = useForm({ expense_category_id: null, amount: null, date: props.today, description: '', receipt: null, client_uuid: uuid() });

/* ---------- Foto nota ---------- */

const fileInput = ref(null);
const preview = ref(null);
const preparing = ref(false);
const receiptError = ref(null);

function clearPreview() {
    if (preview.value) {
        URL.revokeObjectURL(preview.value);
    }

    preview.value = null;
}

async function onReceipt(event) {
    const file = event.target.files?.[0] ?? null;

    receiptError.value = null;
    form.clearErrors('receipt');
    clearPreview();
    form.receipt = null;

    if (file === null) {
        return;
    }

    if (!['image/jpeg', 'image/png'].includes(file.type)) {
        receiptError.value = 'Foto nota harus berupa gambar JPG atau PNG.';
        event.target.value = '';

        return;
    }

    // Foto kamera dikecilkan dulu supaya cepat terkirim dan muat di batas unggah.
    preparing.value = true;
    const prepared = await compressImage(file);
    preparing.value = false;

    if (prepared.size > props.maxReceiptKb * 1024) {
        receiptError.value = `Ukuran foto nota paling besar ${Math.round(props.maxReceiptKb / 1024)} MB.`;
        event.target.value = '';

        return;
    }

    form.receipt = prepared;
    preview.value = URL.createObjectURL(prepared);
}

function removeReceipt() {
    clearPreview();
    form.receipt = null;
    receiptError.value = null;
    form.clearErrors('receipt');

    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

onBeforeUnmount(clearPreview);

const blockedReason = computed(() => {
    if (props.categories.length === 0) {
        return 'Belum ada kategori aktif';
    }

    if (form.expense_category_id === null) {
        return 'Pilih kategori dulu';
    }

    if (form.amount === null || form.amount <= 0) {
        return 'Isi nominal pengeluaran';
    }

    if (form.description.trim() === '') {
        return 'Isi keterangannya dulu';
    }

    return preparing.value ? 'Menyiapkan foto…' : null;
});

function submit() {
    form.post(tenantUrl('bendahara/kas/pengeluaran'), { preserveScroll: true, forceFormData: true });
}
</script>

<template>
    <TreasurerLayout title="Catat pengeluaran">
        <Link :href="cashUrl" class="-mt-1 flex min-h-11 items-center gap-1 self-start text-[15px] font-bold text-muted">
            <ChevronLeft :size="20" :stroke-width="2.2" aria-hidden="true" />
            Kas
        </Link>

        <div class="px-1">
            <Eyebrow>Kas</Eyebrow>
            <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]">Catat pengeluaran</h1>
        </div>

        <form id="expense" class="flex flex-col gap-4" @submit.prevent="submit">
            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 text-sm font-bold">Kategori</legend>
                <div class="flex flex-wrap gap-2">
                    <label
                        v-for="category in categories"
                        :key="category.id"
                        :class="[
                            'inline-flex min-h-11 cursor-pointer items-center rounded-full px-3.5 text-sm font-bold',
                            form.expense_category_id === category.id ? 'bg-primary text-on-primary' : 'border border-line-strong bg-surface',
                        ]"
                        data-testid="category-option"
                    >
                        <input v-model="form.expense_category_id" type="radio" name="expense_category_id" :value="category.id" class="sr-only" />
                        {{ category.name }}
                    </label>
                </div>
                <p v-if="categories.length === 0" class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-3 text-sm leading-normal font-semibold text-warn">
                    Belum ada kategori pengeluaran yang aktif. Minta admin menambahkannya di menu Kategori &amp; Kebijakan.
                </p>
                <p v-if="form.errors.expense_category_id" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger" data-testid="category-error">
                    {{ form.errors.expense_category_id }}
                </p>
            </fieldset>

            <div class="flex flex-col gap-2">
                <label for="expense-amount" class="text-sm font-bold">Nominal</label>
                <MoneyInput id="expense-amount" v-model="form.amount" :max="maxAmount" :invalid="!!form.errors.amount" data-testid="amount-input" />
                <p v-if="form.errors.amount" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.amount }}</p>
            </div>

            <div class="flex flex-col gap-2">
                <label for="expense-description" class="text-sm font-bold">Keterangan</label>
                <input
                    id="expense-description"
                    v-model="form.description"
                    type="text"
                    :maxlength="maxDescription"
                    placeholder="Mis. cat pagar pos ronda"
                    :class="[
                        'h-[54px] w-full rounded-input bg-surface px-4 text-[15px] text-ink placeholder:text-muted focus:border-[1.5px] focus:border-primary focus:outline-none',
                        form.errors.description ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                    ]"
                    data-testid="description-input"
                />
                <p v-if="form.errors.description" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.description }}</p>
            </div>

            <div class="flex flex-col gap-2">
                <label for="expense-date" class="text-sm font-bold">Tanggal</label>
                <input
                    id="expense-date"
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
                <p v-if="form.errors.date" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger" data-testid="date-error">{{ form.errors.date }}</p>
            </div>

            <div class="flex flex-col gap-2">
                <span class="text-sm font-bold">Foto nota <span class="font-medium text-muted">· boleh kosong</span></span>

                <div v-if="preview" class="relative overflow-hidden rounded-input border border-line-strong bg-surface" data-testid="receipt-preview">
                    <img :src="preview" alt="Pratinjau foto nota" class="max-h-64 w-full object-contain" />
                    <button
                        type="button"
                        class="absolute top-2 right-2 grid size-11 cursor-pointer place-items-center rounded-full border border-line-strong bg-surface text-ink"
                        aria-label="Hapus foto nota"
                        @click="removeReceipt"
                    >
                        <X :size="18" aria-hidden="true" />
                    </button>
                </div>

                <label
                    v-else
                    class="flex min-h-14 cursor-pointer items-center justify-center gap-2 rounded-input border-[1.5px] border-dashed border-line-strong px-4 text-[15px] font-bold text-muted focus-within:border-primary"
                >
                    <Camera :size="20" aria-hidden="true" />
                    {{ preparing ? 'Menyiapkan foto…' : 'Ambil atau pilih foto nota' }}
                    <input ref="fileInput" type="file" accept="image/jpeg,image/png" class="sr-only" data-testid="receipt-input" @change="onReceipt" />
                </label>

                <p v-if="receiptError || form.errors.receipt" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger" data-testid="receipt-error">
                    {{ receiptError || form.errors.receipt }}
                </p>
            </div>

            <p v-if="form.errors.client_uuid" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.client_uuid }}</p>

            <p class="px-1 text-[13px] leading-normal text-muted">Pengeluaran yang sudah dicatat hanya bisa diubah lewat koreksi dengan alasan.</p>
        </form>

        <template #footer>
            <AppButton v-if="blockedReason" size="lg" disabled data-testid="save-button">{{ blockedReason }}</AppButton>
            <AppButton v-else type="submit" form="expense" size="lg" :loading="form.processing" data-testid="save-button">Simpan Pengeluaran</AppButton>
        </template>
    </TreasurerLayout>
</template>
