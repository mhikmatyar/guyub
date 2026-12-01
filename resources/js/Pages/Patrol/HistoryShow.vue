<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppCard from '@/Components/AppCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import PhoneScreen from '@/Layouts/PhoneScreen.vue';
import { formatEyebrowDate, formatNumber, formatRupiah } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Rincian satu malam ronda kelompok (desain Rincian riwayat): apa yang dicatat petugas, tanpa saldo atau tunggakan rumah.
const props = defineProps({
    // { id, date, status, total, houses_paid, houses_empty, attendees, houses }
    session: {
        type: Object,
        required: true,
    },
    // Rumah yang dicatat malam itu: [{ block, houses: [{ code, number, amount }] }]
    blocks: {
        type: Array,
        required: true,
    },
});

const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const historyUrl = tenantUrl('ronda/riwayat');
// ?sesi= menjaga sesi malam sebelumnya tetap sama (T-70).
const inputUrl = computed(() => `${tenantUrl('ronda/input')}?sesi=${props.session.id}`);

const recorded = computed(() => props.session.houses_paid + props.session.houses_empty);
const unchecked = computed(() => Math.max(0, props.session.houses - recorded.value));

const statusLabels = {
    open: 'BELUM DISERAHKAN',
    submitted: 'SUDAH DISERAHKAN',
    confirmed: 'DIKONFIRMASI BENDAHARA',
};

const amountLabel = (amount) => (amount > 0 ? formatNumber(amount) : 'Kosong');
</script>

<template>
    <PhoneScreen title="Rincian Ronda" brand :footer-border="false">
        <div class="flex flex-col gap-3">
            <Link :href="historyUrl" class="flex min-h-11 items-center self-start text-[15px] font-bold text-primary-text underline">‹ Riwayat ronda</Link>

            <div class="flex flex-col gap-1">
                <Eyebrow>{{ group.name }} · {{ statusLabels[session.status] }}</Eyebrow>
                <h1 class="text-[26px] leading-tight font-extrabold tracking-[-0.03em]" data-testid="history-title">{{ formatEyebrowDate(session.date) }}</h1>
            </div>

            <AppCard class="!p-[18px]">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm text-muted">Total catatan</span>
                    <span class="rounded-[10px] bg-primary px-3 py-1.5 font-mono text-[17px] font-bold text-on-primary" data-testid="history-total">{{ formatRupiah(session.total) }}</span>
                </div>
                <dl class="mt-3 flex flex-col gap-2 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-muted">Rumah tercatat</dt>
                        <dd class="font-bold" data-testid="history-progress">{{ recorded }} / {{ session.houses }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 text-muted">Petugas hadir</dt>
                        <dd class="text-right font-bold">{{ session.attendees.join(', ') || '-' }}</dd>
                    </div>
                </dl>
            </AppCard>

            <p
                v-if="session.status === 'open' && unchecked > 0"
                class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-3 text-sm leading-snug font-bold text-warn"
                data-testid="unchecked-note"
            >
                Masih {{ unchecked }} rumah belum dicek. Lengkapi dulu sebelum menyerahkan.
            </p>

            <EmptyState v-if="blocks.length === 0" message="Belum ada rumah yang dicatat malam itu" />

            <section v-for="block in blocks" :key="block.block" class="flex flex-col gap-2" :aria-label="`Blok ${block.block}`">
                <h2 class="text-[15px] font-extrabold">Rumah tercatat · Blok {{ block.block }}</h2>
                <ul class="grid grid-cols-3 gap-2">
                    <li
                        v-for="house in block.houses"
                        :key="house.code"
                        class="flex h-[68px] flex-col items-center justify-center rounded-tile border border-line bg-surface leading-tight"
                        :aria-label="`Rumah ${house.code}: ${amountLabel(house.amount)}`"
                        data-testid="history-house"
                    >
                        <span class="text-[13px] font-extrabold">{{ house.code }}</span>
                        <span :class="['font-mono text-xs font-semibold', house.amount > 0 ? 'text-primary-text' : 'text-muted']">{{ amountLabel(house.amount) }}</span>
                    </li>
                </ul>
            </section>
        </div>

        <template #footer>
            <div class="flex flex-col gap-2">
                <Link
                    v-if="session.status === 'open'"
                    :href="inputUrl"
                    class="flex min-h-16 items-center justify-center rounded-button bg-primary px-5 text-center text-[18px] font-extrabold text-on-primary"
                    data-testid="history-continue"
                >
                    Lanjutkan dan serahkan
                </Link>
                <Link :href="historyUrl" class="flex min-h-11 items-center justify-center text-[15px] font-bold text-muted">Kembali ke riwayat</Link>
            </div>
        </template>
    </PhoneScreen>
</template>
