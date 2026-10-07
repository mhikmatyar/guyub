<script setup>
import { useForm } from '@inertiajs/vue3';
import { CircleAlert } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import BottomSheet from '@/Components/BottomSheet.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import { formatDayMonth } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Malam ronda untuk pengurus (F-03, F-04): status malam ini, tombol "sesi pengganti" (tukar jadwal)
// dan "tidak ada ronda", serta malam yang terlewat tanpa keterangan (kotak merah, mockup v2 B1).
const props = defineProps({
    // { tonight: { date, status, group, substitute, scheduled_group, reason }, missed: [date],
    //   noSession: [{ date, reason }], groups: [{ id, name, weekday, scheduled }], maxReason }
    nights: {
        type: Object,
        required: true,
    },
});

const MISSED_SHOWN = 3;

const tonight = computed(() => props.nights.tonight);
const badges = {
    none: { label: 'Belum mulai', tone: 'neutral' },
    open: { label: 'Sedang berjalan', tone: 'warning' },
    submitted: { label: 'Menunggu serah terima', tone: 'warning' },
    confirmed: { label: 'Selesai', tone: 'success' },
    no_session: { label: 'Tidak ada ronda', tone: 'neutral' },
};

const showAllMissed = ref(false);
const missed = computed(() => (showAllMissed.value ? props.nights.missed : props.nights.missed.slice(0, MISSED_SHOWN)));
const hiddenMissed = computed(() => props.nights.missed.length - missed.value.length);

/* ---------- Sesi pengganti ---------- */

// Kelompok yang memang bertugas malam ini bisa membuka sesinya sendiri, jadi bukan pilihan pengganti.
const substitutes = computed(() => props.nights.groups.filter((group) => !group.scheduled));
const substituteOpen = ref(false);
const substituteForm = useForm({ group_id: null });
const chosenGroup = computed(() => substitutes.value.find((group) => group.id === substituteForm.group_id) ?? null);

function openSubstitute() {
    substituteForm.reset();
    substituteForm.clearErrors();
    substituteOpen.value = true;
}

function submitSubstitute() {
    substituteForm.post(tenantUrl('malam/pengganti'), {
        preserveScroll: true,
        onSuccess: () => (substituteOpen.value = false),
    });
}

/* ---------- Tidak ada ronda ---------- */

const quickReasons = ['Hujan deras', 'Petugas berhalangan', 'Libur hari raya'];
const noSessionOpen = ref(false);
const noSessionForm = useForm({ date: null, reason: '' });

function openNoSession(date) {
    noSessionForm.reset();
    noSessionForm.clearErrors();
    noSessionForm.date = date;
    noSessionOpen.value = true;
}

function submitNoSession() {
    noSessionForm.post(tenantUrl('malam/tidak-ada-sesi'), {
        preserveScroll: true,
        onSuccess: () => (noSessionOpen.value = false),
    });
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <AppCard class="flex flex-col gap-3 !p-[18px]" data-testid="tonight-night">
            <div class="flex items-center justify-between gap-2">
                <Eyebrow>Sesi malam ini</Eyebrow>
                <AppBadge :tone="badges[tonight.status].tone" data-testid="tonight-status">{{ badges[tonight.status].label }}</AppBadge>
            </div>

            <div>
                <p class="text-base font-bold">{{ formatDayMonth(tonight.date) }}</p>
                <p class="text-sm leading-normal text-muted" data-testid="tonight-detail">
                    <template v-if="tonight.status === 'no_session'">{{ tonight.reason }}</template>
                    <template v-else-if="tonight.status !== 'none'">
                        {{ tonight.group ?? 'Sesi pengganti' }}<span v-if="tonight.substitute"> · sesi pengganti</span>
                    </template>
                    <template v-else-if="tonight.scheduled_group">Jadwal {{ tonight.scheduled_group }}. Belum ada yang memulai.</template>
                    <template v-else>Tidak ada kelompok yang terjadwal malam ini.</template>
                </p>
            </div>

            <div v-if="tonight.status === 'none'" class="grid grid-cols-2 gap-2">
                <AppButton variant="secondary" size="sm" class="!px-2 !text-[15px] whitespace-nowrap" :disabled="substitutes.length === 0" data-testid="substitute-open" @click="openSubstitute">
                    Sesi Pengganti
                </AppButton>
                <AppButton variant="secondary" size="sm" class="!px-2 !text-[15px] whitespace-nowrap" data-testid="no-session-open" @click="openNoSession(tonight.date)">Tidak Ada Ronda</AppButton>
            </div>
        </AppCard>

        <button
            v-for="date in missed"
            :key="date"
            type="button"
            class="flex cursor-pointer items-center justify-between gap-3 rounded-card bg-danger-soft px-4 py-3.5 text-left"
            data-testid="missed-night"
            @click="openNoSession(date)"
        >
            <span class="flex items-start gap-2.5">
                <CircleAlert :size="18" :stroke-width="2.2" class="mt-0.5 shrink-0 text-danger" aria-hidden="true" />
                <span class="text-sm leading-[1.45] font-semibold text-danger">{{ formatDayMonth(date) }} belum ada sesi maupun keterangan</span>
            </span>
            <span class="shrink-0 text-sm font-extrabold text-danger">Catat ›</span>
        </button>

        <button
            v-if="hiddenMissed > 0"
            type="button"
            class="min-h-11 cursor-pointer text-sm font-bold text-danger"
            data-testid="missed-more"
            @click="showAllMissed = true"
        >
            Tampilkan {{ hiddenMissed }} malam lain yang belum ada keterangan
        </button>

        <AppCard v-if="nights.noSession.length > 0" class="!px-[18px] !py-1" data-testid="no-session-list">
            <ul class="divide-y divide-line">
                <li v-for="night in nights.noSession" :key="night.date" class="flex flex-col py-3">
                    <span class="text-[15px] font-bold">{{ formatDayMonth(night.date) }} <span class="font-medium text-muted">· tidak ada ronda</span></span>
                    <span class="text-[13px] leading-normal text-muted italic">{{ night.reason }}</span>
                </li>
            </ul>
        </AppCard>

        <BottomSheet v-model:open="substituteOpen" title="Buka sesi pengganti">
            <form class="flex flex-col gap-3.5" @submit.prevent="submitSubstitute">
                <p class="text-[15px] leading-normal text-muted">
                    Untuk tukar jadwal malam ini, <b class="text-ink">{{ formatDayMonth(tonight.date) }}</b>. Pilih kelompok yang menggantikan; kelompok itu lalu masuk
                    dengan PIN-nya sendiri.
                </p>

                <fieldset class="flex flex-col gap-2">
                    <legend class="sr-only">Kelompok pengganti</legend>
                    <label
                        v-for="group in substitutes"
                        :key="group.id"
                        :class="[
                            'flex min-h-14 cursor-pointer items-center justify-between gap-3 rounded-tile px-4',
                            substituteForm.group_id === group.id ? 'border-[1.5px] border-primary bg-primary-soft' : 'border border-line-strong bg-surface',
                        ]"
                    >
                        <span class="flex items-center gap-3">
                            <input v-model="substituteForm.group_id" type="radio" name="group_id" :value="group.id" class="size-5 accent-primary" />
                            <span class="text-base font-bold">{{ group.name }}</span>
                        </span>
                        <span class="text-[13px] text-muted">biasanya {{ group.weekday }}</span>
                    </label>
                </fieldset>

                <p v-if="substituteForm.errors.group_id" role="alert" class="rounded-input bg-danger-soft px-3.5 py-3 text-sm font-semibold text-danger" data-testid="substitute-error">
                    {{ substituteForm.errors.group_id }}
                </p>

                <AppButton v-if="!chosenGroup" size="lg" disabled>Pilih kelompok dulu</AppButton>
                <AppButton v-else type="submit" size="lg" :loading="substituteForm.processing" data-testid="substitute-submit">
                    Buka Sesi untuk {{ chosenGroup.name }}
                </AppButton>
            </form>
        </BottomSheet>

        <BottomSheet v-model:open="noSessionOpen" title="Tidak ada ronda">
            <form class="flex flex-col gap-3.5" @submit.prevent="submitNoSession">
                <p class="text-[15px] leading-normal text-muted">
                    Malam <b class="text-ink">{{ formatDayMonth(noSessionForm.date) }}</b> dicatat tanpa ronda. Kewajiban iuran tiap rumah tetap berjalan; uang di wadah
                    terambil di ronda berikutnya.
                </p>

                <div class="flex flex-col gap-2">
                    <label for="no-session-reason" class="text-sm font-bold">Alasan <span class="text-danger">· wajib</span></label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="reason in quickReasons"
                            :key="reason"
                            type="button"
                            class="min-h-11 cursor-pointer rounded-full border border-line-strong bg-surface px-3.5 text-sm font-bold"
                            @click="noSessionForm.reason = reason"
                        >
                            {{ reason }}
                        </button>
                    </div>
                    <textarea
                        id="no-session-reason"
                        v-model="noSessionForm.reason"
                        rows="2"
                        :maxlength="nights.maxReason"
                        placeholder="Mis. hujan deras sampai pagi."
                        :class="[
                            'min-h-[76px] w-full rounded-input bg-surface px-4 py-3 text-[15px] leading-normal text-ink placeholder:text-muted focus:border-[1.5px] focus:border-primary focus:outline-none',
                            noSessionForm.errors.reason ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                        ]"
                        data-testid="no-session-reason"
                    ></textarea>
                </div>

                <p
                    v-if="noSessionForm.errors.reason || noSessionForm.errors.date"
                    role="alert"
                    class="rounded-input bg-danger-soft px-3.5 py-3 text-sm font-semibold text-danger"
                    data-testid="no-session-error"
                >
                    {{ noSessionForm.errors.reason || noSessionForm.errors.date }}
                </p>

                <AppButton v-if="noSessionForm.reason.trim() === ''" size="lg" disabled>Isi alasannya dulu</AppButton>
                <AppButton v-else type="submit" size="lg" :loading="noSessionForm.processing" data-testid="no-session-submit">Simpan Keterangan</AppButton>
            </form>
        </BottomSheet>
    </div>
</template>
