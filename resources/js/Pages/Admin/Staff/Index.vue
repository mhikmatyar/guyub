<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    // Role yang bisa diberikan: ['admin', 'treasurer']
    roles: {
        type: Array,
        required: true,
    },
    currentUserId: {
        type: Number,
        required: true,
    },
    // Aktif lebih dulu, lalu urut nama: [{ id, name, phone, roles, is_active, last_login_on }]
    staff: {
        type: Array,
        required: true,
    },
});

const page = usePage();
const indexUrl = tenantUrl('admin/pengguna');
const statusError = computed(() => page.props.errors?.staff);

const roleLabels = { admin: 'Admin', treasurer: 'Bendahara' };
const roleHints = {
    admin: 'Mengatur rumah, penghuni, kelompok ronda, tarif, dan akun.',
    treasurer: 'Menerima setoran, mencatat pengeluaran, dan menutup buku.',
};

/* ---------- Panel samping: tambah / ubah / reset PIN ---------- */

// null = tertutup; { mode: 'new' | 'edit' | 'pin', user }
const panel = ref(null);

const form = useForm({ name: '', phone: '', roles: [], pin: '' });
const pinForm = useForm({ pin: '' });

function closePanel() {
    panel.value = null;
    form.clearErrors();
    pinForm.clearErrors();
    // PIN tidak dibiarkan tertinggal di form setelah panel ditutup.
    form.pin = '';
    pinForm.pin = '';
}

const saveOptions = { preserveScroll: true, onSuccess: closePanel };

function openCreate() {
    closePanel();
    form.name = '';
    form.phone = '';
    form.roles = ['treasurer'];
    panel.value = { mode: 'new', user: null };
}

function openEdit(user) {
    closePanel();
    form.name = user.name;
    form.phone = user.phone;
    form.roles = [...user.roles];
    panel.value = { mode: 'edit', user };
}

function openPin(user) {
    closePanel();
    panel.value = { mode: 'pin', user };
}

function save() {
    if (panel.value.mode === 'new') {
        // transform() menempel di form, jadi selalu diatur ulang di kedua cabang.
        form.transform((data) => data).post(indexUrl, saveOptions);
    } else {
        form.transform(({ pin, ...data }) => data).put(`${indexUrl}/${panel.value.user.id}`, saveOptions);
    }
}

function savePin() {
    pinForm.put(`${indexUrl}/${panel.value.user.id}/pin`, saveOptions);
}

function setActive(user, isActive) {
    if (!isActive && !window.confirm(`Nonaktifkan akun ${user.name}? Ia langsung tidak bisa masuk lagi. Akun bisa diaktifkan kembali kapan saja.`)) {
        return;
    }

    router.put(`${indexUrl}/${user.id}/status`, { is_active: isActive }, saveOptions);
}

const isSelf = (user) => user.id === props.currentUserId;

const panelTitle = computed(() => {
    if (panel.value === null) {
        return '';
    }

    return {
        new: 'Tambah akun pengurus',
        edit: `Ubah akun ${panel.value.user?.name}`,
        pin: `Reset PIN ${panel.value.user?.name}`,
    }[panel.value.mode];
});

const rowButtonClass = 'flex min-h-11 cursor-pointer items-center rounded-[10px] border border-line-strong bg-surface px-3 text-[13px] font-bold whitespace-nowrap';
</script>

<template>
    <AdminLayout title="Pengguna" subtitle="Akun pengurus: admin dan bendahara">
        <div class="flex flex-wrap items-center justify-between gap-2.5">
            <p class="min-w-0 flex-[1_1_260px] text-[15px] text-muted">
                Pengurus masuk dengan nomor HP dan PIN. Akun petugas ronda diatur per kelompok di menu Kelompok Ronda.
            </p>
            <div class="w-48">
                <AppButton size="sm" @click="openCreate">+ Tambah akun</AppButton>
            </div>
        </div>

        <p v-if="statusError" role="alert" class="rounded-xl bg-danger-soft px-4 py-3 text-[15px] font-semibold text-danger">
            {{ statusError }}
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

                <!-- Tambah / ubah akun -->
                <form v-if="panel.mode !== 'pin'" class="flex flex-col gap-3" novalidate data-testid="staff-form" @submit.prevent="save">
                    <AppInput v-model="form.name" label="Nama" name="name" maxlength="100" placeholder="mis. Bu Sari" :error="form.errors.name" />
                    <AppInput
                        v-model="form.phone"
                        label="No. HP (dipakai untuk masuk)"
                        type="tel"
                        name="phone"
                        inputmode="tel"
                        placeholder="08xx"
                        :error="form.errors.phone"
                    />

                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1.5 text-[15px] font-bold">Role (boleh keduanya)</legend>
                        <label
                            v-for="role in roles"
                            :key="role"
                            class="flex min-h-12 cursor-pointer items-start gap-2.5 rounded-xl border border-line-strong bg-surface-soft px-3 py-2.5"
                        >
                            <input v-model="form.roles" type="checkbox" name="roles" :value="role" class="mt-0.5 size-5 shrink-0 accent-primary" />
                            <span class="flex flex-col leading-snug">
                                <span class="text-[15px] font-bold">{{ roleLabels[role] }}</span>
                                <span class="text-[13px] text-muted">{{ roleHints[role] }}</span>
                            </span>
                        </label>
                        <p v-if="form.errors.roles" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                            {{ form.errors.roles }}
                        </p>
                    </fieldset>

                    <AppInput
                        v-if="panel.mode === 'new'"
                        v-model="form.pin"
                        label="PIN (6 angka)"
                        type="password"
                        name="pin"
                        inputmode="numeric"
                        maxlength="6"
                        autocomplete="off"
                        hint="Sampaikan PIN ini langsung kepada orangnya."
                        :error="form.errors.pin"
                    />

                    <AppButton type="submit" :loading="form.processing">
                        {{ panel.mode === 'new' ? 'Simpan Akun' : 'Simpan Perubahan' }}
                    </AppButton>
                </form>

                <!-- Reset PIN -->
                <form v-else class="flex flex-col gap-3" novalidate data-testid="pin-form" @submit.prevent="savePin">
                    <p class="text-sm leading-snug text-muted">
                        PIN lama langsung tidak berlaku.
                        <template v-if="!isSelf(panel.user)">{{ panel.user.name }} akan keluar dari semua perangkat dan harus masuk lagi dengan PIN baru.</template>
                        <template v-else>Perangkat lain yang masih memakai akun Anda akan keluar.</template>
                    </p>
                    <AppInput
                        v-model="pinForm.pin"
                        label="PIN baru (6 angka)"
                        type="password"
                        name="pin"
                        inputmode="numeric"
                        maxlength="6"
                        autocomplete="off"
                        :error="pinForm.errors.pin"
                    />
                    <AppButton type="submit" :loading="pinForm.processing">Reset PIN</AppButton>
                </form>
            </section>

            <div class="min-w-0 flex-[999_1_520px] overflow-x-auto rounded-[18px] border border-line bg-surface">
                <table class="w-full min-w-[680px] text-left text-sm">
                    <thead class="bg-surface-2 font-mono text-[11px] tracking-[0.12em] text-muted uppercase">
                        <tr>
                            <th scope="col" class="px-3 py-2.5 font-medium">Nama</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">No. HP</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Role</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Status</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="user in staff" :key="user.id" class="border-t border-table-line align-top" data-testid="staff-row">
                            <td class="px-3 py-2">
                                <span class="font-bold">{{ user.name }}</span>
                                <span v-if="isSelf(user)" class="text-muted"> (Anda)</span>
                                <span class="block text-[13px] text-muted">
                                    {{ user.last_login_on ? `Terakhir masuk ${formatDate(user.last_login_on)}` : 'Belum pernah masuk' }}
                                </span>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">{{ user.phone }}</td>
                            <td class="px-3 py-2">{{ user.roles.map((role) => roleLabels[role]).join(' · ') || '—' }}</td>
                            <td class="px-3 py-2">
                                <AppBadge :tone="user.is_active ? 'success' : 'neutral'">{{ user.is_active ? 'Aktif' : 'Nonaktif' }}</AppBadge>
                            </td>
                            <td class="px-3 py-1.5">
                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button" :class="rowButtonClass" :aria-label="`Ubah akun ${user.name}`" @click="openEdit(user)">Ubah</button>
                                    <button type="button" :class="rowButtonClass" :aria-label="`Reset PIN ${user.name}`" @click="openPin(user)">Reset PIN</button>
                                    <button
                                        v-if="!user.is_active"
                                        type="button"
                                        :class="rowButtonClass"
                                        :aria-label="`Aktifkan akun ${user.name}`"
                                        @click="setActive(user, true)"
                                    >
                                        Aktifkan
                                    </button>
                                    <button
                                        v-else-if="!isSelf(user)"
                                        type="button"
                                        :class="[rowButtonClass, 'text-danger']"
                                        :aria-label="`Nonaktifkan akun ${user.name}`"
                                        @click="setActive(user, false)"
                                    >
                                        Nonaktifkan
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <p class="text-sm text-muted">
            Akun tidak dihapus, hanya dinonaktifkan, supaya catatan transaksi yang pernah dibuatnya tetap jelas siapa pencatatnya.
        </p>
    </AdminLayout>
</template>
