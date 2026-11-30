<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { ChevronDown } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import PinInput from '@/Components/PinInput.vue';
import SegmentedControl from '@/Components/SegmentedControl.vue';
import PhoneScreen from '@/Layouts/PhoneScreen.vue';
import { formatDateDots } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// P1 — Masuk (docs/mockup-v2): satu halaman untuk akun kelompok ronda dan pengurus.
const props = defineProps({
    // Kelompok ronda periode aktif: [{ id, name, weekday }]
    groups: {
        type: Array,
        default: () => [],
    },
    // Kelompok yang memegang sesi malam ini (sesi pengganti saat tukar jadwal); null bila belum ada sesi.
    tonightGroupId: {
        type: Number,
        default: null,
    },
});

const page = usePage();
const tenant = computed(() => page.props.tenant);
const status = computed(() => page.props.flash?.status);

const now = new Date();
const hour = now.getHours();
const greeting = hour < 11 ? 'Selamat pagi.' : hour < 15 ? 'Selamat siang.' : hour < 18 ? 'Selamat sore.' : 'Selamat malam.';

// Malam ronda dihitung sampai pukul 12.00 esok harinya, jadi dini hari masih "malam kemarin".
const DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const dutyDay = DAYS[(now.getDay() + (hour < 12 ? 6 : 0)) % 7];

// Petugas ronda adalah pengguna utama halaman ini; pengurus memilih pilihan kedua.
const mode = ref(props.groups.length > 0 ? 'patrol' : 'staff');
const modes = [
    { value: 'patrol', label: 'Petugas Ronda' },
    { value: 'staff', label: 'Pengurus' },
];

const patrolForm = useForm({
    // Kelompok yang bertugas malam ini langsung terpilih; sesi pengganti mendahului jadwal.
    group_id: (props.groups.find((group) => group.id === props.tonightGroupId) ?? props.groups.find((group) => group.weekday === dutyDay))?.id ?? '',
    group_pin: '',
});

const staffForm = useForm({
    phone: '',
    pin: '',
});

function submitPatrol() {
    patrolForm.post(tenantUrl('login/kelompok'), {
        onFinish: () => patrolForm.reset('group_pin'),
    });
}

function submitStaff() {
    staffForm.post(tenantUrl('login'), {
        onFinish: () => staffForm.reset('pin'),
    });
}

// Tombol nonaktif selalu menjelaskan apa yang masih kurang.
const patrolBlocker = computed(() => {
    if (props.groups.length === 0) {
        return 'Belum ada kelompok ronda';
    }

    if (patrolForm.group_id === '') {
        return 'Pilih kelompok dulu';
    }

    return patrolForm.group_pin.length < 6 ? 'Isi 6 angka PIN' : null;
});

const staffBlocker = computed(() => {
    if (staffForm.phone.trim() === '') {
        return 'Isi nomor HP dulu';
    }

    return staffForm.pin.length < 6 ? 'Isi 6 angka PIN' : null;
});
</script>

<template>
    <PhoneScreen title="Masuk" :footer-border="false">
        <div class="flex flex-col gap-[22px] px-1 pt-6">
            <div class="flex items-center gap-3">
                <img
                    v-if="tenant?.logo_url"
                    :src="tenant.logo_url"
                    :alt="`Logo ${tenant.name}`"
                    class="size-[46px] shrink-0 rounded-[14px] border border-line bg-surface object-contain"
                />
                <span v-else class="grid size-[46px] shrink-0 place-items-center rounded-[14px] bg-primary text-[22px] font-extrabold text-on-primary" aria-hidden="true">G</span>
                <div class="min-w-0">
                    <p class="text-xl leading-tight font-extrabold tracking-[-0.02em]">Guyub</p>
                    <p class="truncate font-mono text-xs text-muted lowercase">{{ tenant?.name }} · jimpitan</p>
                </div>
            </div>

            <div class="mt-5 flex flex-col gap-2.5">
                <template v-if="mode === 'patrol'">
                    <Eyebrow>{{ tenant?.name }}</Eyebrow>
                    <h1 class="text-[28px] leading-[1.15] font-extrabold tracking-[-0.03em]">Masuk sebagai kelompok ronda</h1>
                    <p class="text-[15px] leading-normal text-muted">Pilih kelompok Anda, lalu masukkan PIN kelompok.</p>
                </template>
                <template v-else>
                    <Eyebrow>{{ formatDateDots(now, true) }}</Eyebrow>
                    <h1 class="text-[30px] leading-[1.15] font-extrabold tracking-[-0.03em]">
                        {{ greeting }} Masuk untuk
                        <span class="text-primary-text">mengelola kas.</span>
                    </h1>
                </template>
            </div>

            <p v-if="status" role="status" class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-2.5 text-[15px] leading-snug font-semibold text-warn">
                {{ status }}
            </p>

            <SegmentedControl v-model="mode" :options="modes" label="Jenis akun" />

            <form v-if="mode === 'patrol'" id="patrol-login" class="flex flex-col gap-[22px]" novalidate @submit.prevent="submitPatrol">
                <div class="flex flex-col gap-2">
                    <label for="group_id" class="text-sm font-bold">Akun kelompok</label>

                    <p v-if="groups.length === 0" class="rounded-card border border-dashed border-line-strong px-4 py-6 text-center text-[15px] text-muted">
                        Belum ada kelompok ronda yang aktif. Hubungi admin perumahan.
                    </p>

                    <div v-else class="relative">
                        <select
                            id="group_id"
                            v-model="patrolForm.group_id"
                            name="group_id"
                            :aria-invalid="patrolForm.errors.group_id ? 'true' : undefined"
                            :class="[
                                'h-14 w-full cursor-pointer appearance-none rounded-input bg-surface pr-12 pl-4 text-base font-bold text-ink',
                                patrolForm.errors.group_id ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                            ]"
                        >
                            <option value="" disabled>Pilih kelompok</option>
                            <option v-for="group in groups" :key="group.id" :value="group.id">{{ group.name }} · tugas {{ group.weekday }}</option>
                        </select>
                        <ChevronDown :size="20" class="pointer-events-none absolute top-1/2 right-4 -translate-y-1/2" aria-hidden="true" />
                    </div>

                    <p v-if="patrolForm.errors.group_id" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                        {{ patrolForm.errors.group_id }}
                    </p>
                </div>

                <PinInput
                    v-model="patrolForm.group_pin"
                    label="PIN kelompok"
                    name="group_pin"
                    hint="Lupa PIN? Hubungi pengurus di grup WA."
                    :error="patrolForm.errors.group_pin"
                />
            </form>

            <form v-else id="staff-login" class="flex flex-col gap-[22px]" novalidate @submit.prevent="submitStaff">
                <AppInput
                    v-model="staffForm.phone"
                    label="Nomor HP"
                    type="tel"
                    size="lg"
                    name="phone"
                    inputmode="tel"
                    autocomplete="username"
                    placeholder="mis. 0812 3456 7890"
                    :error="staffForm.errors.phone"
                />

                <PinInput
                    v-model="staffForm.pin"
                    label="PIN"
                    name="pin"
                    autocomplete="current-password"
                    hint="Lupa PIN? Hubungi admin perumahan."
                    :error="staffForm.errors.pin"
                />
            </form>
        </div>

        <template #footer>
            <AppButton v-if="mode === 'patrol'" type="submit" form="patrol-login" size="lg" :disabled="patrolBlocker !== null" :loading="patrolForm.processing">
                {{ patrolBlocker ?? 'Masuk' }}
            </AppButton>
            <AppButton v-else type="submit" form="staff-login" size="lg" :disabled="staffBlocker !== null" :loading="staffForm.processing">
                {{ staffBlocker ?? 'Masuk' }}
            </AppButton>
        </template>
    </PhoneScreen>
</template>
