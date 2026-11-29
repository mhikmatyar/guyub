<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { tenantUrl } from '@/lib/tenant';

// Cek rumah (PRD F-12): pilih nomor rumah, lalu masukkan PIN rumah. Hanya satu rumah yang tampil.
const props = defineProps({
    houses: { type: Array, required: true },
    selected: { type: Object, default: null },
    summary: { type: Object, default: null },
});

const tenant = computed(() => usePage().props.tenant);
const form = useForm({ rumah: props.selected?.id ?? '', pin: '' });
const unlockUrl = tenantUrl('info/rumah');

const labels = { overpaid: 'Lebih bayar', settled: 'Lunas', arrears: 'Menunggak' };
const money = (value) => new Intl.NumberFormat('id-ID').format(value);

// Bulan dikelompokkan per tahun, yang terbaru di atas.
const monthGroups = computed(() => {
    const groups = new Map();

    for (const row of props.summary?.months ?? []) {
        const year = row.month.slice(0, 4);
        if (!groups.has(year)) {
            groups.set(year, { year, rows: [] });
        }
        groups.get(year).rows.push(row);
    }

    return [...groups.values()];
});

const selectedMonth = computed(() => props.summary?.months.find((row) => row.month === props.summary.bulan) ?? { closing: 0, status: 'settled' });

function chooseMonth(event) {
    router.get(
        unlockUrl,
        { rumah: props.selected.id, bulan: event.target.value },
        { preserveState: false, preserveScroll: true },
    );
}

function chooseHouse(event) {
    const id = event.target.value;
    router.get(tenantUrl('info/rumah'), id ? { rumah: id } : {}, { preserveState: false });
}

function submit() {
    form.post(unlockUrl, { onError: () => form.reset('pin') });
}

const dayStatus = { paid: 'Setor', covered: 'Tertutup saldo', arrears: 'Menunggak', inactive: 'Tidak aktif' };
const dayTone = {
    paid: 'border-primary bg-surface',
    covered: 'border-line bg-surface text-muted',
    arrears: 'border-danger bg-surface text-danger',
    inactive: 'border-line text-muted',
};

function dayLabel(date) {
    return new Date(`${date}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' });
}

function monthLabel(month) {
    const [year, mon] = month.split('-');
    return new Date(Number(year), Number(mon) - 1, 1).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
}
</script>

<template>
    <Head :title="`Cek rumah ${tenant.name}`" />

    <div class="min-h-dvh bg-bg text-ink">
        <main class="mx-auto flex w-full max-w-[480px] flex-col gap-4 px-4 pt-5 pb-10">
            <header class="flex items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <img v-if="tenant.logo_url" :src="tenant.logo_url" :alt="`Logo ${tenant.name}`" class="size-11 shrink-0 rounded-xl object-contain" />
                    <div class="min-w-0">
                        <h1 class="truncate text-lg leading-tight font-extrabold tracking-[-0.02em]">{{ tenant.name }}</h1>
                        <p class="text-sm text-muted">cek jimpitan rumah</p>
                    </div>
                </div>
                <ThemeToggle />
            </header>

            <AppCard data-testid="house-picker">
                <div class="flex flex-col gap-4">
                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-bold">Nomor rumah</span>
                        <select
                            class="h-14 rounded-xl border border-line bg-surface px-3 text-lg"
                            :value="selected?.id ?? ''"
                            data-testid="house-select"
                            @change="chooseHouse"
                        >
                            <option value="">Pilih rumah</option>
                            <option v-for="house in houses" :key="house.id" :value="house.id">{{ house.code }}</option>
                        </select>
                    </label>

                    <form v-if="selected && !summary" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
                        <AppInput
                            v-model="form.pin"
                            label="PIN rumah"
                            name="pin"
                            size="lg"
                            inputmode="numeric"
                            autocomplete="off"
                            :error="form.errors.pin || form.errors.rumah"
                            data-testid="house-pin"
                        />
                        <AppButton type="submit" :loading="form.processing" data-testid="house-unlock">Lihat Jimpitan</AppButton>
                        <p class="text-sm text-muted">PIN diberikan bendahara. Setelah benar, HP ini mengingat rumah itu.</p>
                    </form>
                </div>
            </AppCard>

            <AppCard v-if="summary" data-testid="house-summary">
                <div v-if="summary.kosong" class="flex flex-col gap-2">
                    <h2 class="text-xl font-extrabold">Rumah {{ summary.code }}</h2>
                    <p class="text-muted">Rumah ini sedang kosong, jadi tidak ada saldo yang ditampilkan.</p>
                </div>

                <div v-else class="flex flex-col gap-4">
                    <div class="flex flex-col gap-1">
                        <p class="text-sm text-muted">Rumah {{ summary.code }}</p>
                        <p class="text-3xl font-extrabold" data-testid="house-balance">Rp {{ money(summary.balance) }}</p>
                        <p class="font-bold" data-testid="house-status">{{ labels[summary.status] }}</p>
                    </div>

                    <div class="flex flex-col gap-2">
                        <label class="flex flex-col gap-1">
                            <span class="text-sm font-bold text-muted">Pilih bulan</span>
                            <select
                                class="h-12 rounded-xl border border-line bg-surface px-3 text-base"
                                :value="summary.bulan"
                                data-testid="house-month-select"
                                @change="chooseMonth"
                            >
                                <optgroup v-for="group in monthGroups" :key="group.year" :label="group.year">
                                    <option v-for="row in group.rows" :key="row.month" :value="row.month">{{ monthLabel(row.month) }}</option>
                                </optgroup>
                            </select>
                        </label>

                        <div class="flex items-center justify-between rounded-xl bg-bg px-3 py-2">
                            <span class="text-sm text-muted">Saldo akhir {{ monthLabel(summary.bulan) }}</span>
                            <span class="font-bold">Rp {{ money(selectedMonth.closing) }} · {{ labels[selectedMonth.status] }}</span>
                        </div>
                    </div>

                    <div v-if="summary.days" class="flex flex-col gap-3" data-testid="house-days">
                        <h3 class="text-sm font-bold text-muted">Rincian harian {{ monthLabel(summary.bulan) }}</h3>
                        <p v-if="summary.days.length === 0" class="text-muted">Belum ada hari aktif di bulan ini.</p>
                        <div v-else class="grid grid-cols-3 gap-2">
                            <div
                                v-for="day in summary.days"
                                :key="day.date"
                                class="flex flex-col items-center gap-1 rounded-xl border p-2 text-center"
                                :class="dayTone[day.status]"
                                :data-testid="`house-day-${day.date}`"
                            >
                                <span class="text-xs font-bold">{{ dayLabel(day.date) }}</span>
                                <span class="text-base font-extrabold">{{ day.status === 'arrears' ? 'Kosong' : `Rp ${money(day.amount)}` }}</span>
                                <span class="text-[11px] leading-tight">{{ dayStatus[day.status] }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </AppCard>

            <p class="px-1 text-center text-sm text-muted">Hanya rumah yang dipilih yang ditampilkan.</p>
        </main>
    </div>
</template>
