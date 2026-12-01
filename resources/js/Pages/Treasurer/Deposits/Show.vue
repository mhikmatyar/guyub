<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ChevronLeft, Lock } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import CorrectionHistory from '@/Components/CorrectionHistory.vue';
import CorrectionSheet from '@/Components/CorrectionSheet.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import MoneyInput from '@/Components/MoneyInput.vue';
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
    // Catatan per rumah malam itu: [{ block, houses: [{ id, code, resident, amount }] }]
    blocks: {
        type: Array,
        default: () => [],
    },
    // Riwayat koreksi sesi ini (lihat CorrectionHistory)
    corrections: {
        type: Array,
        default: () => [],
    },
    maxReason: {
        type: Number,
        default: 255,
    },
});

const page = usePage();
const status = computed(() => page.props.flash?.status);
const listUrl = tenantUrl('bendahara/setoran');
const confirmUrl = tenantUrl(`bendahara/setoran/${props.session.id}/konfirmasi`);
const submitOnBehalfUrl = tenantUrl(`bendahara/setoran/${props.session.id}/serah`);
// Bendahara menyerahkan sesi atas nama kelompok bila petugas lupa (T-71). Syarat sama dengan petugas.
const submitForm = useForm({});

function submitOnBehalf() {
    if (!window.confirm('Serahkan sesi ini atas nama kelompok? Setelah diserahkan, petugas tidak bisa mengubah catatannya lagi.')) {
        return;
    }

    submitForm.post(submitOnBehalfUrl, { preserveScroll: true });
}

const isSubmitted = computed(() => props.session.status === 'submitted');
const isConfirmed = computed(() => props.session.status === 'confirmed');

const form = useForm({ received_amount: null, difference_note: '' });

/* ---------- Koreksi (F-10) ---------- */

const correctionOpen = ref(false);
const correctionTarget = ref(null);

function correctHouse(house) {
    correctionTarget.value = {
        url: tenantUrl(`bendahara/koreksi/setoran/${house.id}`),
        title: `Koreksi ${house.code}`,
        subtitle: `Catatan ronda ${house.code} · ${house.resident}.`,
        amount: house.amount,
        allowZero: true,
    };
    correctionOpen.value = true;
}

function correctReceived() {
    correctionTarget.value = {
        url: tenantUrl(`bendahara/koreksi/sesi/${props.session.id}`),
        title: 'Koreksi uang diterima',
        subtitle: 'Uang fisik yang diterima dari petugas malam ini.',
        amount: props.session.received_amount,
        allowZero: true,
    };
    correctionOpen.value = true;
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
    <PhoneScreen :title="isConfirmed ? 'Setoran terkunci' : 'Cocokkan setoran'" brand>
        <template #top>
            <Link :href="listUrl" class="flex min-h-11 items-center gap-1 text-[15px] font-bold text-muted">
                <ChevronLeft :size="20" :stroke-width="2.2" aria-hidden="true" />
                Setoran
            </Link>
        </template>

        <div class="flex flex-col gap-3.5">
            <div class="px-1">
                <Eyebrow>{{ formatDateDots(session.date) }} · {{ session.group }}</Eyebrow>
                <h1 class="mt-1 text-[26px] leading-tight font-extrabold tracking-[-0.03em]">
                    {{ isConfirmed ? 'Setoran terkunci' : 'Cocokkan setoran' }}
                </h1>
            </div>

            <p v-if="status" role="status" class="rounded-input bg-primary-soft px-3.5 py-2.5 text-[15px] font-bold text-primary-text">{{ status }}</p>

            <AppCard class="!p-[18px]">
                <div class="flex items-baseline justify-between gap-3">
                    <p class="text-[15px] font-semibold text-muted">Total catatan petugas</p>
                    <p class="text-[22px] font-extrabold" data-testid="recorded-total">{{ formatRupiah(session.recorded_total) }}</p>
                </div>
                <p class="mt-3 border-t border-dashed border-line-strong pt-2.5 text-[13px] leading-normal text-muted" data-testid="recorded-by">
                    {{ session.attendees.join(', ') || 'Petugas belum dicatat' }} · {{ session.houses_checked }}/{{ session.houses }} rumah
                </p>
            </AppCard>

            <!-- Sesi masih berjalan: belum ada yang bisa dicocokkan. -->
            <div v-if="session.status === 'open'" class="flex flex-col gap-3">
                <p
                    role="status"
                    class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-3 text-sm leading-normal font-semibold text-warn"
                    data-testid="not-submitted"
                >
                    Laporan malam ini belum diserahkan petugas. Setoran bisa dicocokkan setelah petugas menekan "Kirim Laporan &amp; Serahkan", atau bendahara bisa menyerahkannya di bawah ini bila petugas lupa.
                </p>

                <AppButton size="lg" :loading="submitForm.processing" data-testid="submit-on-behalf" @click="submitOnBehalf">
                    Serahkan atas nama kelompok
                </AppButton>

                <p v-if="submitForm.errors.session" role="alert" class="rounded-input bg-danger-soft px-3.5 py-3 text-sm leading-normal font-semibold text-danger" data-testid="submit-on-behalf-error">
                    {{ submitForm.errors.session }}
                </p>
            </div>

            <template v-if="isSubmitted">
                <div class="flex flex-col gap-2">
                    <label for="received-amount" class="text-sm font-bold">Uang fisik yang diterima</label>
                    <MoneyInput
                        id="received-amount"
                        v-model="form.received_amount"
                        :max="maxAmount"
                        :invalid="!!form.errors.received_amount"
                        data-testid="received-input"
                    />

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
                    <input
                        id="difference-note"
                        v-model="form.difference_note"
                        type="text"
                        maxlength="500"
                        placeholder="Misalnya: kurang Rp 1.000, sudah dicek ulang"
                        :class="[
                            'h-14 w-full rounded-input bg-surface px-4 text-[15px] text-ink placeholder:text-muted focus:border-[1.5px] focus:border-primary focus:outline-none',
                            form.errors.difference_note ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                        ]"
                        :aria-invalid="form.errors.difference_note ? 'true' : undefined"
                        data-testid="note-input"
                    />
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

                <AppButton variant="secondary" size="sm" data-testid="correct-received" @click="correctReceived">Koreksi Uang Diterima</AppButton>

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

            <template v-if="blocks.length > 0 && (isSubmitted || isConfirmed)">
                <div class="px-1">
                    <Eyebrow as="h2">Catatan per rumah</Eyebrow>
                    <p class="mt-1 text-[13px] leading-normal text-muted">Ketuk rumah untuk mengoreksi nominalnya. Koreksi mengubah saldo penghuni, bukan uang kas.</p>
                </div>

                <AppCard v-for="block in blocks" :key="block.block" class="!px-[18px] !py-1" data-testid="house-block">
                    <p class="border-b border-line py-2.5 text-sm font-extrabold">Blok {{ block.block }}</p>
                    <ul class="divide-y divide-line">
                        <li v-for="house in block.houses" :key="house.id">
                            <button type="button" class="flex min-h-12 w-full cursor-pointer items-center justify-between gap-3 py-2 text-left" data-testid="house-row" @click="correctHouse(house)">
                                <span class="min-w-0 truncate text-[15px]">
                                    <b>{{ house.code }}</b> <span class="text-muted">· {{ house.resident }}</span>
                                </span>
                                <span :class="['shrink-0 font-mono text-sm font-semibold', house.amount > 0 ? 'text-ink' : 'text-muted']">
                                    {{ house.amount > 0 ? formatNumber(house.amount) : 'Kosong' }}
                                </span>
                            </button>
                        </li>
                    </ul>
                </AppCard>
            </template>

            <CorrectionHistory :corrections="corrections" />
        </div>

        <CorrectionSheet v-model:open="correctionOpen" :target="correctionTarget" :max-amount="maxAmount" :max-reason="maxReason" />

        <template v-if="isSubmitted" #footer>
            <AppButton v-if="blockedReason" size="lg" disabled data-testid="confirm-button">{{ blockedReason }}</AppButton>
            <AppButton v-else size="lg" :loading="form.processing" data-testid="confirm-button" @click="submit">Konfirmasi &amp; Kunci Sesi</AppButton>
        </template>
    </PhoneScreen>
</template>
