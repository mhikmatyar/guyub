<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import { formatDate, formatRupiah } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Kartu "Iuran jimpitan" di halaman Pengaturan: tarif berlaku, riwayat, dan tambah tarif.
const props = defineProps({
    // { today, go_live_date, last_closed_month, current: {amount, effective_from}|null, history: [{id, amount, effective_from, status}] }
    rates: {
        type: Object,
        required: true,
    },
});

const showForm = ref(props.rates.current === null);

const form = useForm({
    amount: '',
    effective_from: '',
});

const storeUrl = tenantUrl('admin/pengaturan/tarif');
const upcoming = computed(() => props.rates.history.filter((rate) => rate.status === 'upcoming'));

const statusBadges = {
    current: { label: 'Berlaku', tone: 'success' },
    upcoming: { label: 'Akan datang', tone: 'warning' },
    past: { label: 'Lama', tone: 'neutral' },
};

function save() {
    form
        .transform((data) => ({ ...data, amount: String(data.amount).replace(/\D/g, '') }))
        .post(storeUrl, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                showForm.value = false;
            },
        });
}
</script>

<template>
    <AppCard>
        <div class="flex flex-col gap-4">
            <h2 class="text-lg font-extrabold">Iuran jimpitan</h2>

            <dl class="flex flex-col gap-2 text-[15px]">
                <div class="flex justify-between gap-3">
                    <dt class="text-muted">Tarif harian</dt>
                    <dd class="font-extrabold" data-testid="current-rate">
                        {{ rates.current ? formatRupiah(rates.current.amount) : 'Belum diatur' }}
                    </dd>
                </div>
                <div v-if="rates.current" class="flex justify-between gap-3">
                    <dt class="text-muted">Berlaku sejak</dt>
                    <dd class="font-bold">{{ formatDate(rates.current.effective_from) }}</dd>
                </div>
                <div v-for="rate in upcoming" :key="rate.id" class="flex justify-between gap-3">
                    <dt class="text-muted">Mulai {{ formatDate(rate.effective_from) }}</dt>
                    <dd class="font-bold text-warning">{{ formatRupiah(rate.amount) }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-muted">Tanggal mulai pakai Guyub</dt>
                    <dd class="font-bold">{{ rates.go_live_date ? formatDate(rates.go_live_date) : 'Belum diatur' }}</dd>
                </div>
            </dl>

            <p class="text-sm leading-snug text-muted">
                Mengubah tarif berarti menambah tarif baru dengan tanggal berlaku. Perhitungan hari-hari sebelum tanggal itu tidak berubah.
            </p>

            <AppButton v-if="!showForm" variant="secondary" size="sm" @click="showForm = true">Ubah tarif</AppButton>

            <form v-else class="flex flex-col gap-3 rounded-2xl border border-line bg-surface-soft p-3.5" novalidate @submit.prevent="save">
                <AppInput
                    v-model="form.amount"
                    label="Tarif baru per hari (Rp)"
                    name="amount"
                    inputmode="numeric"
                    placeholder="mis. 1000"
                    :error="form.errors.amount"
                />
                <AppInput
                    v-model="form.effective_from"
                    label="Berlaku mulai tanggal"
                    type="date"
                    name="effective_from"
                    :hint="rates.last_closed_month ? `Harus setelah bulan ${rates.last_closed_month} yang sudah tutup buku.` : null"
                    :error="form.errors.effective_from"
                />
                <AppButton type="submit" :loading="form.processing">Simpan Tarif</AppButton>
                <AppButton v-if="rates.current" variant="secondary" size="sm" @click="showForm = false">Batal</AppButton>
            </form>

            <div v-if="rates.history.length > 0" class="flex flex-col gap-2">
                <h3 class="text-[15px] font-bold">Riwayat tarif</h3>
                <ul class="flex flex-col divide-y divide-line rounded-2xl border border-line" data-testid="rate-history">
                    <li v-for="rate in rates.history" :key="rate.id" class="flex items-center justify-between gap-3 px-3.5 py-2.5 text-[15px]">
                        <span class="flex flex-col leading-snug">
                            <span class="font-extrabold">{{ formatRupiah(rate.amount) }}</span>
                            <span class="text-sm text-muted">sejak {{ formatDate(rate.effective_from) }}</span>
                        </span>
                        <AppBadge :tone="statusBadges[rate.status].tone">{{ statusBadges[rate.status].label }}</AppBadge>
                    </li>
                </ul>
            </div>
        </div>
    </AppCard>
</template>
