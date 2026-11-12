<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppPagination from '@/Components/AppPagination.vue';
import BalanceBadge from '@/Components/BalanceBadge.vue';
import EmptyState from '@/Components/EmptyState.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate, formatRupiah, formatSignedBalance } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    // Paginator: data = [{ id, block, number, code, notes,
    //   occupant: { id, name, phone, since, ends_on, balance, status } | null }]
    houses: {
        type: Object,
        required: true,
    },
    // { blok, cari }
    filters: {
        type: Object,
        required: true,
    },
    blocks: {
        type: Array,
        required: true,
    },
    totalHouses: {
        type: Number,
        required: true,
    },
    // "YYYY-MM-DD" hari ini (waktu perumahan)
    today: {
        type: String,
        required: true,
    },
    // Tanggal paling awal yang masih boleh dipakai (sehari setelah bulan terakhir yang tutup buku), atau null
    earliestDate: {
        type: String,
        default: null,
    },
});

const page = usePage();
const indexUrl = tenantUrl('admin/rumah');

/* ---------- Pencarian & filter blok ---------- */

const search = ref(props.filters.cari);
const block = ref(props.filters.blok);
const isFiltered = computed(() => props.filters.cari !== '' || props.filters.blok !== '');

function applyFilters() {
    const query = {};

    if (block.value) {
        query.blok = block.value;
    }

    if (search.value.trim()) {
        query.cari = search.value.trim();
    }

    router.get(indexUrl, query, { preserveState: true, preserveScroll: true, replace: true });
}

function resetFilters() {
    search.value = '';
    block.value = '';
    applyFilters();
}

/* ---------- Panel samping: satu panel untuk empat keperluan ---------- */

// null = tertutup; { mode: 'house-new' | 'house-edit' | 'occupy' | 'replace', house }
const panel = ref(null);
const deleteError = computed(() => page.props.errors?.house);

function closePanel() {
    panel.value = null;
    houseForm.clearErrors();
    occupyForm.clearErrors();
    replaceForm.clearErrors();
}

const saveOptions = { preserveScroll: true, onSuccess: closePanel };

/* ---------- Tambah / ubah / hapus rumah ---------- */

const houseForm = useForm({ block: '', number: '', notes: '' });

function openCreate() {
    closePanel();
    houseForm.block = props.filters.blok || '';
    houseForm.number = '';
    houseForm.notes = '';
    panel.value = { mode: 'house-new', house: null };
}

function openEdit(house) {
    closePanel();
    houseForm.block = house.block;
    houseForm.number = house.number;
    houseForm.notes = house.notes ?? '';
    panel.value = { mode: 'house-edit', house };
}

function saveHouse() {
    if (panel.value.mode === 'house-new') {
        houseForm.post(indexUrl, saveOptions);
    } else {
        houseForm.put(`${indexUrl}/${panel.value.house.id}`, saveOptions);
    }
}

function removeHouse(house) {
    if (!window.confirm(`Hapus rumah ${house.code}? Tindakan ini tidak bisa dibatalkan.`)) {
        return;
    }

    router.delete(`${indexUrl}/${house.id}`, saveOptions);
}

/* ---------- Isi penghuni (rumah kosong) ---------- */

const occupyForm = useForm({ resident_name: '', phone: '', starts_on: '' });

function openOccupy(house) {
    closePanel();
    occupyForm.resident_name = '';
    occupyForm.phone = '';
    occupyForm.starts_on = props.today;
    panel.value = { mode: 'occupy', house };
}

function saveOccupy() {
    occupyForm.post(`${indexUrl}/${panel.value.house.id}/penghuni`, saveOptions);
}

/* ---------- Ganti penghuni / kosongkan ---------- */

const replaceForm = useForm({ ends_on: '', next: 'new', resident_name: '', phone: '', starts_on: '' });

function nextDay(date) {
    const [year, month, day] = date.split('-').map(Number);
    const next = new Date(Date.UTC(year, month - 1, day + 1));

    return next.toISOString().slice(0, 10);
}

function openReplace(house) {
    closePanel();
    replaceForm.ends_on = props.today;
    replaceForm.next = 'new';
    replaceForm.resident_name = '';
    replaceForm.phone = '';
    replaceForm.starts_on = nextDay(props.today);
    panel.value = { mode: 'replace', house };
}

function saveReplace() {
    replaceForm.post(`${indexUrl}/${panel.value.house.id}/ganti-penghuni`, saveOptions);
}

const panelTitle = computed(() => {
    if (panel.value === null) {
        return '';
    }

    return {
        'house-new': 'Tambah rumah',
        'house-edit': `Ubah rumah ${panel.value.house?.code}`,
        occupy: `Isi penghuni ${panel.value.house?.code}`,
        replace: `Ganti penghuni ${panel.value.house?.code}`,
    }[panel.value.mode];
});

const dateHint = computed(() => (props.earliestDate ? `Paling cepat ${formatDate(props.earliestDate)} (bulan sebelumnya sudah tutup buku).` : null));
const choiceClass = (active) => [
    'min-h-11 cursor-pointer rounded-[10px] border-2 px-2 text-sm font-bold',
    active ? 'border-primary bg-primary-soft text-success' : 'border-line-strong bg-surface text-ink',
];
const rowButtonClass = 'flex min-h-11 cursor-pointer items-center rounded-[10px] border border-line-strong bg-surface px-3 text-[13px] font-bold whitespace-nowrap';
</script>

<template>
    <AdminLayout title="Rumah & Penghuni" :subtitle="`${totalHouses} rumah terdaftar`">
        <form class="flex flex-wrap items-end gap-2.5" role="search" @submit.prevent="applyFilters">
            <div class="min-w-0 flex-[1_1_260px]">
                <label for="cari" class="sr-only">Cari rumah</label>
                <input
                    id="cari"
                    v-model="search"
                    type="search"
                    name="cari"
                    placeholder="Cari nomor rumah atau penghuni"
                    class="h-12 w-full rounded-xl border-2 border-line-strong bg-surface px-3.5 text-[15px]"
                />
            </div>

            <div>
                <label for="blok" class="sr-only">Blok</label>
                <select
                    id="blok"
                    v-model="block"
                    name="blok"
                    class="h-12 rounded-xl border-2 border-line-strong bg-surface px-3 text-[15px]"
                    @change="applyFilters"
                >
                    <option value="">Semua blok</option>
                    <option v-for="item in blocks" :key="item" :value="item">Blok {{ item }}</option>
                </select>
            </div>

            <div class="w-24">
                <AppButton type="submit" variant="secondary" size="sm">Cari</AppButton>
            </div>

            <Link
                :href="`${indexUrl}/import`"
                class="flex min-h-12 items-center rounded-input border-2 border-primary bg-surface px-4 text-base font-extrabold text-primary"
            >
                Import Excel
            </Link>

            <!-- Tautan biasa (bukan Link Inertia): mengunduh PDF stiker QR, ikut filter blok bila dipilih (T-69). -->
            <a
                :href="`${indexUrl}/stiker-qr${filters.blok ? `?blok=${encodeURIComponent(filters.blok)}` : ''}`"
                class="flex min-h-12 items-center rounded-input border-2 border-primary bg-surface px-4 text-base font-extrabold text-primary"
                data-testid="sticker-link"
            >
                Cetak stiker QR{{ filters.blok ? ` Blok ${filters.blok}` : '' }}
            </a>

            <div class="w-44">
                <AppButton size="sm" @click="openCreate">+ Tambah rumah</AppButton>
            </div>
        </form>

        <p v-if="deleteError" role="alert" class="rounded-xl bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
            {{ deleteError }}
        </p>

        <div class="flex flex-wrap items-start gap-4">
            <section
                v-if="panel !== null"
                class="order-first flex min-w-0 flex-[1_1_300px] flex-col gap-3 rounded-[18px] border-2 border-primary bg-surface p-[18px] lg:order-last"
                data-testid="side-panel"
            >
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-[17px] font-extrabold">{{ panelTitle }}</h2>
                    <button
                        type="button"
                        aria-label="Tutup panel"
                        class="flex size-11 cursor-pointer items-center justify-center rounded-[10px] border border-line-strong bg-surface"
                        @click="closePanel"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true">
                            <path d="M18 6 6 18M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Tambah / ubah rumah -->
                <form v-if="panel.mode === 'house-new' || panel.mode === 'house-edit'" class="flex flex-col gap-3" novalidate data-testid="house-form" @submit.prevent="saveHouse">
                    <div class="grid grid-cols-2 gap-3">
                        <AppInput v-model="houseForm.block" label="Blok" name="block" maxlength="10" placeholder="mis. A" :error="houseForm.errors.block" />
                        <AppInput v-model="houseForm.number" label="Nomor" name="number" maxlength="10" placeholder="mis. 07" :error="houseForm.errors.number" />
                    </div>
                    <AppInput
                        v-model="houseForm.notes"
                        label="Catatan (boleh kosong)"
                        name="notes"
                        maxlength="500"
                        placeholder="mis. rumah pojok dekat pos"
                        :error="houseForm.errors.notes"
                    />
                    <AppButton type="submit" :loading="houseForm.processing">
                        {{ panel.mode === 'house-new' ? 'Simpan Rumah' : 'Simpan Perubahan' }}
                    </AppButton>
                </form>

                <!-- Isi penghuni di rumah kosong -->
                <form v-else-if="panel.mode === 'occupy'" class="flex flex-col gap-3" novalidate data-testid="occupy-form" @submit.prevent="saveOccupy">
                    <p class="text-sm leading-snug text-muted">Penghuni baru mulai dari saldo 0. Kewajiban jimpitan dihitung sejak tanggal mulai menghuni.</p>
                    <AppInput v-model="occupyForm.resident_name" label="Nama penghuni" name="resident_name" maxlength="100" placeholder="mis. Pak Dodi" :error="occupyForm.errors.resident_name" />
                    <AppInput v-model="occupyForm.phone" label="No. HP (boleh kosong)" type="tel" name="phone" inputmode="tel" placeholder="08xx" :error="occupyForm.errors.phone" />
                    <AppInput v-model="occupyForm.starts_on" label="Mulai menghuni" type="date" name="starts_on" :hint="dateHint" :error="occupyForm.errors.starts_on" />
                    <AppButton type="submit" :loading="occupyForm.processing">Simpan Penghuni</AppButton>
                </form>

                <!-- Ganti penghuni / kosongkan -->
                <form v-else class="flex flex-col gap-3" novalidate data-testid="replace-form" @submit.prevent="saveReplace">
                    <div class="flex flex-col gap-1 rounded-xl bg-background p-3 text-sm">
                        <span class="font-bold">Penghuni lama: {{ panel.house.occupant.name }}</span>
                        <span>
                            Saldo saat ini: <strong>{{ formatSignedBalance(panel.house.occupant.balance) }}</strong>
                        </span>
                        <span class="text-[13px] leading-snug text-muted">
                            Saldo atau tunggakan ini ditutup dan tetap tercatat atas nama penghuni lama. Penghuni baru mulai dari 0.
                        </span>
                    </div>

                    <AppInput v-model="replaceForm.ends_on" label="Tanggal keluar penghuni lama" type="date" name="ends_on" :hint="dateHint" :error="replaceForm.errors.ends_on" />

                    <fieldset class="flex flex-col gap-1.5">
                        <legend class="mb-1.5 text-[15px] font-bold">Setelah itu rumah</legend>
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" :aria-pressed="replaceForm.next === 'new'" :class="choiceClass(replaceForm.next === 'new')" @click="replaceForm.next = 'new'">
                                Ada penghuni baru
                            </button>
                            <button type="button" :aria-pressed="replaceForm.next === 'vacant'" :class="choiceClass(replaceForm.next === 'vacant')" @click="replaceForm.next = 'vacant'">
                                Kosong dulu
                            </button>
                        </div>
                    </fieldset>

                    <template v-if="replaceForm.next === 'new'">
                        <AppInput v-model="replaceForm.resident_name" label="Nama penghuni baru" name="resident_name" maxlength="100" placeholder="mis. Pak Dodi" :error="replaceForm.errors.resident_name" />
                        <AppInput v-model="replaceForm.phone" label="No. HP (boleh kosong)" type="tel" name="phone" inputmode="tel" placeholder="08xx" :error="replaceForm.errors.phone" />
                        <AppInput v-model="replaceForm.starts_on" label="Mulai menghuni" type="date" name="starts_on" :error="replaceForm.errors.starts_on" />
                    </template>
                    <p v-else class="text-sm leading-snug text-muted">Selama kosong, rumah ini tidak dikenai kewajiban jimpitan.</p>

                    <AppButton type="submit" :loading="replaceForm.processing">
                        {{ replaceForm.next === 'new' ? 'Simpan Pergantian' : 'Kosongkan Rumah' }}
                    </AppButton>
                </form>
            </section>

            <div class="min-w-0 flex-[999_1_520px]">
                <EmptyState
                    v-if="houses.data.length === 0"
                    :message="isFiltered ? 'Tidak ada rumah yang cocok' : 'Belum ada rumah'"
                    :description="isFiltered ? 'Coba kata kunci atau blok lain.' : 'Tambahkan rumah pertama dengan tombol + Tambah rumah.'"
                >
                    <AppButton v-if="isFiltered" variant="secondary" size="sm" @click="resetFilters">Tampilkan semua rumah</AppButton>
                </EmptyState>

                <div v-else class="flex flex-col gap-3">
                    <div class="overflow-x-auto rounded-[18px] border border-line bg-surface">
                        <table class="w-full min-w-[820px] text-left text-sm">
                            <thead class="bg-surface-2 font-mono text-[11px] tracking-[0.12em] text-muted uppercase">
                                <tr>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Rumah</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Penghuni</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Sejak</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Status</th>
                                    <th scope="col" class="px-3 py-2.5 text-right font-medium">Saldo</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="house in houses.data"
                                    :key="house.id"
                                    :class="['border-t border-table-line', house.occupant ? '' : 'bg-surface-soft']"
                                    data-testid="house-row"
                                >
                                    <td class="px-3 py-2 whitespace-nowrap">
                                        <span class="font-bold">{{ house.code }}</span>
                                        <span v-if="house.notes" class="block max-w-[160px] truncate text-[13px] text-muted" :title="house.notes">{{ house.notes }}</span>
                                    </td>
                                    <td class="px-3 py-2">{{ house.occupant?.name ?? '—' }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap text-muted">
                                        {{ house.occupant ? formatDate(house.occupant.since) : '—' }}
                                        <span v-if="house.occupant?.ends_on" class="block text-[13px]">keluar {{ formatDate(house.occupant.ends_on) }}</span>
                                    </td>
                                    <td class="px-3 py-2"><BalanceBadge :status="house.occupant ? house.occupant.status : 'vacant'" /></td>
                                    <td class="px-3 py-2 text-right font-bold whitespace-nowrap" :title="house.occupant ? formatRupiah(house.occupant.balance) : ''">
                                        {{ house.occupant ? formatSignedBalance(house.occupant.balance) : '—' }}
                                    </td>
                                    <td class="px-3 py-1.5">
                                        <div class="flex gap-1.5">
                                            <button v-if="!house.occupant" type="button" :class="rowButtonClass" :aria-label="`Isi penghuni ${house.code}`" @click="openOccupy(house)">
                                                Isi penghuni
                                            </button>
                                            <button
                                                v-else-if="!house.occupant.ends_on"
                                                type="button"
                                                :class="rowButtonClass"
                                                :aria-label="`Ganti atau kosongkan ${house.code}`"
                                                @click="openReplace(house)"
                                            >
                                                Ganti / kosongkan
                                            </button>
                                            <Link :href="`${indexUrl}/${house.id}`" :class="rowButtonClass" :aria-label="`Riwayat rumah ${house.code}`">Riwayat</Link>
                                            <button type="button" :class="rowButtonClass" :aria-label="`Ubah rumah ${house.code}`" @click="openEdit(house)">Ubah</button>
                                            <button type="button" :class="[rowButtonClass, 'text-danger']" :aria-label="`Hapus rumah ${house.code}`" @click="removeHouse(house)">
                                                Hapus
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <AppPagination :paginator="houses" noun="rumah" />
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
