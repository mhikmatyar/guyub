<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import EmptyState from '@/Components/EmptyState.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    // { id, number, display_name, weekday_label }
    group: {
        type: Object,
        required: true,
    },
    // { id, starts_on, ends_on, status: 'current' | 'upcoming' | 'past' }
    period: {
        type: Object,
        required: true,
    },
    // Kelompok lain di periode yang sama: [{ id, display_name }]
    siblings: {
        type: Array,
        required: true,
    },
    // Urut nama: [{ id, name, phone, attended_count }]
    members: {
        type: Array,
        required: true,
    },
});

const listUrl = `${tenantUrl('admin/kelompok')}?periode=${props.period.id}`;
const groupUrl = tenantUrl(`admin/kelompok/${props.group.id}`);
const memberUrl = tenantUrl('admin/anggota-ronda');

const statusBadges = {
    current: { label: 'Sedang berjalan', tone: 'success' },
    upcoming: { label: 'Akan datang', tone: 'warning' },
    past: { label: 'Sudah lewat', tone: 'neutral' },
};

/* ---------- Tambah anggota ---------- */

const addForm = useForm({ name: '', phone: '' });
const nameInput = ref(null);

function add() {
    addForm.post(`${groupUrl}/anggota`, {
        preserveScroll: true,
        onSuccess: () => {
            addForm.reset();
            // Siap mengetik nama berikutnya tanpa perlu mengetuk kolomnya lagi.
            nameInput.value?.querySelector('input')?.focus();
        },
    });
}

/* ---------- Ubah / pindah / hapus ---------- */

const editing = ref(null);
const editForm = useForm({ name: '', phone: '', patrol_group_id: props.group.id });

function openEdit(member) {
    editForm.clearErrors();
    editForm.name = member.name;
    editForm.phone = member.phone ?? '';
    editForm.patrol_group_id = props.group.id;
    editing.value = member;
}

function save() {
    editForm.put(`${memberUrl}/${editing.value.id}`, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
}

function remove(member) {
    const note = member.attended_count > 0 ? ' Catatan kehadirannya di sesi ronda yang lalu tetap tersimpan.' : '';

    if (!window.confirm(`Hapus ${member.name} dari ${props.group.display_name}?${note}`)) {
        return;
    }

    router.delete(`${memberUrl}/${member.id}`, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
}

const rowButtonClass = 'flex min-h-11 cursor-pointer items-center rounded-[10px] border border-line-strong bg-surface px-3 text-[13px] font-bold whitespace-nowrap';
</script>

<template>
    <AdminLayout :title="`Anggota ${group.display_name}`" :subtitle="`Hari tugas ${group.weekday_label} · ${members.length} anggota`">
        <Link :href="listUrl" class="self-start text-[15px] font-bold text-primary underline">‹ Kembali ke daftar kelompok</Link>

        <AppCard>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-col gap-0.5">
                    <span class="text-[13px] font-bold text-muted">PERIODE JADWAL</span>
                    <span class="text-lg font-extrabold">{{ formatDate(period.starts_on) }} – {{ formatDate(period.ends_on) }}</span>
                </div>
                <AppBadge :tone="statusBadges[period.status].tone">{{ statusBadges[period.status].label }}</AppBadge>
            </div>
        </AppCard>

        <div class="flex flex-wrap items-start gap-4">
            <div class="order-first flex min-w-0 flex-[1_1_300px] flex-col gap-4 lg:order-last">
                <form
                    v-if="editing !== null"
                    class="flex flex-col gap-3 rounded-[18px] border-2 border-primary bg-surface p-[18px]"
                    novalidate
                    data-testid="edit-form"
                    @submit.prevent="save"
                >
                    <h2 class="text-[17px] font-extrabold">Ubah {{ editing.name }}</h2>
                    <AppInput v-model="editForm.name" label="Nama anggota" name="name" maxlength="100" :error="editForm.errors.name" />
                    <AppInput v-model="editForm.phone" label="No. HP (boleh kosong)" type="tel" name="phone" inputmode="tel" placeholder="08xx" :error="editForm.errors.phone" />
                    <div v-if="siblings.length > 0" class="flex flex-col gap-1.5">
                        <label for="patrol_group_id" class="text-[15px] font-bold">Kelompok</label>
                        <select
                            id="patrol_group_id"
                            v-model="editForm.patrol_group_id"
                            name="patrol_group_id"
                            class="h-12 w-full rounded-xl border-2 border-line-strong bg-surface-soft px-3 text-base text-ink"
                        >
                            <option :value="group.id">{{ group.display_name }} (sekarang)</option>
                            <option v-for="sibling in siblings" :key="sibling.id" :value="sibling.id">Pindah ke {{ sibling.display_name }}</option>
                        </select>
                        <p v-if="editForm.errors.patrol_group_id" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                            {{ editForm.errors.patrol_group_id }}
                        </p>
                    </div>
                    <AppButton type="submit" :loading="editForm.processing">Simpan Perubahan</AppButton>
                    <AppButton variant="secondary" size="sm" @click="editing = null">Batal</AppButton>
                </form>

                <form
                    v-else
                    class="flex flex-col gap-3 rounded-[18px] border border-line bg-surface p-[18px]"
                    novalidate
                    data-testid="add-form"
                    @submit.prevent="add"
                >
                    <h2 class="text-[17px] font-extrabold">Tambah anggota</h2>
                    <div ref="nameInput">
                        <AppInput v-model="addForm.name" label="Nama anggota" name="name" maxlength="100" placeholder="mis. Pak Dodi" :error="addForm.errors.name" />
                    </div>
                    <AppInput v-model="addForm.phone" label="No. HP (boleh kosong)" type="tel" name="phone" inputmode="tel" placeholder="08xx" :error="addForm.errors.phone" />
                    <AppButton type="submit" :loading="addForm.processing">Tambah Anggota</AppButton>
                </form>
            </div>

            <div class="flex min-w-0 flex-[999_1_480px] flex-col gap-3">
                <EmptyState
                    v-if="members.length === 0"
                    message="Belum ada anggota"
                    description="Tambahkan nama anggota satu per satu. Nama-nama ini yang dicentang petugas saat absen ronda."
                />

                <div v-else class="overflow-x-auto rounded-[18px] border border-line bg-surface">
                    <table class="w-full min-w-[520px] text-left text-sm">
                        <thead class="bg-surface-2 font-mono text-[11px] tracking-[0.12em] text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-3 py-2.5 font-medium">No.</th>
                                <th scope="col" class="px-3 py-2.5 font-medium">Nama</th>
                                <th scope="col" class="px-3 py-2.5 font-medium">No. HP</th>
                                <th scope="col" class="px-3 py-2.5 font-medium">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(member, index) in members" :key="member.id" class="border-t border-table-line" data-testid="member-row">
                                <td class="px-3 py-2 text-muted">{{ index + 1 }}</td>
                                <td class="px-3 py-2 font-bold">{{ member.name }}</td>
                                <td class="px-3 py-2">{{ member.phone ?? '—' }}</td>
                                <td class="px-3 py-1.5">
                                    <div class="flex flex-wrap gap-1.5">
                                        <button type="button" :class="rowButtonClass" :aria-label="`Ubah ${member.name}`" @click="openEdit(member)">Ubah</button>
                                        <button type="button" :class="[rowButtonClass, 'text-danger']" :aria-label="`Hapus ${member.name}`" @click="remove(member)">Hapus</button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="text-sm text-muted">
                    Menghapus anggota tidak menghapus catatan kehadirannya di sesi ronda yang sudah lewat.
                </p>
            </div>
        </div>
    </AdminLayout>
</template>
