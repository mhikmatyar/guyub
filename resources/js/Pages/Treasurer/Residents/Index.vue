<script setup>
import { Link, router } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppCard from '@/Components/AppCard.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';
import { formatDayMonthShort, formatSignedBalance } from '@/lib/format';
import { matchesSearch } from '@/lib/patrolInput';
import { tenantUrl } from '@/lib/tenant';

// B5 — Warga (F-07): saldo dan status iuran tiap rumah. Filter status dan blok dikerjakan server;
// pencarian nomor rumah / nama dikerjakan di HP atas daftar yang sudah tampil.
const props = defineProps({
    // [{ id, code, block, resident, balance, status: overpaid | settled | arrears | vacant, last_paid_on, arrears_nights, vacant_since }]
    houses: {
        type: Array,
        required: true,
    },
    // { occupied, arrears, overpaid, settled, vacant }
    counts: {
        type: Object,
        required: true,
    },
    blocks: {
        type: Array,
        required: true,
    },
    // { status, blok }
    filters: {
        type: Object,
        required: true,
    },
});

const listUrl = tenantUrl('bendahara/warga');
const houseUrl = (house) => `${listUrl}/${house.id}`;

const chips = computed(() => [
    { value: null, label: 'Semua', count: props.counts.occupied, dot: null },
    { value: 'arrears', label: 'Menunggak', count: props.counts.arrears, dot: 'bg-danger' },
    { value: 'overpaid', label: 'Lebih', count: props.counts.overpaid, dot: 'bg-primary' },
    { value: 'settled', label: 'Lunas', count: props.counts.settled, dot: 'bg-muted' },
]);

function applyFilters(changes) {
    const next = { ...props.filters, ...changes };
    const query = Object.fromEntries(Object.entries(next).filter(([, value]) => value !== null && value !== ''));

    router.get(listUrl, query, { preserveState: true, preserveScroll: true, replace: true });
}

const search = ref('');
const visible = computed(() => props.houses.filter((house) => matchesSearch({ code: house.code, occupant: house.resident }, search.value)));

const badgeClasses = {
    overpaid: 'bg-primary-soft text-primary-text',
    settled: 'bg-surface-2 text-muted',
    arrears: 'bg-danger-soft text-danger',
    vacant: 'border border-dashed border-line-strong text-muted',
};

function badgeText(house) {
    if (house.status === 'vacant') {
        return 'Tak dihuni';
    }

    return house.status === 'settled' ? 'Lunas' : formatSignedBalance(house.balance);
}

function subtitle(house) {
    if (house.status === 'vacant') {
        return house.vacant_since ? `Sejak ${formatDayMonthShort(house.vacant_since)} · tanpa kewajiban` : 'Tanpa kewajiban';
    }

    if (house.status === 'arrears') {
        return `${house.arrears_nights} malam kosong menunggak`;
    }

    return house.last_paid_on ? `Setor terakhir ${formatDayMonthShort(house.last_paid_on)}` : 'Belum pernah setor';
}
</script>

<template>
    <TreasurerLayout title="Warga">
        <div class="px-1">
            <Eyebrow>Saldo per penghuni · F-07</Eyebrow>
            <h1 class="mt-1 text-[28px] leading-tight font-extrabold tracking-[-0.03em]">Warga</h1>
        </div>

        <label class="flex h-[50px] items-center gap-2.5 rounded-input border border-line-strong bg-surface px-3.5 focus-within:border-[1.5px] focus-within:border-primary">
            <Search :size="18" class="shrink-0 text-muted" aria-hidden="true" />
            <span class="sr-only">Cari nomor rumah atau nama</span>
            <input
                v-model="search"
                type="search"
                placeholder="Cari rumah / nama"
                class="h-full w-full min-w-0 bg-transparent text-[15px] text-ink placeholder:text-muted focus:outline-none"
                data-testid="resident-search"
            />
        </label>

        <div class="flex flex-wrap gap-1.5" role="group" aria-label="Filter status saldo">
            <button
                v-for="chip in chips"
                :key="chip.label"
                type="button"
                :class="[
                    'inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-full px-3 text-[13px] font-bold',
                    filters.status === chip.value ? 'bg-ink text-bg' : 'border border-line-strong bg-surface',
                ]"
                :aria-pressed="filters.status === chip.value"
                :data-testid="`status-${chip.value ?? 'all'}`"
                @click="applyFilters({ status: chip.value })"
            >
                <span v-if="chip.dot && filters.status !== chip.value" :class="['size-[7px] rounded-full', chip.dot]" aria-hidden="true"></span>
                {{ chip.label }} {{ chip.count }}
            </button>
        </div>

        <div v-if="blocks.length > 1" class="flex flex-wrap gap-1.5" role="group" aria-label="Filter blok">
            <button
                v-for="block in [null, ...blocks]"
                :key="block ?? 'all'"
                type="button"
                :class="[
                    'inline-flex h-11 min-w-11 cursor-pointer items-center justify-center rounded-full px-3 text-[13px] font-bold',
                    filters.blok === block ? 'bg-primary text-on-primary' : 'border border-line-strong bg-surface',
                ]"
                :aria-pressed="filters.blok === block"
                :data-testid="`block-${block ?? 'all'}`"
                @click="applyFilters({ blok: block })"
            >
                {{ block === null ? 'Semua blok' : `Blok ${block}` }}
            </button>
        </div>

        <AppCard v-if="visible.length > 0" class="!px-4 !py-0">
            <ul class="divide-y divide-line">
                <li v-for="house in visible" :key="house.id" data-testid="resident-row">
                    <Link :href="houseUrl(house)" :class="['flex items-center gap-3 py-[11px]', house.status === 'vacant' ? 'opacity-70' : '']">
                        <span
                            :class="[
                                'grid h-[42px] w-12 shrink-0 place-items-center rounded-xl text-sm font-extrabold',
                                house.status === 'vacant' ? 'border-[1.5px] border-dashed border-line-strong text-muted' : 'bg-surface-2',
                            ]"
                        >
                            {{ house.code }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span :class="['block truncate text-[15px] font-bold', house.status === 'vacant' ? 'text-muted' : '']">{{ house.resident ?? 'Tidak dihuni' }}</span>
                            <span class="block truncate text-[13px] text-muted">{{ subtitle(house) }}</span>
                        </span>
                        <span
                            :class="[
                                'shrink-0 rounded-full px-2.5 py-1 text-[13px]',
                                house.status === 'overpaid' || house.status === 'arrears' ? 'font-mono font-semibold' : 'font-bold',
                                badgeClasses[house.status],
                            ]"
                            data-testid="resident-badge"
                        >
                            {{ badgeText(house) }}
                        </span>
                    </Link>
                </li>
            </ul>
        </AppCard>

        <p v-else class="rounded-card border border-dashed border-line-strong px-4 py-8 text-center text-[15px] leading-normal text-muted" data-testid="residents-empty">
            <template v-if="counts.occupied + counts.vacant === 0">Belum ada rumah. Minta admin mengisinya di menu Rumah &amp; Penghuni.</template>
            <template v-else>{{ houses.length === 0 ? 'Tidak ada rumah dengan status ini.' : 'Tidak ada rumah yang cocok dengan pencarian.' }}</template>
        </p>
    </TreasurerLayout>
</template>
