<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ChevronLeft } from 'lucide-vue-next';
import { computed } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import MoneyInput from '@/Components/MoneyInput.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';
import { formatDateLong } from '@/lib/format';
import { uuid } from '@/lib/patrolInput';
import { tenantUrl } from '@/lib/tenant';

// Catat pinjaman dari kas lain (F-20): pemberi, keperluan, jumlah, tanggal, dan apakah uangnya masuk kas jimpitan.
const props = defineProps({
    // Kategori keperluan untuk rekap penggunaan dana: [{ id, name }]
    categories: {
        type: Array,
        required: true,
    },
    today: {
        type: String,
        required: true,
    },
    maxAmount: {
        type: Number,
        required: true,
    },
});

const loansUrl = tenantUrl('bendahara/kas/pinjaman');

// client_uuid dibuat sekali per form: kiriman ulang (klik ganda) tidak membuat pinjaman kedua.
const form = useForm({
    lender_name: '',
    purpose: '',
    purpose_category_id: null,
    principal: null,
    borrowed_on: props.today,
    // Sengaja belum terpilih: bendahara harus memutuskan sendiri apakah uangnya masuk kas.
    disbursed_to_cash: null,
    note: '',
    client_uuid: uuid(),
});

const destinations = [
    { value: true, title: 'Uangnya masuk kas jimpitan', text: 'Tercatat sebagai kas masuk (pinjaman), saldo kas bertambah.' },
    { value: false, title: 'Dibayarkan langsung oleh kas lain', text: 'Hanya dicatat sebagai utang, saldo kas tidak berubah.' },
];

const blockedReason = computed(() => {
    if (form.lender_name.trim() === '') {
        return 'Isi pemberi pinjaman';
    }

    if (form.purpose.trim() === '') {
        return 'Isi keperluannya';
    }

    if (form.principal === null || form.principal <= 0) {
        return 'Isi jumlah pinjaman';
    }

    return form.disbursed_to_cash === null ? 'Pilih ke mana uangnya' : null;
});

const fieldClass = (error) => [
    'h-[54px] w-full rounded-input bg-surface px-4 text-[15px] text-ink placeholder:text-muted focus:border-[1.5px] focus:border-primary focus:outline-none',
    error ? 'border-[1.5px] border-danger' : 'border border-line-strong',
];

function submit() {
    form.post(loansUrl, { preserveScroll: true });
}
</script>

<template>
    <TreasurerLayout title="Catat pinjaman">
        <Link :href="loansUrl" class="-mt-1 flex min-h-11 items-center gap-1 self-start text-[15px] font-bold text-muted">
            <ChevronLeft :size="20" :stroke-width="2.2" aria-hidden="true" />
            Pinjaman
        </Link>

        <div class="px-1">
            <Eyebrow>Pinjaman antar kas</Eyebrow>
            <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]">Catat pinjaman</h1>
        </div>

        <form id="loan" class="flex flex-col gap-4" @submit.prevent="submit">
            <div class="flex flex-col gap-2">
                <label for="loan-lender" class="text-sm font-bold">Pemberi pinjaman</label>
                <input id="loan-lender" v-model="form.lender_name" type="text" maxlength="100" placeholder="Mis. Kas RT" :class="fieldClass(form.errors.lender_name)" data-testid="lender-input" />
                <p v-if="form.errors.lender_name" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.lender_name }}</p>
            </div>

            <div class="flex flex-col gap-2">
                <label for="loan-purpose" class="text-sm font-bold">Keperluan</label>
                <input id="loan-purpose" v-model="form.purpose" type="text" maxlength="150" placeholder="Mis. pembangunan gapura" :class="fieldClass(form.errors.purpose)" data-testid="purpose-input" />
                <p v-if="form.errors.purpose" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.purpose }}</p>
            </div>

            <fieldset v-if="categories.length > 0" class="flex flex-col gap-2">
                <legend class="mb-2 text-sm font-bold">Termasuk kategori <span class="font-medium text-muted">· boleh kosong</span></legend>
                <div class="flex flex-wrap gap-2">
                    <label
                        v-for="category in categories"
                        :key="category.id"
                        :class="[
                            'inline-flex min-h-11 cursor-pointer items-center rounded-full px-3.5 text-sm font-bold',
                            form.purpose_category_id === category.id ? 'bg-primary text-on-primary' : 'border border-line-strong bg-surface',
                        ]"
                        data-testid="category-option"
                    >
                        <input
                            type="checkbox"
                            class="sr-only"
                            :checked="form.purpose_category_id === category.id"
                            @change="form.purpose_category_id = form.purpose_category_id === category.id ? null : category.id"
                        />
                        {{ category.name }}
                    </label>
                </div>
                <p class="px-1 text-[13px] leading-normal text-muted">Dipakai rekap penggunaan dana: cicilan pinjaman ini dihitung ke kategori tersebut.</p>
                <p v-if="form.errors.purpose_category_id" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.purpose_category_id }}</p>
            </fieldset>

            <div class="flex flex-col gap-2">
                <label for="loan-principal" class="text-sm font-bold">Jumlah pinjaman</label>
                <MoneyInput id="loan-principal" v-model="form.principal" :max="maxAmount" :invalid="!!form.errors.principal" data-testid="principal-input" />
                <p v-if="form.errors.principal" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.principal }}</p>
            </div>

            <div class="flex flex-col gap-2">
                <label for="loan-date" class="text-sm font-bold">Tanggal pinjam</label>
                <input id="loan-date" v-model="form.borrowed_on" type="date" :max="today" required :class="[...fieldClass(form.errors.borrowed_on), 'font-semibold']" data-testid="date-input" />
                <p v-if="form.borrowed_on && !form.errors.borrowed_on" class="px-1 text-[13px] text-muted">{{ formatDateLong(form.borrowed_on) }}</p>
                <p v-if="form.errors.borrowed_on" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger" data-testid="date-error">{{ form.errors.borrowed_on }}</p>
            </div>

            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 text-sm font-bold">Uang pinjamannya ke mana?</legend>
                <label
                    v-for="option in destinations"
                    :key="String(option.value)"
                    :class="[
                        'flex cursor-pointer items-start gap-3 rounded-tile px-4 py-3',
                        form.disbursed_to_cash === option.value ? 'border-[1.5px] border-primary bg-primary-soft' : 'border border-line-strong bg-surface',
                    ]"
                    data-testid="destination-option"
                >
                    <input v-model="form.disbursed_to_cash" type="radio" name="disbursed_to_cash" :value="option.value" class="mt-1 size-5 shrink-0 accent-primary" />
                    <span>
                        <span class="block text-[15px] font-bold">{{ option.title }}</span>
                        <span class="block text-[13px] leading-normal text-muted">{{ option.text }}</span>
                    </span>
                </label>
                <p v-if="form.errors.disbursed_to_cash" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.disbursed_to_cash }}</p>
            </fieldset>

            <div class="flex flex-col gap-2">
                <label for="loan-note" class="text-sm font-bold">Catatan <span class="font-medium text-muted">· boleh kosong</span></label>
                <input id="loan-note" v-model="form.note" type="text" maxlength="500" placeholder="Mis. hasil rapat warga 1 Okt" :class="fieldClass(form.errors.note)" />
            </div>

            <p v-if="form.errors.client_uuid" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.client_uuid }}</p>
        </form>

        <template #footer>
            <AppButton v-if="blockedReason" size="lg" disabled data-testid="save-button">{{ blockedReason }}</AppButton>
            <AppButton v-else type="submit" form="loan" size="lg" :loading="form.processing" data-testid="save-button">Simpan Pinjaman</AppButton>
        </template>
    </TreasurerLayout>
</template>
