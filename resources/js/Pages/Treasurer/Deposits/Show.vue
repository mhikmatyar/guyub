<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ChevronLeft, Lock } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import MoneyBig from '@/Components/MoneyBig.vue';
import PhoneScreen from '@/Layouts/PhoneScreen.vue';
import { formatDateDots, formatDateLong, formatNumber, formatRupiah, formatSignedRupiah } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// B2 — Cocokkan setoran (F-05): bendahara mengisi uang fisik yang diterima; bila berbeda dari
// catatan petugas, keterangan selisih wajib. Setelah dikunci, halaman ini menjadi ringkasan.
const props = defineProps({
    // { id, date, status, group, recorded_total, houses_checked, houses, attendees,
    //   received_amount, difference, difference_note, confirmed_at, confirmed_by }
    session: {
        type: Object,
        required: true,
    },
    maxAmount: {
        type: Number,
        required: true,
    },
});

const page = usePage();
const status = computed(() => page.props.flash?.status);
const listUrl = tenantUrl('bendahara/setoran');
const confirmUrl = tenantUrl(`bendahara/setoran/${props.session.id}/konfirmasi`);

const isSubmitted = computed(() => props.session.status === 'submitted');
const isConfirmed = computed(() => props.session.status === 'confirmed');

const form = useForm({ received_amount: null, difference_note: '' });

// Isi kolom uang: hanya angka, ditampilkan dengan titik ribuan.
const amountText = ref('');

function onAmountInput(event) {
    const digits = event.target.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    const amount = digits === '' ? null : Math.min(Number(digits), props.maxAmount);

    form.received_amount = amount;
    amountText.value = amount === null ? '' : formatNumber(amount);
    event.target.value = amountText.value;
}

const difference = computed(() => (form.received_amount === null ? null : form.received_amount - props.session.recorded_total));
const noteMissing = computed(() => difference.value !== null && difference.value !== 0 && form.difference_note.trim() === '');

const blockedReason = computed(() => {
    if (form.received_amount === null) {
        return 'Isi jumlah uang yang diterima';
    }

    return noteMissing.value ? 'Isi keterangan selisih dulu' : null;
});

function differenceText(value) {
    return value < 0 ? 'Uang yang diterima kurang dari catatan.' : 'Uang yang diterima lebih dari catatan.';
}

function submit() {
    const summary =
        difference.value === 0
            ? `Uang diterima ${formatRupiah(form.received_amount)}, cocok dengan catatan.`
            : `Uang diterima ${formatRupiah(form.received_amount)}, selisih ${formatSignedRupiah(difference.value)}.`;

    if (!window.confirm(`${summary}\n\nKunci sesi ini? Setelah dikunci, nominal hanya bisa diubah lewat koreksi.`)) {
        return;
    }

    form.post(confirmUrl, { preserveScroll: true });
}
</script>

<template>
    <PhoneScreen :title="isConfirmed ? 'Setoran terkunci' : 'Cocokkan setoran'">
        <template #top>
            <Link :href="listUrl" class="flex min-h-11 items-center gap-1 text-[15px] font-bold text-muted">
                <ChevronLeft :size="20" :stroke-width="2.2" aria-hidden="true" />
                Setoran
            </Link>
        </template>

        <div class="flex flex-col gap-3.5">
            <div class="px-1">
                <Eyebrow>{{ formatDateDots(session.date) }} · {{ session.group }}</Eyebrow>
                <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]">
                    {{ isConfirmed ? 'Setoran terkunci' : 'Cocokkan setoran' }}
                </h1>
            </div>

            <p v-if="status" role="status" class="rounded-input bg-primary-soft px-3.5 py-2.5 text-[15px] font-bold text-primary-text">{{ status }}</p>

            <AppCard class="!p-[18px]">
                <p class="text-sm font-semibold text-muted">Total catatan petugas</p>
                <p class="mt-1" data-testid="recorded-total"><MoneyBig :amount="session.recorded_total" :size="36" /></p>
                <p class="mt-3 border-t border-dashed border-line-strong pt-2.5 text-[13px] leading-normal text-muted" data-testid="recorded-by">
                    {{ session.attendees.join(', ') || 'Petugas belum dicatat' }} · {{ session.houses_checked }}/{{ session.houses }} rumah
                </p>
            </AppCard>

            <!-- Sesi masih berjalan: belum ada yang bisa dicocokkan. -->
            <p
                v-if="session.status === 'open'"
                role="status"
                class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-3 text-sm leading-normal font-semibold text-warn"
                data-testid="not-submitted"
            >
                Laporan malam ini belum diserahkan petugas. Setoran bisa dicocokkan setelah petugas menekan "Kirim Laporan &amp; Serahkan".
            </p>

            <template v-if="isSubmitted">
                <div class="flex flex-col gap-2">
                    <label for="received-amount" class="text-sm font-bold">Uang fisik yang diterima</label>
                    <div
                        :class="[
                            'flex h-[58px] items-center gap-2.5 rounded-input bg-surface px-4 focus-within:border-[1.5px] focus-within:border-primary',
                            form.errors.received_amount ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                        ]"
                    >
                        <span class="text-[15px] font-bold text-muted" aria-hidden="true">Rp</span>
                        <input
                            id="received-amount"
                            :value="amountText"
                            type="text"
                            inputmode="numeric"
                            autocomplete="off"
                            placeholder="0"
                            class="w-full min-w-0 bg-transparent text-2xl font-extrabold text-ink placeholder:text-muted focus:outline-none"
                            :aria-invalid="form.errors.received_amount ? 'true' : undefined"
                            data-testid="received-input"
                            @input="onAmountInput"
                        />
                    </div>

                    <p v-if="form.errors.received_amount" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                        {{ form.errors.received_amount }}
                    </p>

                    <div v-if="difference !== null && difference !== 0" role="status" class="rounded-input bg-danger-soft px-3.5 py-3" data-testid="difference-box">
                        <p class="text-base font-extrabold text-danger">Selisih {{ formatSignedRupiah(difference) }}</p>
                        <p class="mt-0.5 text-sm text-danger">{{ differenceText(difference) }}</p>
                    </div>
                    <p
                        v-else-if="difference === 0"
                        role="status"
                        class="rounded-input bg-primary-soft px-3.5 py-3 text-[15px] font-bold text-primary-text"
                        data-testid="match-box"
                    >
                        Cocok dengan catatan petugas.
                    </p>
                </div>

                <div v-if="difference !== null && difference !== 0" class="flex flex-col gap-2">
                    <label for="difference-note" class="text-sm font-bold">Keterangan selisih <span class="text-danger">· wajib</span></label>
                    <textarea
                        id="difference-note"
                        v-model="form.difference_note"
                        rows="3"
                        maxlength="500"
                        placeholder="Mis. uang receh tercecer, petugas cek besok pagi."
                        :class="[
                            'min-h-[92px] w-full rounded-input bg-surface px-4 py-3.5 text-[15px] leading-normal text-ink placeholder:text-muted focus:border-[1.5px] focus:border-primary focus:outline-none',
                            form.errors.difference_note ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                        ]"
                        :aria-invalid="form.errors.difference_note ? 'true' : undefined"
                        data-testid="note-input"
                    ></textarea>
                    <p v-if="form.errors.difference_note" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                        {{ form.errors.difference_note }}
                    </p>
                </div>

                <p v-if="form.errors.session" role="alert" class="rounded-input bg-danger-soft px-3.5 py-3 text-sm leading-normal font-semibold text-danger" data-testid="confirm-error">
                    {{ form.errors.session }}
                </p>

                <p class="px-1 text-[13px] leading-normal text-muted">Setelah dikunci, nominal sesi ini hanya bisa diubah lewat koreksi dengan alasan.</p>
            </template>

            <template v-if="isConfirmed">
                <AppCard class="!px-[18px] !py-1" data-testid="confirmed-summary">
                    <dl class="divide-y divide-line text-[15px]">
                        <div class="flex justify-between gap-3 py-3">
                            <dt class="text-muted">Uang diterima</dt>
                            <dd class="font-extrabold" data-testid="received-amount">{{ formatRupiah(session.received_amount) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3 py-3">
                            <dt class="text-muted">Selisih</dt>
                            <dd :class="['font-extrabold', session.difference !== 0 ? 'text-danger' : 'text-primary-text']" data-testid="difference">
                                {{ session.difference === 0 ? 'Cocok' : formatSignedRupiah(session.difference) }}
                            </dd>
                        </div>
                    </dl>
                </AppCard>

                <div v-if="session.difference !== 0" class="rounded-input bg-danger-soft px-3.5 py-3" data-testid="difference-note">
                    <p class="text-sm font-extrabold text-danger">Keterangan selisih</p>
                    <p class="mt-0.5 text-[15px] leading-normal text-danger">{{ session.difference_note }}</p>
                </div>

                <p class="flex items-start gap-2 px-1 text-[13px] leading-normal text-muted" data-testid="locked-note">
                    <Lock :size="15" class="mt-0.5 shrink-0" aria-hidden="true" />
                    <span>
                        Dikunci oleh {{ session.confirmed_by ?? 'bendahara' }} pada {{ formatDateLong(session.confirmed_at) }}. Perubahan hanya lewat koreksi dengan alasan.
                    </span>
                </p>
            </template>
        </div>

        <template v-if="isSubmitted" #footer>
            <AppButton v-if="blockedReason" size="lg" disabled data-testid="confirm-button">{{ blockedReason }}</AppButton>
            <AppButton v-else size="lg" :loading="form.processing" data-testid="confirm-button" @click="submit">Konfirmasi &amp; Kunci Sesi</AppButton>
        </template>
    </PhoneScreen>
</template>
