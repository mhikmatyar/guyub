<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppCard from '@/Components/AppCard.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import LogoutButton from '@/Components/LogoutButton.vue';
import SyncChip from '@/Components/SyncChip.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import PhoneScreen from '@/Layouts/PhoneScreen.vue';
import { formatDayMonth } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';
import { forgetOfflinePages, patrolPages, prepareOffline } from '@/offline/serviceWorker';
import { flushAll, pendingCount } from '@/offline/syncQueue';

// Beranda petugas ronda: status malam ini dan pintu masuk ke absensi, input, laporan, dan riwayat.
// (Tidak ada di mockup v2; memakai komponen dan token yang sama dengan P1–P6.)
const props = defineProps({
    // { date, weekday, duty_weekday, blocked_reason,
    //   session: { id, status: 'open' | 'submitted' | 'confirmed', attendee_ids, attendees } | null }
    tonight: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const tenant = computed(() => page.props.tenant);
const status = computed(() => page.props.flash?.status);

const session = computed(() => props.tonight.session);
const isOpen = computed(() => session.value?.status === 'open');
// Sesi pengganti dibuka pengurus tanpa daftar hadir: petugas absen dulu sebelum mencatat.
const needsAttendance = computed(() => isOpen.value && session.value.attendees.length === 0);
const attendanceUrl = tenantUrl('ronda/hadir');
const inputUrl = tenantUrl('ronda/input');
const doneUrl = tenantUrl('ronda/selesai');
const historyUrl = tenantUrl('ronda/riwayat');

/* ---------- Catatan yang masih tersimpan di HP (belum terkirim) ---------- */

const slug = page.props.tenant.slug;
const unsent = ref(0);

async function sendUnsent() {
    unsent.value = await flushAll(slug).catch(() => pendingCount(slug).catch(() => 0));
}

// Keluar dicegah selama masih ada catatan yang belum terkirim (PRD F-13): dicoba kirim dulu.
async function logoutGuard() {
    await sendUnsent();

    return unsent.value > 0
        ? `Masih ada ${unsent.value} catatan yang tersimpan di HP ini dan belum terkirim. Jangan keluar dulu: cari sinyal, tunggu sampai terkirim, baru keluar.`
        : null;
}

onMounted(() => {
    sendUnsent();
    window.addEventListener('online', sendUnsent);

    if (navigator.onLine) {
        prepareOffline(props.tonight.session ? patrolPages(slug) : undefined);
    }
});

onBeforeUnmount(() => window.removeEventListener('online', sendUnsent));

const sessionBadges = {
    open: { label: 'Sedang berjalan', tone: 'warning' },
    submitted: { label: 'Sudah diserahkan', tone: 'success' },
    confirmed: { label: 'Sudah dikonfirmasi bendahara', tone: 'success' },
};

const primaryLink = 'flex min-h-16 items-center justify-center rounded-button bg-primary px-5 text-center text-[18px] font-extrabold text-on-primary';
const secondaryLink = 'flex min-h-14 items-center justify-center rounded-tile border border-line-strong bg-surface px-5 text-center text-base font-bold';
</script>

<template>
    <PhoneScreen title="Ronda">
        <template #top>
            <Eyebrow class="min-w-0">{{ tenant.name }}</Eyebrow>
            <div class="flex shrink-0 items-center gap-2">
                <SyncChip :pending="unsent" @retry="sendUnsent" />
                <ThemeToggle />
            </div>
        </template>

        <div class="flex flex-col gap-3">
            <div class="px-1 pt-1">
                <h1 class="text-[30px] leading-tight font-extrabold tracking-[-0.03em]">{{ group.name }}</h1>
                <p class="mt-1 text-[15px] text-muted">Jadwal ronda setiap <span class="font-bold text-primary-text">{{ tonight.duty_weekday }} malam</span></p>
            </div>

            <p v-if="status" role="status" class="rounded-input bg-primary-soft px-3.5 py-2.5 text-[15px] font-bold text-primary-text">{{ status }}</p>

            <AppCard class="!p-[18px]" data-testid="tonight-card">
                <div class="flex flex-col gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <Eyebrow>Ronda malam ini</Eyebrow>
                        <AppBadge v-if="session" :tone="sessionBadges[session.status].tone">{{ sessionBadges[session.status].label }}</AppBadge>
                    </div>
                    <p class="text-2xl leading-tight font-extrabold tracking-[-0.02em]" data-testid="tonight-date">{{ formatDayMonth(tonight.date) }}</p>

                    <p v-if="needsAttendance" class="text-[15px] leading-snug text-muted" data-testid="substitute-note">
                        Sesi malam ini dibukakan pengurus untuk kelompok ini. Centang dulu siapa saja yang hadir, lalu mulai keliling.
                    </p>
                    <div v-else-if="session" class="mt-1 flex flex-col gap-1.5 border-t border-dashed border-line-strong pt-3">
                        <span class="text-sm text-muted">Petugas hadir ({{ session.attendees.length }})</span>
                        <ul class="flex flex-wrap gap-1.5" data-testid="attendees">
                            <li v-for="name in session.attendees" :key="name"><AppBadge>{{ name }}</AppBadge></li>
                        </ul>
                    </div>
                    <div
                        v-else-if="tonight.blocked_reason"
                        class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-2.5 text-warn"
                        data-testid="blocked-reason"
                    >
                        <p class="text-[15px] leading-snug font-semibold">{{ tonight.blocked_reason }}</p>
                        <p v-if="tonight.night_note" class="mt-1 text-[13px] leading-snug font-medium" data-testid="night-note">{{ tonight.night_note }}</p>
                    </div>
                    <p v-else class="text-[15px] leading-snug text-muted">Belum dimulai. Centang dulu siapa saja yang hadir, lalu mulai keliling.</p>
                </div>
            </AppCard>

            <Link v-if="isOpen && !needsAttendance" :href="attendanceUrl" :class="secondaryLink">Ubah daftar hadir</Link>
            <Link :href="historyUrl" :class="secondaryLink" data-testid="history-link">Riwayat Ronda Kelompok</Link>

            <p
                v-if="unsent > 0"
                role="status"
                class="flex items-start gap-2 rounded-input border border-warn-line bg-warn-soft px-3.5 py-2.5 text-[15px] leading-snug font-semibold text-warn"
                data-testid="unsent-notice"
            >
                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-accent" aria-hidden="true"></span>
                {{ unsent }} catatan tersimpan di HP, menunggu sinyal. Akan terkirim sendiri begitu ada sinyal.
            </p>

            <LogoutButton path="ronda/keluar" :guard="logoutGuard" :after-logout="forgetOfflinePages" />
        </div>

        <template v-if="session || !tonight.blocked_reason" #footer>
            <Link v-if="!session || needsAttendance" :href="attendanceUrl" :class="primaryLink">Absen &amp; Mulai Keliling</Link>
            <Link v-else-if="isOpen" :href="inputUrl" :class="primaryLink">Lanjut Catat Jimpitan</Link>
            <a v-else :href="doneUrl" :class="primaryLink">Lihat Laporan Malam Ini</a>
        </template>
    </PhoneScreen>
</template>
