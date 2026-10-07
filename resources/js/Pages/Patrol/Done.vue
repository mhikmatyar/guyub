<script setup>
import { usePage } from '@inertiajs/vue3';
import { Check } from 'lucide-vue-next';
import { computed, watch } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import MoneyBig from '@/Components/MoneyBig.vue';
import PhoneScreen from '@/Layouts/PhoneScreen.vue';
import { formatDateDots, formatRupiah } from '@/lib/format';
import { summary } from '@/lib/patrolInput';
import { tenantUrl } from '@/lib/tenant';
import { fillTemplate, whatsAppShareUrl } from '@/lib/whatsapp';
import { usePatrolSession } from '@/offline/usePatrolSession';

// P6 — Terkirim (docs/mockup-v2; FLOWS: /ronda/selesai; PRD F-13, F-15a): lingkaran centang besar,
// total, jumlah rumah, status kirim yang jelas, dan pesan untuk grup WA.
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

// Pratinjau meniru WhatsApp: teks di antara tanda bintang tampil tebal.
const previewParts = computed(() =>
    message.value.split(/(\*[^*\n]+\*)/g).map((part) => (/^\*[^*\n]+\*$/.test(part) ? { bold: true, text: part.slice(1, -1) } : { bold: false, text: part })),
);

// Belum pernah diserahkan sama sekali: halaman ini belum waktunya dibuka.
watch([ready, delivered, waiting], ([isReady, isDelivered, isWaiting]) => {
    if (isReady && !isDelivered && !isWaiting) {
        window.location.replace(handoverUrl);
    }
});
</script>

<template>
    <PhoneScreen title="Laporan Diserahkan" :footer-border="false">
        <div v-if="ready && (delivered || waiting)" class="flex flex-col items-center gap-3 pt-6 text-center" data-testid="done">
            <span class="grid size-24 place-items-center rounded-full bg-primary-soft" data-testid="big-check">
                <span class="grid size-[68px] place-items-center rounded-full bg-wa text-on-wa">
                    <Check :size="38" :stroke-width="3" aria-hidden="true" />
                </span>
            </span>

            <Eyebrow class="mt-1.5">{{ formatDateDots(session.date) }} · {{ group.name }}</Eyebrow>
            <h1 class="text-[28px] leading-tight font-extrabold tracking-[-0.03em]" data-testid="done-title">
                {{ delivered ? 'Laporan sudah terkirim' : 'Laporan tersimpan di HP' }}
            </h1>
            <p data-testid="done-total"><MoneyBig :amount="totals.total" :size="50" tone="primary" /></p>
            <p class="text-[15px] text-muted" data-testid="done-houses">
                <b class="text-ink">{{ totals.houses - totals.unchecked }}</b> rumah tercatat · <b class="text-ink">{{ totals.paid }}</b> setor
            </p>

            <p
                v-if="confirmed"
                role="status"
                class="flex items-center gap-2 rounded-full bg-primary-soft px-3 py-[7px] text-[13px] font-bold text-primary-text"
                data-testid="done-status"
            >
                <span class="size-2 rounded-full bg-primary" aria-hidden="true"></span>
                Sudah dikonfirmasi bendahara
            </p>
            <p
                v-else-if="delivered"
                role="status"
                class="flex items-center gap-2 rounded-full bg-primary-soft px-3 py-[7px] text-[13px] font-bold text-primary-text"
                data-testid="done-status"
            >
                <span class="size-2 rounded-full bg-primary" aria-hidden="true"></span>
                Terkirim ke server
            </p>
            <div v-else class="flex w-full flex-col gap-2">
                <p
                    role="status"
                    class="flex items-start gap-2 rounded-input border border-warn-line bg-warn-soft px-3.5 py-3 text-left text-sm leading-normal font-bold text-warn"
                    data-testid="done-status"
                >
                    <span class="mt-1.5 size-2 shrink-0 rounded-full bg-accent" aria-hidden="true"></span>
                    <span>
                        Tersimpan di HP, menunggu sinyal.
                        <span class="block font-semibold">Laporan terkirim sendiri begitu ada sinyal. Jangan keluar dari aplikasi dulu.</span>
                    </span>
                </p>
                <AppButton variant="secondary" size="sm" :loading="sending" data-testid="retry-button" @click="flush">
                    {{ sending ? 'Mencoba mengirim…' : 'Coba kirim sekarang' }}
                </AppButton>
            </div>

            <p v-if="pending > 0 && delivered" class="text-sm text-muted">{{ pending }} catatan masih menunggu dikirim.</p>

            <AppCard class="mt-2.5 w-full !px-[18px] text-left">
                <Eyebrow as="h2" class="mb-2.5">Pesan grup WA</Eyebrow>
                <p class="text-sm leading-[1.65] whitespace-pre-wrap" data-testid="wa-preview">
                    <template v-for="(part, index) in previewParts" :key="index"><b v-if="part.bold">{{ part.text }}</b><template v-else>{{ part.text }}</template></template>
                </p>
            </AppCard>
        </div>

        <template v-if="ready && (delivered || waiting)" #footer>
            <div class="flex flex-col gap-2.5">
                <!-- Dibuka di WhatsApp; petugas tinggal memilih grup dan menekan kirim. -->
                <a
                    v-if="delivered"
                    :href="shareUrl"
                    target="_blank"
                    rel="noopener"
                    class="flex min-h-16 items-center justify-center rounded-button bg-wa px-5 text-center text-[18px] font-extrabold text-on-wa"
                    data-testid="wa-button"
                >
                    Kirim ke Grup WA
                </a>
                <AppButton v-else size="lg" disabled data-testid="wa-button">Kirim ke grup setelah laporan terkirim</AppButton>

                <a :href="homeUrl" class="flex min-h-[52px] items-center justify-center rounded-tile border border-line-strong bg-surface text-base font-bold" data-testid="finish-button">
                    Selesai
                </a>
            </div>
        </template>
    </PhoneScreen>
</template>
