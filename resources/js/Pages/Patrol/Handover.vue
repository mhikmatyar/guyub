<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatDateLong, formatRupiah } from '@/lib/format';
import { summary } from '@/lib/patrolInput';
import { tenantUrl } from '@/lib/tenant';
import { queueSubmission } from '@/offline/syncQueue';
import { usePatrolSession } from '@/offline/usePatrolSession';

// Serah terima (FLOWS: /ronda/serah): ringkasan malam ini, lalu "Kirim Laporan & Serahkan".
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

const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const inputUrl = tenantUrl('ronda/input');
const doneUrl = tenantUrl('ronda/selesai');

const { slug, sessionId, blocks, pending, submission, ready, flush } = usePatrolSession(props);

const totals = computed(() => summary(blocks));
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
    const message = `Serahkan laporan ${formatRupiah(totals.value.total)} dari ${totals.value.houses} rumah?\n\nSetelah diserahkan, catatan tidak bisa diubah lagi.`;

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
    <AppLayout title="Serah Terima">
        <div class="flex flex-col gap-3">
            <a :href="inputUrl" class="self-start text-[15px] font-bold text-primary underline">‹ Kembali ke catatan rumah</a>

            <div class="flex flex-col gap-0.5">
                <h1 class="text-[26px] leading-tight font-extrabold">Serah Terima</h1>
                <p class="text-[15px] text-muted">{{ group.name }} · {{ formatDateLong(session.date) }}</p>
            </div>

            <AppCard variant="primary" data-testid="summary">
                <p class="text-[15px] font-semibold opacity-90">Total terkumpul malam ini</p>
                <p class="text-[40px] leading-tight font-extrabold" data-testid="summary-total">{{ formatRupiah(totals.total) }}</p>
                <p class="mt-1 text-[15px] opacity-90">Serahkan uang sejumlah ini ke bendahara.</p>
            </AppCard>

            <dl class="grid grid-cols-3 gap-2 text-center">
                <div class="rounded-card border border-line bg-surface px-2 py-3">
                    <dd class="text-2xl font-extrabold text-success" data-testid="summary-paid">{{ totals.paid }}</dd>
                    <dt class="text-[13px] leading-tight text-muted">rumah setor</dt>
                </div>
                <div class="rounded-card border border-line bg-surface px-2 py-3">
                    <dd class="text-2xl font-extrabold" data-testid="summary-empty">{{ totals.empty }}</dd>
                    <dt class="text-[13px] leading-tight text-muted">wadah kosong</dt>
                </div>
                <div class="rounded-card border border-line bg-surface px-2 py-3">
                    <dd :class="['text-2xl font-extrabold', totals.unchecked > 0 ? 'text-pending' : '']" data-testid="summary-unchecked">{{ totals.unchecked }}</dd>
                    <dt class="text-[13px] leading-tight text-muted">belum dicek</dt>
                </div>
            </dl>

            <AppCard>
                <div class="flex flex-col gap-1.5">
                    <span class="text-[15px] font-bold">Petugas hadir ({{ attendees.length }})</span>
                    <ul class="flex flex-wrap gap-1.5">
                        <li v-for="name in attendees" :key="name"><AppBadge>{{ name }}</AppBadge></li>
                    </ul>
                </div>
            </AppCard>

            <p v-if="pending > 0" role="status" class="rounded-xl border border-pending-line bg-[#FFF1D6] px-3 py-2.5 text-[15px] leading-snug font-semibold text-[#7A4A00]" data-testid="pending-note">
                {{ pending }} catatan masih tersimpan di HP, menunggu sinyal. Laporan tetap bisa diserahkan; semuanya terkirim begitu ada sinyal.
            </p>

            <p v-if="error" role="alert" class="rounded-xl bg-danger-soft px-3 py-2.5 text-[15px] leading-snug font-semibold text-danger" data-testid="handover-error">
                {{ error }} Kembali ke catatan rumah untuk melengkapinya.
            </p>

            <p class="text-sm leading-snug text-muted">Setelah diserahkan, catatan malam ini tidak bisa diubah lagi oleh petugas.</p>

            <AppButton v-if="totals.unchecked > 0" size="lg" disabled data-testid="handover-button">Masih {{ totals.unchecked }} rumah belum dicek</AppButton>
            <AppButton v-else size="lg" :loading="submitting" :disabled="!ready" data-testid="handover-button" @click="submit">Kirim Laporan &amp; Serahkan</AppButton>
        </div>
    </AppLayout>
</template>
