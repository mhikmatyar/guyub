<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import BottomSheet from '@/Components/BottomSheet.vue';
import EmptyState from '@/Components/EmptyState.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatDateLong, formatNumber, formatRupiah } from '@/lib/format';
import { keypadAppend, keypadBackspace, progress, recordedTotal, uuid, visibleBlocks } from '@/lib/patrolInput';
import { tenantUrl } from '@/lib/tenant';
import { patrolPages, prepareOffline } from '@/offline/serviceWorker';
import { flushSession, mergeRecords, pendingRecords, pruneOldRecords, saveRecord, sessionRecords } from '@/offline/syncQueue';

// Layar input jimpitan (FLOWS: /ronda/input; DESIGN §5 "Kotak rumah" & "Bottom sheet nominal").
const props = defineProps({
    // { id, date, status, editable }
    session: {
        type: Object,
        required: true,
    },
    // Nominal tombol cepat dari pengaturan perumahan, mis. [500, 1000, 2000, 5000]
    quickAmounts: {
        type: Array,
        required: true,
    },
    maxAmount: {
        type: Number,
        required: true,
    },
    // [{ block, houses: [{ id, code, number, occupant | null, amount | null, updated_at | null }] }]
    blocks: {
        type: Array,
        required: true,
    },
});

const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const flash = computed(() => page.props.flash?.status);
const homeUrl = tenantUrl('ronda');
const handoverUrl = tenantUrl('ronda/serah');
const doneUrl = tenantUrl('ronda/selesai');

// Salinan lokal: tiap ketukan langsung tampil, lalu dikirim ke server di belakang layar.
const blocks = reactive(props.blocks.map((block) => ({ ...block, houses: block.houses.map((house) => ({ ...house })) })));
const houseById = new Map(blocks.flatMap((block) => block.houses).map((house) => [house.id, house]));

const counts = computed(() => progress(blocks));
const total = computed(() => recordedTotal(blocks));
const percent = computed(() => (counts.value.total === 0 ? 0 : Math.round((counts.value.done / counts.value.total) * 100)));

/* ---------- Pencarian & filter ---------- */

const search = ref('');
// 'all' | 'todo' (belum dicek) | 'done' (sudah dicek)
const filter = ref('all');
const shown = computed(() => visibleBlocks(blocks, search.value, filter.value));
const remaining = computed(() => counts.value.total - counts.value.done);
const isNarrowed = computed(() => search.value.trim() !== '' || filter.value !== 'all');
const filters = computed(() => [
    { value: 'all', label: 'Semua', count: counts.value.total },
    { value: 'todo', label: 'Belum', count: remaining.value },
    { value: 'done', label: 'Sudah', count: counts.value.done },
]);

function showAll() {
    search.value = '';
    filter.value = 'all';
}

// Tombol "Masih N rumah belum dicek": langsung tampilkan yang terlewat.
function showRemaining() {
    search.value = '';
    filter.value = 'todo';
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

const editable = ref(props.session.editable);
const notice = ref(editable.value ? null : 'Laporan malam ini sudah diserahkan. Catatan hanya bisa dilihat.');

/* ---------- Antrean kirim: tiap ketukan disimpan di HP dulu (IndexedDB), lalu dikirim saat ada sinyal ---------- */

const slug = page.props.tenant.slug;
const sessionId = props.session.id;
// Jumlah catatan sesi ini yang belum dipastikan server.
const pendingCount = ref(0);
const sending = ref(false);
let retryTimer = null;

async function refreshPending() {
    pendingCount.value = (await pendingRecords(slug, sessionId).catch(() => [])).length;
}

function applyToScreen(applied) {
    for (const item of applied) {
        const house = houseById.get(item.house_id);

        if (!house) {
            continue;
        }

        if (item.status === 'rejected') {
            house.amount = house.confirmedAmount ?? null;
            notice.value = `Rumah ${house.code}: ${item.message}`;
        } else {
            // "saved" maupun "stale": pakai nilai yang berlaku di server.
            house.amount = item.amount;
            house.confirmedAmount = item.amount;
        }
    }
}

async function flush(retry = true) {
    if (sending.value) {
        return;
    }

    sending.value = true;
    const result = await flushSession(slug, sessionId).catch(() => ({ ok: false, kind: 'offline' }));
    sending.value = false;
    await refreshPending();

    if (!result.ok) {
        if (result.kind === 'offline') {
            return;
        }

        // Terkunci, login berakhir, atau ditolak: berhenti mengisi dan beri tahu petugas.
        notice.value = result.message;
        editable.value = false;
        sheetOpen.value = false;

        return;
    }

    applyToScreen(result.applied);

    // Ada ketukan baru selagi mengirim: kirim sekali lagi tanpa menunggu.
    if (pendingCount.value > 0 && retry) {
        flush(false);
    }
}

function onOnline() {
    flush();
    prepareOffline(patrolPages(slug));
}

// HP dibuka lagi setelah terkunci atau aplikasi kembali ke depan.
function onVisible() {
    if (document.visibilityState === 'visible') {
        flush();
    }
}

onMounted(async () => {
    for (const house of houseById.values()) {
        house.confirmedAmount = house.amount;
    }

    // Catatan yang tersimpan di HP ditampilkan lagi, termasuk yang belum terkirim.
    pendingCount.value = mergeRecords(blocks, await sessionRecords(slug, sessionId).catch(() => []));
    pruneOldRecords().catch(() => null);

    window.addEventListener('online', onOnline);
    document.addEventListener('visibilitychange', onVisible);
    retryTimer = window.setInterval(flush, 15000);

    if (navigator.onLine) {
        prepareOffline(patrolPages(slug));
    }

    flush();
});

onBeforeUnmount(() => {
    window.removeEventListener('online', onOnline);
    document.removeEventListener('visibilitychange', onVisible);
    window.clearInterval(retryTimer);
});

/* ---------- Panel nominal ---------- */

const sheetOpen = ref(false);
const selected = ref(null);
const keypadMode = ref(false);
const keypadValue = ref(0);

function openHouse(house) {
    if (house.occupant === null || !editable.value) {
        return;
    }

    selected.value = house;
    keypadMode.value = false;
    keypadValue.value = 0;
    sheetOpen.value = true;
}

async function record(amount) {
    const house = selected.value;

    house.amount = amount;
    sheetOpen.value = false;
    notice.value = null;

    try {
        await saveRecord(slug, sessionId, { client_uuid: uuid(), house_id: house.id, amount, updated_at: new Date().toISOString() });
    } catch {
        // Penyimpanan HP tidak bisa dipakai (mis. mode penyamaran): catatan tidak aman, jadi jangan dianggap tercatat.
        house.amount = house.confirmedAmount ?? null;
        notice.value = 'Catatan tidak bisa disimpan di HP ini. Tutup mode penyamaran atau kosongkan penyimpanan, lalu coba lagi.';

        return;
    }

    await refreshPending();
    flush();
}

function pressKey(key) {
    keypadValue.value = keypadAppend(keypadValue.value, key, props.maxAmount);
}

const isRecorded = (house) => house.amount !== null && house.amount !== undefined;
// Wadah kosong tampil "0"; kata "kosong" tidak dipakai di kotak supaya tidak tertukar dengan rumah tidak berpenghuni.
const amountLabel = (amount) => formatNumber(amount);

function tileClass(house) {
    if (house.occupant === null) {
        return 'border-dashed border-line-strong bg-transparent text-muted opacity-60';
    }

    return isRecorded(house) ? 'border-success-line bg-success-soft text-success' : 'border-pending-line bg-pending-soft text-ink';
}

function tileLabel(house) {
    if (house.occupant === null) {
        return `Rumah ${house.code}, tidak berpenghuni`;
    }

    return isRecorded(house) ? `Rumah ${house.code}, tercatat ${formatRupiah(house.amount)}` : `Rumah ${house.code}, belum dicek`;
}

const nominalClass = (active) => [
    'flex min-h-[70px] cursor-pointer items-center justify-center rounded-button border-2 px-2 text-[22px] font-extrabold',
    active ? 'border-primary bg-primary text-on-primary' : 'border-line-strong bg-surface text-ink',
];
const keyClass = 'flex min-h-16 cursor-pointer items-center justify-center rounded-input border border-line-strong bg-surface text-2xl font-extrabold text-ink';
</script>

<template>
    <AppLayout title="Catat Jimpitan">
        <div class="flex flex-col gap-3">
            <header class="sticky top-0 z-10 -mx-4 -mt-6 flex flex-col gap-2.5 border-b border-line bg-background px-4 pt-3 pb-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex min-w-0 flex-col leading-tight">
                        <Link :href="homeUrl" class="text-[13px] font-bold text-primary underline">‹ Beranda</Link>
                        <span class="truncate text-lg font-extrabold">{{ group.name }}</span>
                        <span class="text-[13px] text-muted">{{ formatDateLong(session.date) }}</span>
                    </div>

                    <span
                        v-if="pendingCount === 0"
                        role="status"
                        class="flex min-h-9 shrink-0 items-center gap-1.5 rounded-full bg-success-soft px-3 text-[13px] font-bold text-success"
                        data-testid="sync-chip"
                    >
                        <span class="size-2.5 rounded-full bg-online" aria-hidden="true"></span>
                        Terkirim ke server
                    </span>
                    <button
                        v-else
                        type="button"
                        class="flex min-h-11 max-w-[58%] shrink-0 cursor-pointer items-center gap-1.5 rounded-[18px] border border-pending-line bg-[#FFF1D6] px-3 py-1 text-left text-[12px] leading-tight font-bold text-[#7A4A00]"
                        :aria-label="`${pendingCount} catatan tersimpan di HP, menunggu sinyal. Ketuk untuk mencoba mengirim.`"
                        data-testid="sync-chip"
                        @click="flush"
                    >
                        <span class="size-2.5 shrink-0 rounded-full bg-[#D98E04]" aria-hidden="true"></span>
                        <span>Tersimpan di HP, menunggu sinyal ({{ pendingCount }})</span>
                    </button>
                </div>

                <div class="flex flex-col gap-1.5" data-testid="progress">
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-[15px] font-bold">
                            <span class="text-2xl font-extrabold" data-testid="progress-count">{{ counts.done }}/{{ counts.total }}</span>
                            rumah dicek
                        </span>
                        <span class="text-[15px] font-extrabold" data-testid="recorded-total">{{ formatRupiah(total) }}</span>
                    </div>
                    <div
                        class="h-2.5 overflow-hidden rounded-full bg-neutral-soft"
                        role="progressbar"
                        :aria-valuenow="counts.done"
                        aria-valuemin="0"
                        :aria-valuemax="counts.total"
                        aria-label="Rumah yang sudah dicek"
                    >
                        <div class="h-full rounded-full bg-primary" :style="{ width: `${percent}%` }"></div>
                    </div>
                </div>
            </header>

            <p v-if="flash" role="status" class="rounded-xl bg-success-soft px-4 py-3 text-[15px] font-bold text-success">{{ flash }}</p>
            <p v-if="notice" role="alert" class="rounded-xl bg-pending-soft px-4 py-3 text-[15px] leading-snug font-semibold text-warning" data-testid="notice">
                {{ notice }}
            </p>

            <EmptyState v-if="blocks.length === 0" message="Belum ada data rumah" description="Minta admin memasukkan data rumah dan penghuninya." />

            <template v-else>
                <div role="search">
                    <label for="cari" class="sr-only">Cari nomor rumah atau nama penghuni</label>
                    <input
                        id="cari"
                        v-model="search"
                        type="search"
                        name="cari"
                        inputmode="search"
                        autocomplete="off"
                        placeholder="Cari rumah: 7, A7, atau nama"
                        class="h-12 w-full rounded-input border-2 border-line-strong bg-surface px-3.5 text-[17px] placeholder:text-muted"
                    />
                </div>

                <div class="grid grid-cols-3 gap-2" role="group" aria-label="Tampilkan rumah">
                    <button
                        v-for="item in filters"
                        :key="item.value"
                        type="button"
                        :aria-pressed="filter === item.value"
                        :class="[
                            'flex min-h-12 cursor-pointer items-center justify-center gap-1.5 rounded-input border-2 px-2 text-[15px] font-bold',
                            filter === item.value ? 'border-primary bg-primary text-on-primary' : 'border-line-strong bg-surface text-ink',
                        ]"
                        :data-testid="`filter-${item.value}`"
                        @click="filter = item.value"
                    >
                        {{ item.label }}
                        <span class="text-[13px] font-extrabold opacity-80">{{ item.count }}</span>
                    </button>
                </div>

                <EmptyState
                    v-if="shown.length === 0"
                    :message="filter === 'todo' && search.trim() === '' ? 'Semua rumah sudah dicek' : 'Tidak ada rumah yang cocok'"
                    :description="filter === 'todo' && search.trim() === '' ? null : 'Coba kata kunci lain atau tampilkan semua rumah.'"
                    data-testid="no-match"
                >
                    <AppButton v-if="isNarrowed" variant="secondary" size="sm" @click="showAll">Tampilkan semua rumah</AppButton>
                </EmptyState>
            </template>

            <section v-for="block in shown" :key="block.block" class="flex flex-col gap-2" :aria-label="`Blok ${block.block}`" data-testid="block">
                <h2 class="text-[15px] font-extrabold text-muted">BLOK {{ block.block }}</h2>
                <div class="grid grid-cols-4 gap-2">
                    <button
                        v-for="house in block.houses"
                        :key="house.id"
                        type="button"
                        :disabled="house.occupant === null || !editable"
                        :aria-label="tileLabel(house)"
                        :class="['flex h-[68px] flex-col items-center justify-center rounded-tile border-2 px-1 leading-tight', tileClass(house), house.occupant !== null && editable ? 'cursor-pointer' : 'cursor-default']"
                        :data-state="house.occupant === null ? 'vacant' : isRecorded(house) ? 'done' : 'todo'"
                        data-testid="house-tile"
                        @click="openHouse(house)"
                    >
                        <span class="text-xl font-extrabold">{{ house.number }}</span>
                        <span v-if="house.occupant === null" class="text-[11px] font-semibold">tak dihuni</span>
                        <span v-else-if="isRecorded(house)" class="text-[13px] font-extrabold">{{ amountLabel(house.amount) }}</span>
                        <span v-else class="text-[13px] font-bold text-pending">belum</span>
                    </button>
                </div>
            </section>

            <!-- Satu tombol utama di bawah (DESIGN §5): menjelaskan apa yang masih kurang. -->
            <div v-if="blocks.length > 0" class="sticky bottom-0 -mx-4 border-t border-line bg-background px-4 pt-3 pb-4">
                <!-- Tautan biasa (bukan Link Inertia): halaman berikutnya harus bisa dibuka dari salinan di HP saat tanpa sinyal. -->
                <a
                    v-if="!editable"
                    :href="doneUrl"
                    class="flex min-h-16 items-center justify-center rounded-button border border-line-strong bg-surface px-4 text-[18px] font-extrabold"
                    data-testid="report-link"
                >
                    Lihat Laporan Malam Ini
                </a>
                <button
                    v-else-if="remaining > 0"
                    type="button"
                    class="flex min-h-16 w-full cursor-pointer items-center justify-center rounded-button border-2 border-dashed border-pending-line bg-pending-soft px-4 text-[18px] font-extrabold text-pending"
                    data-testid="remaining-button"
                    @click="showRemaining"
                >
                    Masih {{ remaining }} rumah belum dicek
                </button>
                <a
                    v-else
                    :href="handoverUrl"
                    class="flex min-h-16 items-center justify-center rounded-button bg-primary px-4 text-[19px] font-extrabold text-on-primary"
                    data-testid="handover-link"
                >
                    Semua Sudah Dicek · Lanjut Serah Terima
                </a>
            </div>
        </div>

        <BottomSheet v-model:open="sheetOpen">
            <template #header>
                <span class="text-[34px] leading-none font-extrabold" data-testid="sheet-house">{{ selected?.code }}</span>
                <span class="truncate text-[17px] font-semibold">{{ selected?.occupant }}</span>
                <span class="text-sm text-muted">
                    {{ selected && isRecorded(selected) ? `Tercatat ${formatRupiah(selected.amount)}. Pilih lagi untuk mengubah.` : 'Belum dicek malam ini' }}
                </span>
            </template>

            <template v-if="selected && !keypadMode">
                <div class="grid grid-cols-2 gap-2.5" data-testid="quick-amounts">
                    <button type="button" :class="nominalClass(selected.amount === 0)" @click="record(0)">Kosong</button>
                    <button v-for="amount in quickAmounts" :key="amount" type="button" :class="nominalClass(selected.amount === amount)" @click="record(amount)">
                        {{ formatNumber(amount) }}
                    </button>
                    <button type="button" :class="nominalClass(false)" @click="keypadMode = true">Lainnya</button>
                </div>
            </template>

            <template v-else-if="selected">
                <div class="flex min-h-[70px] items-center justify-end rounded-button border-2 border-primary bg-surface-soft px-4 text-[32px] font-extrabold" data-testid="keypad-value" aria-live="polite">
                    {{ formatRupiah(keypadValue) }}
                </div>
                <div class="grid grid-cols-3 gap-2" data-testid="keypad">
                    <button v-for="key in ['1', '2', '3', '4', '5', '6', '7', '8', '9', '000', '0']" :key="key" type="button" :class="keyClass" @click="pressKey(key)">
                        {{ key }}
                    </button>
                    <button type="button" :class="keyClass" aria-label="Hapus satu angka" @click="keypadValue = keypadBackspace(keypadValue)">⌫</button>
                </div>
                <AppButton size="lg" @click="record(keypadValue)">Simpan {{ formatRupiah(keypadValue) }}</AppButton>
                <AppButton variant="secondary" size="sm" @click="keypadMode = false">Kembali ke pilihan cepat</AppButton>
            </template>
        </BottomSheet>
    </AppLayout>
</template>
