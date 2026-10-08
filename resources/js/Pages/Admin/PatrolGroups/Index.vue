<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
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
    maxGroups: {
        type: Number,
        required: true,
    },
    // Senin lebih dulu: [{ value: 0..6, label }]
    weekdays: {
        type: Array,
        required: true,
    },
    // Terbaru di atas: [{ id, starts_on, ends_on, status: 'current' | 'upcoming' | 'past', groups_count }]
    periods: {
        type: Array,
        required: true,
    },
    // Periode yang sedang ditampilkan: { id, starts_on, ends_on, status,
    //   groups: [{ id, number, weekday, weekday_label, display_name, members_count, can_delete }] } | null
    selected: {
        type: Object,
        default: null,
    },
});

const page = usePage();
const indexUrl = tenantUrl('admin/kelompok');
const periodUrl = tenantUrl('admin/periode-ronda');
const deleteError = computed(() => page.props.errors?.group);

const statusBadges = {
    current: { label: 'Sedang berjalan', tone: 'success' },
    upcoming: { label: 'Akan datang', tone: 'warning' },
    past: { label: 'Sudah lewat', tone: 'neutral' },
};

const periodText = (period) => `${formatDate(period.starts_on)} – ${formatDate(period.ends_on)}`;

function showPeriod(event) {
    router.get(indexUrl, { periode: event.target.value }, { preserveScroll: true });
}

/* ---------- Panel samping: satu panel untuk lima keperluan ---------- */

// null = tertutup; { mode: 'period-new' | 'period-edit' | 'group-new' | 'group-edit' | 'pin', group }
const panel = ref(props.periods.length === 0 ? { mode: 'period-new', group: null } : null);

const periodForm = useForm({ starts_on: '', ends_on: '', copy_from: '', copy_members: true });
const groupForm = useForm({ number: '', weekday: '', display_name: '', pin: '' });
const pinForm = useForm({ pin: '' });

function closePanel() {
    panel.value = null;
    periodForm.clearErrors();
    groupForm.clearErrors();
    pinForm.clearErrors();
    // PIN tidak dibiarkan tertinggal di form setelah panel ditutup.
    groupForm.pin = '';
    pinForm.pin = '';
}

const saveOptions = { preserveScroll: true, onSuccess: closePanel };

/* ---------- Periode jadwal ---------- */

function openNewPeriod() {
    closePanel();
    periodForm.starts_on = '';
    periodForm.ends_on = '';
    // Rotasi: bawaannya menyalin susunan periode yang sedang ditampilkan.
    periodForm.copy_from = props.selected?.id ?? '';
    periodForm.copy_members = true;
    panel.value = { mode: 'period-new', group: null };
}

function openEditPeriod() {
    closePanel();
    periodForm.starts_on = props.selected.starts_on;
    periodForm.ends_on = props.selected.ends_on;
    panel.value = { mode: 'period-edit', group: null };
}

function savePeriod() {
    if (panel.value.mode === 'period-new') {
        periodForm.transform((data) => data).post(periodUrl, saveOptions);
    } else {
        periodForm.transform(({ starts_on, ends_on }) => ({ starts_on, ends_on })).put(`${periodUrl}/${props.selected.id}`, saveOptions);
    }
}

/* ---------- Kelompok ---------- */

const groups = computed(() => props.selected?.groups ?? []);
const isFull = computed(() => groups.value.length >= props.maxGroups);

function openNewGroup() {
    closePanel();

    const usedNumbers = groups.value.map((group) => group.number);
    const usedDays = groups.value.map((group) => group.weekday);
    const freeNumber = Array.from({ length: props.maxGroups }, (_, index) => index + 1).find((number) => !usedNumbers.includes(number));
    const freeDay = props.weekdays.find((day) => !usedDays.includes(day.value));

    groupForm.number = freeNumber ?? '';
    groupForm.weekday = freeDay ? freeDay.value : '';
    groupForm.display_name = '';
    groupForm.pin = '';
    panel.value = { mode: 'group-new', group: null };
}

function openEditGroup(group) {
    closePanel();
    groupForm.number = group.number;
    groupForm.weekday = group.weekday;
    groupForm.display_name = group.display_name;
    panel.value = { mode: 'group-edit', group };
}

function saveGroup() {
    if (panel.value.mode === 'group-new') {
        // transform() menempel di form, jadi selalu diatur ulang di kedua cabang.
        groupForm.transform((data) => data).post(`${periodUrl}/${props.selected.id}/kelompok`, saveOptions);
    } else {
        groupForm.transform(({ pin, ...data }) => data).put(`${indexUrl}/${panel.value.group.id}`, saveOptions);
    }
}

function removeGroup(group) {
    if (!window.confirm(`Hapus ${group.display_name}? Anggotanya ikut terhapus dan tindakan ini tidak bisa dibatalkan.`)) {
        return;
    }

    router.delete(`${indexUrl}/${group.id}`, saveOptions);
}

/* ---------- PIN ---------- */

function openPin(group) {
    closePanel();
    panel.value = { mode: 'pin', group };
}

function savePin() {
    pinForm.put(`${indexUrl}/${panel.value.group.id}/pin`, saveOptions);
}

const panelTitle = computed(() => {
    if (panel.value === null) {
        return '';
    }

    return {
        'period-new': 'Buat periode jadwal',
        'period-edit': 'Ubah tanggal periode',
        'group-new': 'Tambah kelompok',
        'group-edit': `Ubah ${panel.value.group?.display_name}`,
        pin: `Ganti PIN ${panel.value.group?.display_name}`,
    }[panel.value.mode];
});

const rowButtonClass = 'flex min-h-11 cursor-pointer items-center rounded-[10px] border border-line-strong bg-surface px-3 text-[13px] font-bold whitespace-nowrap';
const selectClass = 'h-12 w-full rounded-xl border-2 bg-surface-soft px-3 text-base text-ink';
</script>

<template>
    <AdminLayout title="Kelompok Ronda" subtitle="Periode jadwal, hari tugas, dan PIN akun tiap kelompok">
        <div class="flex flex-wrap items-end gap-2.5">
            <div v-if="periods.length > 0" class="min-w-0 flex-[1_1_260px]">
                <label for="periode" class="mb-1.5 block text-[15px] font-bold">Periode jadwal</label>
                <select
                    id="periode"
                    name="periode"
                    :value="selected?.id"
                    class="h-12 w-full rounded-xl border-2 border-line-strong bg-surface px-3 text-[15px]"
                    @change="showPeriod"
                >
                    <option v-for="period in periods" :key="period.id" :value="period.id">
                        {{ periodText(period) }} ({{ statusBadges[period.status].label }}, {{ period.groups_count }} kelompok)
                    </option>
                </select>
            </div>

            <div class="w-52">
                <AppButton variant="secondary" size="sm" @click="openNewPeriod">+ Periode baru</AppButton>
            </div>
        </div>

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

                <!-- Buat / ubah periode -->
                <form
                    v-if="panel.mode === 'period-new' || panel.mode === 'period-edit'"
                    class="flex flex-col gap-3"
                    novalidate
                    data-testid="period-form"
                    @submit.prevent="savePeriod"
                >
                    <p class="text-sm leading-snug text-muted">
                        Satu periode = satu susunan kelompok, biasanya 3 bulan. Periode tidak boleh beririsan dengan periode lain.
                    </p>
                    <AppInput v-model="periodForm.starts_on" label="Mulai tanggal" type="date" name="starts_on" :error="periodForm.errors.starts_on" />
                    <AppInput v-model="periodForm.ends_on" label="Sampai tanggal" type="date" name="ends_on" :error="periodForm.errors.ends_on" />

                    <template v-if="panel.mode === 'period-new' && periods.length > 0">
                        <div class="flex flex-col gap-1.5">
                            <label for="copy_from" class="text-[15px] font-bold">Susunan kelompok</label>
                            <select id="copy_from" v-model="periodForm.copy_from" name="copy_from" :class="[selectClass, 'border-line-strong']">
                                <option value="">Mulai dari kosong</option>
                                <option v-for="period in periods" :key="period.id" :value="period.id">Salin dari {{ periodText(period) }}</option>
                            </select>
                            <p v-if="periodForm.errors.copy_from" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                                {{ periodForm.errors.copy_from }}
                            </p>
                        </div>
                        <label v-if="periodForm.copy_from !== ''" class="flex min-h-11 cursor-pointer items-center gap-2.5 text-[15px] font-semibold">
                            <input v-model="periodForm.copy_members" type="checkbox" name="copy_members" class="size-5 accent-primary" />
                            Ikut salin anggotanya
                        </label>
                        <p class="text-sm leading-snug text-muted">
                            Yang disalin: nomor, hari tugas, nama, dan PIN kelompok. Periode lama dan riwayat sesinya tidak berubah.
                        </p>
                    </template>
                    <AppButton type="submit" :loading="periodForm.processing">
                        {{ panel.mode === 'period-new' ? 'Simpan Periode' : 'Simpan Perubahan' }}
                    </AppButton>
                </form>

                <!-- Tambah / ubah kelompok -->
                <form
                    v-else-if="panel.mode === 'group-new' || panel.mode === 'group-edit'"
                    class="flex flex-col gap-3"
                    novalidate
                    data-testid="group-form"
                    @submit.prevent="saveGroup"
                >
                    <div class="grid grid-cols-2 gap-3">
                        <AppInput
                            v-model="groupForm.number"
                            label="Nomor"
                            type="number"
                            name="number"
                            inputmode="numeric"
                            min="1"
                            :max="maxGroups"
                            :error="groupForm.errors.number"
                        />
                        <div class="flex flex-col gap-1.5">
                            <label for="weekday" class="text-[15px] font-bold">Hari tugas</label>
                            <select
                                id="weekday"
                                v-model="groupForm.weekday"
                                name="weekday"
                                :aria-invalid="groupForm.errors.weekday ? 'true' : undefined"
                                :class="[selectClass, groupForm.errors.weekday ? 'border-danger' : 'border-line-strong']"
                            >
                                <option value="" disabled>Pilih hari</option>
                                <option v-for="day in weekdays" :key="day.value" :value="day.value">{{ day.label }}</option>
                            </select>
                            <p v-if="groupForm.errors.weekday" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                                {{ groupForm.errors.weekday }}
                            </p>
                        </div>
                    </div>
                    <p class="text-sm leading-snug text-muted">Hari tugas = hari saat ronda malam dimulai.</p>
                    <AppInput
                        v-model="groupForm.display_name"
                        label="Nama tampil (boleh kosong)"
                        name="display_name"
                        maxlength="50"
                        :placeholder="`Kelompok ${groupForm.number || 1}`"
                        hint="Nama ini yang dipilih petugas di halaman login."
                        :error="groupForm.errors.display_name"
                    />
                    <AppInput
                        v-if="panel.mode === 'group-new'"
                        v-model="groupForm.pin"
                        label="PIN kelompok (6 angka)"
                        type="password"
                        name="pin"
                        inputmode="numeric"
                        maxlength="6"
                        autocomplete="off"
                        hint="Dipakai bersama oleh anggota yang bertugas."
                        :error="groupForm.errors.pin"
                    />
                    <AppButton type="submit" :loading="groupForm.processing">
                        {{ panel.mode === 'group-new' ? 'Simpan Kelompok' : 'Simpan Perubahan' }}
                    </AppButton>
                </form>

                <!-- Ganti PIN -->
                <form v-else class="flex flex-col gap-3" novalidate data-testid="pin-form" @submit.prevent="savePin">
                    <p class="text-sm leading-snug text-muted">
                        PIN lama langsung tidak berlaku. Petugas yang sedang masuk dengan akun ini harus login lagi dengan PIN baru.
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
                    <AppButton type="submit" :loading="pinForm.processing">Ganti PIN</AppButton>
                </form>
            </section>

            <div class="flex min-w-0 flex-[999_1_520px] flex-col gap-3">
                <EmptyState
                    v-if="selected === null"
                    message="Belum ada periode jadwal"
                    description="Buat periode dulu (misalnya Oktober–Desember), lalu tambahkan kelompok dan hari tugasnya."
                />

                <template v-else>
                    <AppCard data-testid="period-card">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex flex-col gap-1">
                                <span class="text-[13px] font-bold text-muted">PERIODE JADWAL</span>
                                <span class="text-xl font-extrabold">{{ periodText(selected) }}</span>
                                <AppBadge :tone="statusBadges[selected.status].tone" class="self-start">{{ statusBadges[selected.status].label }}</AppBadge>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" :class="rowButtonClass" @click="openEditPeriod">Ubah tanggal</button>
                                <div class="w-48">
                                    <AppButton size="sm" :disabled="isFull" @click="openNewGroup">
                                        {{ isFull ? `Sudah ${maxGroups} kelompok` : '+ Tambah kelompok' }}
                                    </AppButton>
                                </div>
                            </div>
                        </div>
                    </AppCard>

                    <EmptyState
                        v-if="groups.length === 0"
                        message="Belum ada kelompok di periode ini"
                        description="Tambahkan kelompok satu per satu: nomor, hari tugas, dan PIN-nya."
                    />

                    <div v-else class="overflow-x-auto rounded-[18px] border border-line bg-surface">
                        <table class="w-full min-w-[640px] text-left text-sm">
                            <thead class="bg-surface-2 font-mono text-[11px] tracking-[0.12em] text-muted uppercase">
                                <tr>
                                    <th scope="col" class="px-3 py-2.5 font-medium">No.</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Kelompok</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Hari tugas</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Anggota</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="group in groups" :key="group.id" class="border-t border-table-line" data-testid="group-row">
                                    <td class="px-3 py-2 font-extrabold">{{ group.number }}</td>
                                    <td class="px-3 py-2 font-bold">{{ group.display_name }}</td>
                                    <td class="px-3 py-2">{{ group.weekday_label }}</td>
                                    <td class="px-3 py-1.5">
                                        <Link
                                            :href="`${indexUrl}/${group.id}`"
                                            class="flex min-h-11 items-center font-bold text-primary underline"
                                            :aria-label="`Kelola ${group.members_count} anggota ${group.display_name}`"
                                        >
                                            {{ group.members_count }} orang
                                        </Link>
                                    </td>
                                    <td class="px-3 py-1.5">
                                        <div class="flex flex-wrap gap-1.5">
                                            <button type="button" :class="rowButtonClass" :aria-label="`Ubah ${group.display_name}`" @click="openEditGroup(group)">Ubah</button>
                                            <button type="button" :class="rowButtonClass" :aria-label="`Ganti PIN ${group.display_name}`" @click="openPin(group)">Ganti PIN</button>
                                            <button
                                                v-if="group.can_delete"
                                                type="button"
                                                :class="[rowButtonClass, 'text-danger']"
                                                :aria-label="`Hapus ${group.display_name}`"
                                                @click="removeGroup(group)"
                                            >
                                                Hapus
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p class="text-sm text-muted">
                        Petugas masuk dengan memilih nama kelompok lalu mengetik PIN. Hanya kelompok dari periode yang sedang berjalan yang bisa login.
                        PIN tersimpan teracak, jadi tidak bisa dilihat lagi; bila lupa, ganti dengan PIN baru.
                    </p>
                </template>
            </div>
        </div>
    </AdminLayout>
</template>
