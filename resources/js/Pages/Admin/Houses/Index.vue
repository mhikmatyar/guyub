<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppPagination from '@/Components/AppPagination.vue';
import EmptyState from '@/Components/EmptyState.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    // Paginator: data = [{ id, block, number, code, notes, occupant: { name, since } | null }]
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

/* ---------- Tambah / ubah rumah ---------- */

const editing = ref(null); // null = panel tertutup, 'new' = tambah, selain itu = rumah yang diubah
const form = useForm({ block: '', number: '', notes: '' });
const deleteError = computed(() => page.props.errors?.house);

function openCreate() {
    editing.value = 'new';
    form.clearErrors();
    form.block = props.filters.blok || '';
    form.number = '';
    form.notes = '';
}

function openEdit(house) {
    editing.value = house;
    form.clearErrors();
    form.block = house.block;
    form.number = house.number;
    form.notes = house.notes ?? '';
}

function closeForm() {
    editing.value = null;
    form.clearErrors();
}

function save() {
    const options = { preserveScroll: true, onSuccess: closeForm };

    if (editing.value === 'new') {
        form.post(indexUrl, options);
    } else {
        form.put(`${indexUrl}/${editing.value.id}`, options);
    }
}

function remove(house) {
    if (!window.confirm(`Hapus rumah ${house.code}? Tindakan ini tidak bisa dibatalkan.`)) {
        return;
    }

    router.delete(`${indexUrl}/${house.id}`, { preserveScroll: true, onSuccess: closeForm });
}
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

            <div class="w-44">
                <AppButton size="sm" @click="openCreate">+ Tambah rumah</AppButton>
            </div>
        </form>

        <p v-if="deleteError" role="alert" class="rounded-xl bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
            {{ deleteError }}
        </p>

        <div class="flex flex-wrap items-start gap-4">
            <form
                v-if="editing !== null"
                class="order-first flex min-w-0 flex-[1_1_300px] flex-col gap-3 rounded-[18px] border-2 border-primary bg-surface p-[18px] lg:order-last"
                novalidate
                data-testid="house-form"
                @submit.prevent="save"
            >
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-[17px] font-extrabold">{{ editing === 'new' ? 'Tambah rumah' : `Ubah rumah ${editing.code}` }}</h2>
                    <button
                        type="button"
                        aria-label="Tutup panel"
                        class="flex size-11 cursor-pointer items-center justify-center rounded-[10px] border border-line-strong bg-surface"
                        @click="closeForm"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true">
                            <path d="M18 6 6 18M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <AppInput v-model="form.block" label="Blok" name="block" maxlength="10" placeholder="mis. A" :error="form.errors.block" />
                    <AppInput v-model="form.number" label="Nomor" name="number" maxlength="10" placeholder="mis. 07" :error="form.errors.number" />
                </div>
                <AppInput
                    v-model="form.notes"
                    label="Catatan (boleh kosong)"
                    name="notes"
                    maxlength="500"
                    placeholder="mis. rumah pojok dekat pos"
                    :error="form.errors.notes"
                />

                <AppButton type="submit" :loading="form.processing">{{ editing === 'new' ? 'Simpan Rumah' : 'Simpan Perubahan' }}</AppButton>
            </form>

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
                        <table class="w-full min-w-[640px] text-left text-sm">
                            <thead class="bg-table-head text-[13px]">
                                <tr>
                                    <th scope="col" class="px-3 py-2.5 font-bold">Rumah</th>
                                    <th scope="col" class="px-3 py-2.5 font-bold">Penghuni</th>
                                    <th scope="col" class="px-3 py-2.5 font-bold">Sejak</th>
                                    <th scope="col" class="px-3 py-2.5 font-bold">Status</th>
                                    <th scope="col" class="px-3 py-2.5 font-bold">Catatan</th>
                                    <th scope="col" class="px-3 py-2.5 font-bold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="house in houses.data" :key="house.id" class="border-t border-table-line" data-testid="house-row">
                                    <td class="px-3 py-2 font-bold whitespace-nowrap">{{ house.code }}</td>
                                    <td class="px-3 py-2">{{ house.occupant?.name ?? '—' }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap text-muted">{{ house.occupant ? formatDate(house.occupant.since) : '—' }}</td>
                                    <td class="px-3 py-2">
                                        <AppBadge :tone="house.occupant ? 'success' : 'neutral'">
                                            {{ house.occupant ? 'Berpenghuni' : 'Tidak berpenghuni' }}
                                        </AppBadge>
                                    </td>
                                    <td class="max-w-[220px] truncate px-3 py-2 text-muted" :title="house.notes ?? ''">{{ house.notes ?? '' }}</td>
                                    <td class="px-3 py-1.5">
                                        <div class="flex gap-1.5">
                                            <button
                                                type="button"
                                                class="min-h-11 cursor-pointer rounded-[10px] border border-line-strong bg-surface px-3 text-[13px] font-bold"
                                                :aria-label="`Ubah rumah ${house.code}`"
                                                @click="openEdit(house)"
                                            >
                                                Ubah
                                            </button>
                                            <button
                                                type="button"
                                                class="min-h-11 cursor-pointer rounded-[10px] border border-line-strong bg-surface px-3 text-[13px] font-bold text-danger"
                                                :aria-label="`Hapus rumah ${house.code}`"
                                                @click="remove(house)"
                                            >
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
