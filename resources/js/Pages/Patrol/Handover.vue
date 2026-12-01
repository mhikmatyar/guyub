<script setup>
import { usePage } from '@inertiajs/vue3';
import { Check, ChevronLeft } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import MoneyBig from '@/Components/MoneyBig.vue';
import SyncChip from '@/Components/SyncChip.vue';
import PhoneScreen from '@/Layouts/PhoneScreen.vue';
import { formatNumber, formatRupiah } from '@/lib/format';
import { summary } from '@/lib/patrolInput';
import { tenantUrl } from '@/lib/tenant';
import { queueSubmission } from '@/offline/syncQueue';
import { usePatrolSession } from '@/offline/usePatrolSession';

// P5 — Serahkan (docs/mockup-v2; FLOWS: /ronda/serah): ringkasan malam ini, lalu "Kirim Laporan & Serahkan".
// Angkanya dihitung di HP dari data halaman + catatan yang belum terkirim, jadi benar walau tanpa sinyal.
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
    // [{ block, houses: [{ id, code, number, occupant | null, amount | null, updated_at | null }] }]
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
});

// ?sesi= menjaga sesi yang dibuka tetap sama bila ini sesi malam sebelumnya (T-70).
const sesiQuery = `?sesi=${props.session.id}`;
const inputUrl = tenantUrl('ronda/input') + sesiQuery;
const doneUrl = tenantUrl('ronda/selesai') + sesiQuery;

const { slug, sessionId, blocks, pending, submission, ready, flush } = usePatrolSession(props);

const totals = computed(() => summary(blocks));
const vacant = computed(() => blocks.flatMap((block) => block.houses).filter((house) => house.occupant === null).length);

// Per blok: berapa rumah yang setor dan berapa rupiahnya.
const perBlock = computed(() =>
    blocks.map((block) => {
        const paid = block.houses.filter((house) => house.occupant !== null && house.amount > 0);

        return { block: block.block, paid: paid.length, amount: paid.reduce((sum, house) => sum + house.amount, 0) };
    }),
);

const error = ref(null);
const submitting = ref(false);

// Sudah diserahkan (dari HP ini atau HP lain): langsung ke layar konfirmasi.
const alreadySubmitted = computed(() => submission.value !== null || props.session.status !== 'open');

watch([ready, alreadySubmitted], ([isReady, isSubmitted]) => {
    if (isReady && isSubmitted && !submitting.value) {
        window.location.replace(doneUrl);
    }
});

async function submit() {
    const message = `Serahkan laporan ${formatRupiah(totals.value.total)} dari ${totals.value.houses} rumah?\n\nSetelah diserahkan, nominal tidak bisa diubah lagi.`;

    if (!window.confirm(message)) {
        return;
    }

    error.value = null;
    submitting.value = true;

    // Disimpan di HP dulu, baru dikirim: tanpa sinyal pun laporan tidak hilang.
    await queueSubmission(slug, sessionId);
    const result = await flush();

    if (result && !result.ok && (result.kind === 'error' || result.kind === 'locked')) {
        // Ditolak server, mis. ada rumah yang ternyata belum tercatat di sana.
        error.value = result.message;
        submitting.value = false;

        return;
    }

    window.location.assign(doneUrl);
}
</script>

<template>
    <PhoneScreen title="Serah Terima" brand>
        <template #top>
            <!-- Tautan biasa: layar ini harus tetap bisa berpindah saat tanpa sinyal (salinan di HP). -->
            <a :href="inputUrl" class="flex min-h-11 items-center gap-1 text-[15px] font-bold text-muted">
                <ChevronLeft :size="20" :stroke-width="2.2" aria-hidden="true" />
                Kembali
            </a>
            <SyncChip :pending="pending" @retry="flush" />
        </template>

        <div class="flex flex-col gap-3">
            <div class="px-1">
                <Eyebrow>Serah terima</Eyebrow>
                <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]">Serahkan ke bendahara</h1>
            </div>

            <AppCard class="!p-[18px]" data-testid="summary">
                <p class="text-sm font-semibold text-muted">Total terkumpul malam ini</p>
                <p class="mt-1.5" data-testid="summary-total"><MoneyBig :amount="totals.total" :size="44" /></p>
                <p class="mt-3.5 flex items-center gap-2 border-t border-dashed border-line-strong pt-3 text-sm text-muted" data-testid="summary-recorded">
                    <Check v-if="totals.unchecked === 0" :size="16" :stroke-width="3" class="shrink-0 text-primary" aria-hidden="true" />
                    <span><b class="text-ink">{{ totals.houses - totals.unchecked }} dari {{ totals.houses }}</b> rumah tercatat</span>
                </p>
            </AppCard>

            <dl class="grid grid-cols-3 gap-2">
                <div class="rounded-tile border border-line bg-surface px-3 py-3">
                    <dd class="text-2xl leading-tight font-extrabold" data-testid="summary-paid">{{ totals.paid }}</dd>
                    <dt class="text-[13px] leading-tight whitespace-nowrap text-muted">setor</dt>
                </div>
                <div class="rounded-tile border border-line bg-surface px-3 py-3">
                    <dd class="text-2xl leading-tight font-extrabold" data-testid="summary-empty">{{ totals.empty }}</dd>
                    <dt class="text-[13px] leading-tight whitespace-nowrap text-muted">wadah kosong</dt>
                </div>
                <div class="rounded-tile border border-line bg-surface px-3 py-3">
                    <dd class="text-2xl leading-tight font-extrabold" data-testid="summary-vacant">{{ vacant }}</dd>
                    <dt class="text-[13px] leading-tight whitespace-nowrap text-muted">tak dihuni</dt>
                </div>
            </dl>

            <AppCard v-if="perBlock.length > 0" class="!px-[18px] !py-1">
                <ul class="divide-y divide-line">
                    <li v-for="item in perBlock" :key="item.block" class="flex justify-between gap-3 py-3 text-[15px]" data-testid="summary-block">
                        <span class="font-bold">Blok {{ item.block }} <span class="font-medium text-muted">· {{ item.paid }} setor</span></span>
                        <span class="font-bold">{{ formatNumber(item.amount) }}</span>
                    </li>
                </ul>
            </AppCard>

            <p class="px-1 text-sm text-muted">Petugas hadir: <b class="text-ink">{{ attendees.join(', ') || '-' }}</b></p>

            <p v-if="pending > 0" role="status" class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-3 text-sm leading-normal font-semibold text-warn" data-testid="pending-note">
                {{ pending }} catatan masih tersimpan di HP, menunggu sinyal. Laporan tetap bisa diserahkan; semuanya terkirim begitu ada sinyal.
            </p>

            <p v-if="error" role="alert" class="rounded-input bg-danger-soft px-3.5 py-3 text-sm leading-normal font-semibold text-danger" data-testid="handover-error">
                {{ error }} Kembali ke catatan rumah untuk melengkapinya.
            </p>

            <p class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-3 text-sm leading-normal font-semibold text-warn">
                Setelah diserahkan, nominal tidak bisa diubah. Serahkan uangnya ke bendahara untuk dicocokkan.
            </p>
        </div>

        <template #footer>
            <AppButton v-if="totals.unchecked > 0" size="lg" disabled data-testid="handover-button">Masih {{ totals.unchecked }} rumah belum dicek</AppButton>
            <AppButton v-else size="lg" :loading="submitting" :disabled="!ready" data-testid="handover-button" @click="submit">Kirim Laporan &amp; Serahkan</AppButton>
        </template>
    </PhoneScreen>
</template>
