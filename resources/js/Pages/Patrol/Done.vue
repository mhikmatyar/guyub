<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatDateLong, formatRupiah } from '@/lib/format';
import { summary } from '@/lib/patrolInput';
import { fillTemplate, whatsAppShareUrl } from '@/lib/whatsapp';
import { tenantUrl } from '@/lib/tenant';
import { usePatrolSession } from '@/offline/usePatrolSession';

// Layar konfirmasi (FLOWS: /ronda/selesai; PRD F-13): centang besar, total, jumlah rumah,
// dan status kirim yang jelas: sudah sampai ke server, atau masih tersimpan di HP.
const props = defineProps({
    // { id, date, status, editable }
    session: {
        type: Object,
        required: true,
    },
    attendees: {
        type: Array,
        required: true,
    },
    blocks: {
        type: Array,
        required: true,
    },
    quickAmounts: {
        type: Array,
        default: () => [],
    },
    maxAmount: {
        type: Number,
        default: 0,
    },
    // Pesan laporan untuk grup WA: { template, values: { perumahan, tanggal, ... }, statusLabels: { submitted, confirmed, ... } }
    whatsapp: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const homeUrl = tenantUrl('ronda');
const handoverUrl = tenantUrl('ronda/serah');

const { blocks, pending, submission, ready, sending, flush } = usePatrolSession(props);

const totals = computed(() => summary(blocks));

// Sampai ke server: menurut halaman (server) atau menurut catatan di HP setelah berhasil dikirim.
const delivered = computed(() => props.session.status !== 'open' || submission.value?.synced === 1);
// Diserahkan dari HP ini tetapi belum sampai ke server.
const waiting = computed(() => !delivered.value && submission.value?.synced === 0);
const confirmed = computed(() => props.session.status === 'confirmed');

// Pesan untuk grup WA (F-15). Total, jumlah rumah, dan status diisi dari keadaan di HP, karena
// halaman ini bisa saja salinan lama (laporan diserahkan saat tanpa sinyal).
const message = computed(() =>
    fillTemplate(props.whatsapp.template, {
        ...props.whatsapp.values,
        total: formatRupiah(totals.value.total),
        rumah_setor: String(totals.value.paid),
        rumah_kosong: String(totals.value.empty),
        status: props.whatsapp.statusLabels[confirmed.value ? 'confirmed' : 'submitted'],
    }),
);
const shareUrl = computed(() => whatsAppShareUrl(message.value));

// Belum pernah diserahkan sama sekali: halaman ini belum waktunya dibuka.
watch([ready, delivered, waiting], ([isReady, isDelivered, isWaiting]) => {
    if (isReady && !isDelivered && !isWaiting) {
        window.location.replace(handoverUrl);
    }
});
</script>

<template>
    <AppLayout title="Laporan Diserahkan">
        <div v-if="ready && (delivered || waiting)" class="flex flex-col items-center gap-4 pt-4 text-center" data-testid="done">
            <span class="flex size-28 items-center justify-center rounded-full bg-online" aria-hidden="true" data-testid="big-check">
                <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M5 12.5l4.5 4.5L19 7.5" />
                </svg>
            </span>

            <div class="flex flex-col gap-1">
                <h1 class="text-[28px] leading-tight font-extrabold" data-testid="done-title">
                    {{ delivered ? 'Laporan sudah diserahkan' : 'Laporan tersimpan di HP' }}
                </h1>
                <p class="text-[15px] text-muted">{{ group.name }} · {{ formatDateLong(session.date) }}</p>
            </div>

            <p
                v-if="delivered"
                role="status"
                class="flex min-h-11 items-center gap-2 rounded-full bg-success-soft px-4 text-[15px] font-bold text-success"
                data-testid="done-status"
            >
                <span class="size-2.5 rounded-full bg-online" aria-hidden="true"></span>
                {{ confirmed ? 'Sudah dikonfirmasi bendahara' : 'Terkirim ke server' }}
            </p>
            <div v-else class="flex w-full flex-col gap-2">
                <p
                    role="status"
                    class="flex items-start gap-2 rounded-card border border-pending-line bg-[#FFF1D6] px-4 py-3 text-left text-[16px] leading-snug font-bold text-[#7A4A00]"
                    data-testid="done-status"
                >
                    <span class="mt-1.5 size-2.5 shrink-0 rounded-full bg-[#D98E04]" aria-hidden="true"></span>
                    <span>
                        Tersimpan di HP, menunggu sinyal.
                        <span class="block text-[14px] font-semibold">Laporan terkirim sendiri begitu ada sinyal. Jangan keluar dari aplikasi dulu.</span>
                    </span>
                </p>
                <button
                    type="button"
                    class="flex min-h-12 cursor-pointer items-center justify-center rounded-input border border-line-strong bg-surface px-4 text-[15px] font-semibold"
                    :disabled="sending"
                    @click="flush"
                >
                    {{ sending ? 'Mencoba mengirim…' : 'Coba kirim sekarang' }}
                </button>
            </div>

            <div class="w-full rounded-card-lg bg-primary px-4 py-5 text-on-primary">
                <p class="text-[15px] font-semibold opacity-90">Total diserahkan ke bendahara</p>
                <p class="text-[40px] leading-tight font-extrabold" data-testid="done-total">{{ formatRupiah(totals.total) }}</p>
                <p class="mt-1 text-[16px] font-semibold opacity-90" data-testid="done-houses">
                    {{ totals.paid }} rumah setor · {{ totals.empty }} wadah kosong
                </p>
            </div>

            <div class="flex w-full flex-col items-center gap-1.5 rounded-card border border-line bg-surface px-4 py-3">
                <span class="text-[15px] font-bold">Petugas hadir ({{ attendees.length }})</span>
                <ul class="flex flex-wrap justify-center gap-1.5">
                    <li v-for="name in attendees" :key="name"><AppBadge>{{ name }}</AppBadge></li>
                </ul>
            </div>

            <p v-if="pending > 0 && delivered" class="text-sm text-muted">{{ pending }} catatan masih menunggu dikirim.</p>

            <section class="flex w-full flex-col gap-2 text-left" aria-label="Laporan untuk grup WA">
                <h2 class="text-[17px] font-extrabold">Laporan untuk grup WA</h2>
                <p class="rounded-card border border-line bg-surface px-4 py-3 text-[15px] leading-relaxed whitespace-pre-wrap" data-testid="wa-preview">{{ message }}</p>

                <!-- Dibuka di WhatsApp; petugas tinggal memilih grup dan menekan kirim. -->
                <a
                    v-if="delivered"
                    :href="shareUrl"
                    target="_blank"
                    rel="noopener"
                    class="flex min-h-16 items-center justify-center gap-2 rounded-button bg-online px-5 text-[19px] font-extrabold text-on-primary"
                    data-testid="wa-button"
                >
                    Kirim ke Grup WA
                </a>
                <AppButton v-else size="lg" disabled data-testid="wa-button">Kirim ke grup setelah laporan terkirim</AppButton>
            </section>

            <a :href="homeUrl" class="flex min-h-14 w-full items-center justify-center rounded-button border border-line-strong px-5 text-[17px] font-semibold">
                Kembali ke Beranda
            </a>
        </div>
    </AppLayout>
</template>
