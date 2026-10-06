<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import EmptyState from '@/Components/EmptyState.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    today: {
        type: String,
        required: true,
    },
    // Urut tampil: [{ id, name, is_active, is_system, transactions_count }]
    categories: {
        type: Array,
        required: true,
    },
    // Terbaru di atas: [{ id, body, effective_from, status: 'current' | 'upcoming' | 'past' }]
    policyNotes: {
        type: Array,
        required: true,
    },
});

const categoryUrl = tenantUrl('admin/kategori');
const noteUrl = tenantUrl('admin/catatan-kebijakan');

/* ---------- Kategori ---------- */

const addForm = useForm({ name: '' });

function add() {
    addForm.post(categoryUrl, { preserveScroll: true, onSuccess: () => addForm.reset() });
}

const editingId = ref(null);
const editForm = useForm({ name: '' });

function openEdit(category) {
    editForm.clearErrors();
    editForm.name = category.name;
    editingId.value = category.id;
}

function saveName(category) {
    editForm
        .transform((data) => ({ ...data, is_active: category.is_active }))
        .put(`${categoryUrl}/${category.id}`, { preserveScroll: true, onSuccess: () => (editingId.value = null) });
}

function setActive(category, isActive) {
    if (!isActive && !window.confirm(`Nonaktifkan kategori ${category.name}? Kategori ini tidak bisa dipilih lagi untuk pengeluaran baru. Transaksi lama tidak berubah.`)) {
        return;
    }

    router.put(`${categoryUrl}/${category.id}`, { name: category.name, is_active: isActive }, { preserveScroll: true });
}

function move(index, step) {
    const ids = props.categories.map((category) => category.id);
    const target = index + step;

    [ids[index], ids[target]] = [ids[target], ids[index]];

    router.put(`${categoryUrl}/urutan`, { ids }, { preserveScroll: true });
}

/* ---------- Catatan kebijakan ---------- */

const noteForm = useForm({ body: '', effective_from: props.today });
const showNoteForm = ref(props.policyNotes.length === 0);
const currentNote = computed(() => props.policyNotes.find((note) => note.status === 'current') ?? null);

function saveNote() {
    noteForm.post(noteUrl, {
        preserveScroll: true,
        onSuccess: () => {
            noteForm.reset();
            showNoteForm.value = false;
        },
    });
}

const statusBadges = {
    current: { label: 'Berlaku', tone: 'success' },
    upcoming: { label: 'Akan datang', tone: 'warning' },
    past: { label: 'Lama', tone: 'neutral' },
};

const rowButtonClass = 'flex min-h-11 cursor-pointer items-center rounded-[10px] border border-line-strong bg-surface px-3 text-[13px] font-bold whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-40';
</script>

<template>
    <AdminLayout title="Kategori & Kebijakan" subtitle="Kategori pengeluaran kas dan catatan kebijakan pemakaian dana">
        <div class="grid items-start gap-4 lg:grid-cols-2">
            <AppCard data-testid="category-card">
                <div class="flex flex-col gap-3">
                    <h2 class="text-lg font-extrabold">Kategori pengeluaran</h2>
                    <p class="text-sm leading-snug text-muted">
                        Dipilih bendahara saat mencatat pengeluaran, dan menjadi dasar rekap pemakaian dana. Kategori tidak dihapus, hanya dinonaktifkan,
                        supaya transaksi lama tetap berkategori.
                    </p>

                    <EmptyState v-if="categories.length === 0" message="Belum ada kategori" description="Tambahkan kategori pertama di bawah ini." />

                    <ul v-else class="flex flex-col divide-y divide-line rounded-2xl border border-line">
                        <li v-for="(category, index) in categories" :key="category.id" class="flex flex-col gap-2 px-3 py-2.5" data-testid="category-row">
                            <form v-if="editingId === category.id" class="flex flex-col gap-2" novalidate data-testid="rename-form" @submit.prevent="saveName(category)">
                                <AppInput v-model="editForm.name" label="Nama kategori" name="name" maxlength="60" :error="editForm.errors.name" />
                                <div class="grid grid-cols-2 gap-2">
                                    <AppButton type="submit" size="sm" :loading="editForm.processing">Simpan</AppButton>
                                    <AppButton variant="secondary" size="sm" @click="editingId = null">Batal</AppButton>
                                </div>
                            </form>

                            <template v-else>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="flex min-w-0 flex-col leading-snug">
                                        <span :class="['text-[15px] font-bold', category.is_active ? '' : 'text-muted line-through']">{{ category.name }}</span>
                                        <span class="text-[13px] text-muted">
                                            {{ category.transactions_count }} transaksi<template v-if="category.is_system"> · dipakai untuk cicilan pinjaman</template>
                                        </span>
                                    </span>
                                    <AppBadge :tone="category.is_active ? 'success' : 'neutral'">{{ category.is_active ? 'Aktif' : 'Nonaktif' }}</AppBadge>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button" :class="rowButtonClass" :disabled="index === 0" :aria-label="`Naikkan ${category.name}`" @click="move(index, -1)">↑ Naik</button>
                                    <button
                                        type="button"
                                        :class="rowButtonClass"
                                        :disabled="index === categories.length - 1"
                                        :aria-label="`Turunkan ${category.name}`"
                                        @click="move(index, 1)"
                                    >
                                        ↓ Turun
                                    </button>
                                    <template v-if="!category.is_system">
                                        <button type="button" :class="rowButtonClass" :aria-label="`Ubah nama ${category.name}`" @click="openEdit(category)">Ubah nama</button>
                                        <button
                                            v-if="category.is_active"
                                            type="button"
                                            :class="[rowButtonClass, 'text-danger']"
                                            :aria-label="`Nonaktifkan ${category.name}`"
                                            @click="setActive(category, false)"
                                        >
                                            Nonaktifkan
                                        </button>
                                        <button v-else type="button" :class="rowButtonClass" :aria-label="`Aktifkan ${category.name}`" @click="setActive(category, true)">
                                            Aktifkan
                                        </button>
                                    </template>
                                </div>
                            </template>
                        </li>
                    </ul>

                    <form class="flex flex-col gap-3 rounded-2xl border border-line bg-surface-soft p-3.5" novalidate data-testid="add-form" @submit.prevent="add">
                        <AppInput v-model="addForm.name" label="Kategori baru" name="name" maxlength="60" placeholder="mis. Kebersihan" :error="addForm.errors.name" />
                        <AppButton type="submit" size="sm" :loading="addForm.processing">Tambah Kategori</AppButton>
                    </form>
                </div>
            </AppCard>

            <AppCard data-testid="policy-card">
                <div class="flex flex-col gap-3">
                    <h2 class="text-lg font-extrabold">Catatan kebijakan</h2>
                    <p class="text-sm leading-snug text-muted">
                        Kesepakatan warga soal pemakaian dana, misalnya porsi untuk pembangunan fasum. Ikut tampil di laporan penggunaan dana.
                        Dana tidak dipotong otomatis; ini catatan saja.
                    </p>

                    <blockquote v-if="currentNote" class="rounded-2xl border-l-4 border-primary bg-primary-soft px-3.5 py-3" data-testid="current-note">
                        <p class="text-[15px] leading-snug font-semibold">{{ currentNote.body }}</p>
                        <footer class="mt-1 text-[13px] text-muted">Berlaku sejak {{ formatDate(currentNote.effective_from) }}</footer>
                    </blockquote>
                    <p v-else class="text-[15px] font-semibold">Belum ada catatan kebijakan yang berlaku.</p>

                    <AppButton v-if="!showNoteForm" variant="secondary" size="sm" @click="showNoteForm = true">
                        {{ policyNotes.length === 0 ? 'Tulis catatan' : 'Ganti dengan catatan baru' }}
                    </AppButton>

                    <form v-else class="flex flex-col gap-3 rounded-2xl border border-line bg-surface-soft p-3.5" novalidate data-testid="note-form" @submit.prevent="saveNote">
                        <div class="flex flex-col gap-1.5">
                            <label for="body" class="text-[15px] font-bold">Isi catatan</label>
                            <textarea
                                id="body"
                                v-model="noteForm.body"
                                name="body"
                                rows="4"
                                maxlength="1000"
                                placeholder="mis. Mulai Okt 2026, ±80% jimpitan untuk pembangunan fasum sesuai rapat warga."
                                :aria-invalid="noteForm.errors.body ? 'true' : undefined"
                                :class="['w-full rounded-xl border-2 bg-surface px-3 py-2.5 text-base text-ink placeholder:text-muted', noteForm.errors.body ? 'border-danger' : 'border-line-strong']"
                            ></textarea>
                            <p v-if="noteForm.errors.body" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                                {{ noteForm.errors.body }}
                            </p>
                        </div>
                        <AppInput v-model="noteForm.effective_from" label="Berlaku mulai tanggal" type="date" name="effective_from" :error="noteForm.errors.effective_from" />
                        <AppButton type="submit" size="sm" :loading="noteForm.processing">Simpan Catatan</AppButton>
                        <AppButton v-if="policyNotes.length > 0" variant="secondary" size="sm" @click="showNoteForm = false">Batal</AppButton>
                    </form>

                    <div v-if="policyNotes.length > 0" class="flex flex-col gap-2">
                        <h3 class="text-[15px] font-bold">Riwayat catatan</h3>
                        <ul class="flex flex-col divide-y divide-line rounded-2xl border border-line" data-testid="note-history">
                            <li v-for="note in policyNotes" :key="note.id" class="flex flex-col gap-1 px-3.5 py-2.5">
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-sm font-bold">Sejak {{ formatDate(note.effective_from) }}</span>
                                    <AppBadge :tone="statusBadges[note.status].tone">{{ statusBadges[note.status].label }}</AppBadge>
                                </div>
                                <p class="text-[15px] leading-snug">{{ note.body }}</p>
                            </li>
                        </ul>
                    </div>
                </div>
            </AppCard>
        </div>
    </AdminLayout>
</template>
