<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import BalanceBadge from '@/Components/BalanceBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate, formatRupiah, formatSignedBalance } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    // { id, code, notes }
    house: {
        type: Object,
        required: true,
    },
    today: {
        type: String,
        required: true,
    },
    // Terbaru di atas: [{ id, name, phone, starts_on, ends_on, is_current, is_upcoming,
    //   opening_balance, contributed, obligation, balance, status }]
    occupancies: {
        type: Array,
        required: true,
    },
    // PIN baru yang hanya tampil sekali: { code, pin } atau null.
    newPin: {
        type: Object,
        default: null,
    },
});

const listUrl = tenantUrl('admin/rumah');

/* ---------- PIN cek rumah untuk warga (F-12) ---------- */

const pinForm = useForm({});

function issuePin() {
    if (props.house.hasPin && !window.confirm('PIN lama akan langsung tidak berlaku. Buat PIN baru?')) {
        return;
    }

    pinForm.post(tenantUrl(`admin/rumah/${props.house.id}/pin`), { preserveScroll: true });
}
const current = computed(() => props.occupancies.find((occupancy) => occupancy.is_current) ?? null);

/* ---------- Ubah nama / HP penghuni ---------- */

const editingId = ref(null);
const form = useForm({ resident_name: '', phone: '' });

function openEdit(occupancy) {
    form.clearErrors();
    form.resident_name = occupancy.name;
    form.phone = occupancy.phone ?? '';
    editingId.value = occupancy.id;
}

function save() {
    form.put(tenantUrl(`admin/penghuni/${editingId.value}`), {
        preserveScroll: true,
        onSuccess: () => (editingId.value = null),
    });
}

function periodLabel(occupancy) {
    if (occupancy.is_upcoming) {
        return { text: 'Akan datang', tone: 'warning' };
    }

    return occupancy.is_current ? { text: 'Sekarang', tone: 'success' } : { text: 'Sudah keluar', tone: 'neutral' };
}
</script>

<template>
    <AdminLayout :title="`Rumah ${house.code}`" :subtitle="house.notes ?? 'Riwayat penghuni dan saldo iuran jimpitan'">
        <Link :href="listUrl" class="self-start text-[15px] font-bold text-primary underline">‹ Kembali ke daftar rumah</Link>

        <AppCard data-testid="house-pin-card">
            <div class="flex flex-col gap-3">
                <div class="flex flex-col gap-0.5">
                    <span class="text-[13px] font-bold text-muted">PIN CEK RUMAH UNTUK WARGA</span>
                    <p class="text-[15px]">
                        <template v-if="house.hasPin">PIN aktif, dibuat {{ house.pinSetAt }}.</template>
                        <template v-else>Belum ada PIN. Warga belum bisa cek rumah ini.</template>
                    </p>
                </div>

                <div v-if="newPin" class="rounded-xl border border-primary bg-surface p-4" data-testid="house-pin-new">
                    <p class="text-sm text-muted">PIN baru untuk {{ newPin.code }} (catat sekarang, tidak ditampilkan lagi):</p>
                    <p class="font-mono text-3xl font-extrabold tracking-[0.2em]">{{ newPin.pin }}</p>
                </div>

                <AppButton :loading="pinForm.processing" data-testid="house-pin-issue" class="self-start" @click="issuePin">
                    {{ house.hasPin ? 'Ganti PIN' : 'Buat PIN' }}
                </AppButton>
            </div>
        </AppCard>

        <AppCard v-if="current" data-testid="current-occupant">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex flex-col gap-0.5">
                    <span class="text-[13px] font-bold text-muted">PENGHUNI SEKARANG</span>
                    <span class="text-xl font-extrabold">{{ current.name }}</span>
                    <span class="text-[15px] text-muted">
                        Sejak {{ formatDate(current.starts_on) }}<template v-if="current.phone"> · {{ current.phone }}</template>
                    </span>
                </div>
                <div class="flex flex-col items-end gap-1">
                    <BalanceBadge :status="current.status" />
                    <span class="text-2xl font-extrabold" :title="formatRupiah(current.balance)">{{ formatSignedBalance(current.balance) }}</span>
                </div>
            </div>
        </AppCard>
        <EmptyState v-else message="Rumah ini sedang tidak berpenghuni" description="Selama kosong, rumah ini tidak dikenai kewajiban jimpitan." />

        <section class="flex flex-col gap-2">
            <h2 class="text-lg font-extrabold">Riwayat penghunian</h2>

            <EmptyState v-if="occupancies.length === 0" message="Belum ada riwayat penghuni" />

            <div v-else class="overflow-x-auto rounded-[18px] border border-line bg-surface">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-surface-2 font-mono text-[11px] tracking-[0.12em] text-muted uppercase">
                        <tr>
                            <th scope="col" class="px-3 py-2.5 font-medium">Penghuni</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Masuk</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Keluar</th>
                            <th scope="col" class="px-3 py-2.5 text-right font-medium">Setor</th>
                            <th scope="col" class="px-3 py-2.5 text-right font-medium">Kewajiban</th>
                            <th scope="col" class="px-3 py-2.5 text-right font-medium">Saldo akhir</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="occupancy in occupancies" :key="occupancy.id" class="border-t border-table-line align-top" data-testid="occupancy-row">
                            <td class="px-3 py-2">
                                <span class="font-bold">{{ occupancy.name }}</span>
                                <span v-if="occupancy.phone" class="block text-[13px] text-muted">{{ occupancy.phone }}</span>
                                <AppBadge :tone="periodLabel(occupancy).tone" class="mt-1">{{ periodLabel(occupancy).text }}</AppBadge>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">{{ formatDate(occupancy.starts_on) }}</td>
                            <td class="px-3 py-2 whitespace-nowrap">{{ occupancy.ends_on ? formatDate(occupancy.ends_on) : '—' }}</td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">{{ formatRupiah(occupancy.contributed) }}</td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">{{ formatRupiah(occupancy.obligation) }}</td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                <span class="block font-extrabold">{{ formatSignedBalance(occupancy.balance) }}</span>
                                <BalanceBadge :status="occupancy.status" />
                            </td>
                            <td class="px-3 py-1.5">
                                <button
                                    type="button"
                                    class="min-h-11 cursor-pointer rounded-[10px] border border-line-strong bg-surface px-3 text-[13px] font-bold whitespace-nowrap"
                                    :aria-label="`Ubah data ${occupancy.name}`"
                                    @click="openEdit(occupancy)"
                                >
                                    Ubah nama / HP
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="text-sm text-muted">
                Saldo penghuni yang sudah keluar membeku sejak tanggal keluarnya dan tetap tercatat atas namanya. Saldo dihitung per {{ formatDate(today) }}.
            </p>
        </section>

        <form
            v-if="editingId !== null"
            class="flex max-w-md flex-col gap-3 rounded-[18px] border-2 border-primary bg-surface p-[18px]"
            novalidate
            data-testid="resident-form"
            @submit.prevent="save"
        >
            <h2 class="text-[17px] font-extrabold">Ubah data penghuni</h2>
            <AppInput v-model="form.resident_name" label="Nama penghuni" name="resident_name" maxlength="100" :error="form.errors.resident_name" />
            <AppInput v-model="form.phone" label="No. HP (boleh kosong)" type="tel" name="phone" inputmode="tel" placeholder="08xx" :error="form.errors.phone" />
            <AppButton type="submit" :loading="form.processing">Simpan Perubahan</AppButton>
            <AppButton variant="secondary" size="sm" @click="editingId = null">Batal</AppButton>
        </form>
    </AdminLayout>
</template>
