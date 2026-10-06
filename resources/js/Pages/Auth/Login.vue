<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    // Kelompok ronda periode aktif: [{ id, name, weekday }]
    groups: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const tenant = computed(() => page.props.tenant);
const status = computed(() => page.props.flash?.status);

// Petugas ronda adalah pengguna utama halaman ini; pengurus memilih tab kedua.
const mode = ref(props.groups.length > 0 ? 'patrol' : 'staff');

const patrolForm = useForm({
    group_id: null,
    group_pin: '',
});

const staffForm = useForm({
    phone: '',
    pin: '',
});

const patrolLoginUrl = tenantUrl('login/kelompok');
const staffLoginUrl = tenantUrl('login');

const selectedGroup = computed(() => props.groups.find((group) => group.id === patrolForm.group_id));

function submitPatrol() {
    patrolForm.post(patrolLoginUrl, {
        onFinish: () => patrolForm.reset('group_pin'),
    });
}

function submitStaff() {
    staffForm.post(staffLoginUrl, {
        onFinish: () => staffForm.reset('pin'),
    });
}

const tabs = [
    { value: 'patrol', label: 'Petugas Ronda' },
    { value: 'staff', label: 'Pengurus' },
];
</script>

<template>
    <AppLayout title="Masuk">
        <div class="flex min-h-[calc(100vh-3rem)] flex-col justify-center gap-5">
            <header class="flex flex-col gap-1">
                <img
                    v-if="tenant?.logo_url"
                    :src="tenant.logo_url"
                    :alt="`Logo ${tenant.name}`"
                    class="mb-2 size-16 rounded-2xl border border-line object-contain"
                />
                <p class="text-[15px] font-semibold text-muted">Guyub</p>
                <h1 class="text-[28px] leading-tight font-extrabold">{{ tenant?.name }}</h1>
            </header>

            <p v-if="status" role="status" class="rounded-xl bg-pending-soft px-3 py-2 text-[15px] font-semibold text-pending">
                {{ status }}
            </p>

            <div class="grid grid-cols-2 gap-1 rounded-input bg-neutral-soft p-1" role="tablist" aria-label="Jenis akun">
                <button
                    v-for="tab in tabs"
                    :key="tab.value"
                    type="button"
                    role="tab"
                    :aria-selected="mode === tab.value"
                    :class="[
                        'min-h-11 cursor-pointer rounded-[11px] text-[15px] font-bold',
                        mode === tab.value ? 'bg-surface text-ink' : 'bg-transparent text-muted',
                    ]"
                    @click="mode = tab.value"
                >
                    {{ tab.label }}
                </button>
            </div>

            <form v-if="mode === 'patrol'" class="flex flex-col gap-4" novalidate @submit.prevent="submitPatrol">
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1.5 text-[15px] font-bold">Pilih kelompok</legend>

                    <p v-if="groups.length === 0" class="rounded-card border border-dashed border-line-strong px-4 py-6 text-center text-[15px] text-muted">
                        Belum ada kelompok ronda yang aktif. Hubungi pengurus.
                    </p>

                    <div v-else class="grid grid-cols-2 gap-2">
                        <button
                            v-for="group in groups"
                            :key="group.id"
                            type="button"
                            :aria-pressed="patrolForm.group_id === group.id"
                            :class="[
                                'flex min-h-16 cursor-pointer flex-col items-center justify-center rounded-tile border-2 px-2 py-2 leading-tight',
                                patrolForm.group_id === group.id
                                    ? 'border-primary bg-primary text-on-primary'
                                    : 'border-line-strong bg-surface text-ink',
                            ]"
                            @click="patrolForm.group_id = group.id"
                        >
                            <span class="text-[17px] font-extrabold">{{ group.name }}</span>
                            <span class="text-[13px] font-semibold opacity-80">{{ group.weekday }}</span>
                        </button>
                    </div>

                    <p v-if="patrolForm.errors.group_id" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                        {{ patrolForm.errors.group_id }}
                    </p>
                </fieldset>

                <AppInput
                    v-model="patrolForm.group_pin"
                    label="PIN kelompok (6 angka)"
                    type="password"
                    size="lg"
                    name="group_pin"
                    inputmode="numeric"
                    maxlength="6"
                    autocomplete="off"
                    placeholder="••••••"
                    :error="patrolForm.errors.group_pin"
                />

                <AppButton type="submit" size="lg" :disabled="selectedGroup === undefined" :loading="patrolForm.processing">
                    {{ selectedGroup === undefined ? 'Pilih kelompok dulu' : 'Masuk' }}
                </AppButton>
            </form>

            <form v-else class="flex flex-col gap-4" novalidate @submit.prevent="submitStaff">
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

                <AppInput
                    v-model="staffForm.pin"
                    label="PIN (6 angka)"
                    type="password"
                    size="lg"
                    name="pin"
                    inputmode="numeric"
                    maxlength="6"
                    autocomplete="current-password"
                    placeholder="••••••"
                    :error="staffForm.errors.pin"
                />

                <AppButton type="submit" size="lg" :loading="staffForm.processing">Masuk</AppButton>
            </form>
        </div>
    </AppLayout>
</template>
