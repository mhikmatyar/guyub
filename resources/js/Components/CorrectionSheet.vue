<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import BottomSheet from '@/Components/BottomSheet.vue';
import MoneyInput from '@/Components/MoneyInput.vue';
import { formatRupiah } from '@/lib/format';

// Koreksi nominal yang sudah terkunci (PRD F-10): nominal yang benar + alasan wajib.
// Dipakai untuk catatan per rumah, setoran langsung, pengeluaran, dan uang diterima sesi.
const open = defineModel('open', { type: Boolean, default: false });

const props = defineProps({
    // { url, title, subtitle, amount, allowZero }
    target: {
        type: Object,
        default: null,
    },
    maxAmount: {
        type: Number,
        required: true,
    },
    maxReason: {
        type: Number,
        required: true,
    },
});

const form = useForm({ amount: null, reason: '' });

// Tiap kali dibuka untuk sasaran baru, form mulai kosong.
watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
    }
});

const blockedReason = computed(() => {
    if (form.amount === null) {
        return 'Isi nominal yang benar';
    }

    if (form.amount === props.target?.amount) {
        return 'Nominalnya masih sama';
    }

    if (form.amount === 0 && !props.target?.allowZero) {
        return 'Nominal harus lebih dari Rp 0';
    }

    return form.reason.trim() === '' ? 'Isi alasannya dulu' : null;
});

function submit() {
    form.post(props.target.url, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <BottomSheet v-model:open="open" :title="target?.title ?? 'Koreksi'">
        <form v-if="target" class="flex flex-col gap-3.5" @submit.prevent="submit">
            <p class="text-[15px] leading-normal text-muted" data-testid="correction-subject">
                {{ target.subtitle }} Tercatat sekarang <b class="text-ink">{{ formatRupiah(target.amount) }}</b>.
            </p>

            <div class="flex flex-col gap-2">
                <label for="correction-amount" class="text-sm font-bold">Nominal yang benar</label>
                <MoneyInput id="correction-amount" v-model="form.amount" :max="maxAmount" :invalid="!!form.errors.amount" data-testid="correction-amount" />
                <p v-if="form.errors.amount" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger" data-testid="correction-error">
                    {{ form.errors.amount }}
                </p>
            </div>

            <div class="flex flex-col gap-2">
                <label for="correction-reason" class="text-sm font-bold">Alasan koreksi <span class="text-danger">· wajib</span></label>
                <textarea
                    id="correction-reason"
                    v-model="form.reason"
                    rows="2"
                    :maxlength="maxReason"
                    placeholder="Mis. petugas salah ketik, seharusnya 1.000."
                    :class="[
                        'min-h-[76px] w-full rounded-input bg-surface px-4 py-3 text-[15px] leading-normal text-ink placeholder:text-muted focus:border-[1.5px] focus:border-primary focus:outline-none',
                        form.errors.reason ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                    ]"
                    data-testid="correction-reason"
                ></textarea>
                <p v-if="form.errors.reason" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ form.errors.reason }}</p>
            </div>

            <p class="text-[13px] leading-normal text-muted">Koreksi tercatat di riwayat: siapa, kapan, nilai lama, nilai baru, dan alasannya. Riwayat tidak bisa dihapus.</p>

            <AppButton v-if="blockedReason" size="lg" disabled data-testid="correction-submit">{{ blockedReason }}</AppButton>
            <AppButton v-else type="submit" size="lg" :loading="form.processing" data-testid="correction-submit">Simpan Koreksi</AppButton>
        </form>
    </BottomSheet>
</template>
