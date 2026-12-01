<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppCard from '@/Components/AppCard.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import LogoutButton from '@/Components/LogoutButton.vue';
import SyncChip from '@/Components/SyncChip.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import PhoneScreen from '@/Layouts/PhoneScreen.vue';
import { formatEyebrowDate, greeting } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';
import { forgetOfflinePages, patrolPages, prepareOffline } from '@/offline/serviceWorker';
import { flushAll, pendingCount } from '@/offline/syncQueue';

// Beranda petugas ronda (docs/mockup Beranda): sapaan, sesi malam ini, petugas hadir, dan sesi sebelumnya yang belum diserahkan.
const props = defineProps({
    // { date, weekday, duty_weekday, blocked_reason, night_note,
    //   session: { id, status: 'open' | 'submitted' | 'confirmed', attendee_ids, attendees } | null,
    //   previous: { id, date, houses } | null }
    tonight: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const status = computed(() => page.props.flash?.status);

const session = computed(() => props.tonight.session);
const isOpen = computed(() => session.value?.status === 'open');
// Sesi pengganti dibuka pengurus tanpa daftar hadir: petugas absen dulu sebelum mencatat.
const needsAttendance = computed(() => isOpen.value && session.value.attendees.length === 0);
// Progres cek rumah, mis. 7/74 (bilah dan angka di kartu sesi malam ini).
const progress = computed(() => {
    if (!session.value || session.value.houses === 0) {
        return 0;
    }

    return Math.min(100, Math.round((session.value.recorded / session.value.houses) * 100));
});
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
</script>

<template>
    <PhoneScreen title="Ronda" brand>
        <template #top>
            <div class="ml-auto flex shrink-0 items-center gap-2">
                <SyncChip :pending="unsent" @retry="sendUnsent" />
                <ThemeToggle />
            </div>
        </template>

        <div class="flex flex-col gap-3">
            <div class="px-1 pt-1">
                <Eyebrow>{{ group.name }} · {{ formatEyebrowDate(tonight.date) }}</Eyebrow>
                <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]" data-testid="greeting">{{ greeting() }}</h1>
            </div>

            <p v-if="status" role="status" class="rounded-input bg-primary-soft px-3.5 py-2.5 text-[15px] font-bold text-primary-text">{{ status }}</p>

            <AppCard class="!p-[18px]" data-testid="tonight-card">
                <div class="flex flex-col gap-2">
                    <Eyebrow>Sesi malam ini</Eyebrow>
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-2xl leading-tight font-extrabold tracking-[-0.02em]" data-testid="tonight-date">
                            {{ session ? sessionBadges[session.status].label : 'Belum dimulai' }}
                        </p>
                        <span
                            v-if="session && session.houses > 0"
                            class="shrink-0 rounded-full bg-primary-soft px-2.5 py-1 font-mono text-sm font-semibold text-primary-text"
                            data-testid="progress-count"
                        >{{ session.recorded }}/{{ session.houses }}</span>
                    </div>
                    <div v-if="session && session.houses > 0" class="h-1.5 overflow-hidden rounded-full bg-surface-2" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100" aria-label="Progres cek rumah">
                        <div class="h-full rounded-full bg-primary" :style="{ width: `${progress}%` }"></div>
                    </div>

                    <p v-if="needsAttendance" class="text-[15px] leading-snug text-muted" data-testid="substitute-note">
                        Sesi malam ini dibukakan pengurus untuk kelompok ini. Centang dulu siapa saja yang hadir, lalu mulai keliling.
                    </p>
                    <div
                        v-else-if="tonight.blocked_reason"
                        class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-2.5 text-warn"
                        data-testid="blocked-reason"
                    >
                        <p class="text-[15px] leading-snug font-semibold">{{ tonight.blocked_reason }}</p>
                        <p v-if="tonight.night_note" class="mt-1 text-[13px] leading-snug font-medium" data-testid="night-note">{{ tonight.night_note }}</p>
                    </div>
                    <p v-else-if="!session" class="text-[15px] leading-snug text-muted">Belum dimulai. Centang dulu siapa saja yang hadir, lalu mulai keliling.</p>
                </div>
            </AppCard>

            <AppCard v-if="session && session.attendees.length > 0" class="!p-[18px]" data-testid="attendees-card">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex min-w-0 flex-col gap-1">
                        <span class="text-sm text-muted">Petugas hadir</span>
                        <span class="truncate text-[15px] font-bold" data-testid="attendees">{{ session.attendees.join(', ') }}</span>
                    </div>
                    <Link v-if="isOpen && !needsAttendance" :href="attendanceUrl" class="shrink-0 text-sm font-bold text-primary-text underline">Ubah</Link>
                </div>
            </AppCard>

            <!-- Sesi malam sebelumnya belum diserahkan: bisa dilanjutkan dari sini (T-70). -->
            <Link
                v-if="tonight.previous"
                :href="`${inputUrl}?sesi=${tonight.previous.id}`"
                class="flex flex-col gap-1 rounded-card border border-warn-line bg-warn-soft px-[18px] py-4"
                data-testid="previous-session"
            >
                <span class="text-[15px] font-extrabold text-warn">Sesi sebelumnya belum diserahkan</span>
                <span class="text-[13px] text-muted">{{ formatEyebrowDate(tonight.previous.date) }} · {{ tonight.previous.houses }} rumah tercatat</span>
                <span class="mt-1 text-sm font-bold text-primary-text">Lanjutkan ›</span>
            </Link>

            <Link :href="historyUrl" class="flex min-h-11 items-center justify-center text-[15px] font-bold text-primary-text" data-testid="history-link">Riwayat ronda</Link>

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
            <Link v-else-if="isOpen" :href="inputUrl" :class="primaryLink">Mulai catat jimpitan</Link>
            <a v-else :href="doneUrl" :class="primaryLink">Lihat Laporan Malam Ini</a>
        </template>
    </PhoneScreen>
</template>
