<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppCard from '@/Components/AppCard.vue';
import LogoutButton from '@/Components/LogoutButton.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatDateLong } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';
import { forgetOfflinePages, patrolPages, prepareOffline } from '@/offline/serviceWorker';
import { flushAll, pendingCount } from '@/offline/syncQueue';

// Beranda petugas ronda: status malam ini dan pintu masuk ke absensi.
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

const linkClass = 'flex min-h-16 items-center justify-center rounded-button bg-primary px-5 text-[19px] font-extrabold text-on-primary';
</script>

<template>
    <AppLayout title="Ronda">
        <div class="flex flex-col gap-3">
            <AppCard variant="primary">
                <p class="text-[15px] font-semibold opacity-90">{{ tenant.name }}</p>
                <h1 class="text-[26px] leading-tight font-extrabold">{{ group.name }}</h1>
                <p class="mt-1 text-[15px] opacity-90">Jadwal ronda setiap {{ tonight.duty_weekday }} malam</p>
            </AppCard>

            <p v-if="status" role="status" class="rounded-xl bg-success-soft px-4 py-3 text-[15px] font-bold text-success">{{ status }}</p>

            <AppCard data-testid="tonight-card">
                <div class="flex flex-col gap-2">
                    <span class="text-[13px] font-bold text-muted">RONDA MALAM INI</span>
                    <span class="text-xl font-extrabold" data-testid="tonight-date">{{ formatDateLong(tonight.date) }}</span>

                    <template v-if="session">
                        <AppBadge :tone="sessionBadges[session.status].tone" class="self-start">{{ sessionBadges[session.status].label }}</AppBadge>
                        <div class="mt-1 flex flex-col gap-1">
                            <span class="text-[15px] font-bold">Petugas hadir ({{ session.attendees.length }})</span>
                            <ul class="flex flex-wrap gap-1.5" data-testid="attendees">
                                <li v-for="name in session.attendees" :key="name"><AppBadge>{{ name }}</AppBadge></li>
                            </ul>
                        </div>
                    </template>
                    <p v-else-if="tonight.blocked_reason" class="rounded-xl bg-pending-soft px-3 py-2.5 text-[15px] leading-snug font-semibold text-warning" data-testid="blocked-reason">
                        {{ tonight.blocked_reason }}
                    </p>
                    <p v-else class="text-[15px] leading-snug text-muted">Belum dimulai. Centang dulu siapa saja yang hadir, lalu mulai keliling.</p>
                </div>
            </AppCard>

            <Link v-if="!tonight.blocked_reason && !session" :href="attendanceUrl" :class="linkClass">Absen &amp; Mulai Keliling</Link>
            <template v-else-if="session">
                <Link v-if="isOpen" :href="inputUrl" :class="linkClass">Lanjut Catat Jimpitan</Link>
                <a v-else :href="doneUrl" :class="linkClass">Lihat Laporan Malam Ini</a>
                <Link
                    v-if="isOpen"
                    :href="attendanceUrl"
                    class="flex min-h-14 items-center justify-center rounded-button border border-line-strong px-5 text-[17px] font-semibold"
                >
                    Ubah daftar hadir
                </Link>
            </template>

            <Link
                :href="historyUrl"
                class="flex min-h-14 items-center justify-center rounded-button border border-line-strong px-5 text-[17px] font-semibold"
                data-testid="history-link"
            >
                Riwayat Ronda Kelompok
            </Link>

            <p
                v-if="unsent > 0"
                role="status"
                class="flex items-start gap-2 rounded-xl border border-pending-line bg-[#FFF1D6] px-3 py-2.5 text-[15px] leading-snug font-semibold text-[#7A4A00]"
                data-testid="unsent-notice"
            >
                <span class="mt-1.5 size-2.5 shrink-0 rounded-full bg-[#D98E04]" aria-hidden="true"></span>
                {{ unsent }} catatan tersimpan di HP, menunggu sinyal. Akan terkirim sendiri begitu ada sinyal.
            </p>

            <LogoutButton path="ronda/keluar" :guard="logoutGuard" :after-logout="forgetOfflinePages" />
        </div>
    </AppLayout>
</template>
