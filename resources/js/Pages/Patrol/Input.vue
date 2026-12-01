<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { ScanLine, Search } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import BottomSheet from '@/Components/BottomSheet.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import QrScannerSheet from '@/Components/QrScannerSheet.vue';
import SegmentedControl from '@/Components/SegmentedControl.vue';
import SyncChip from '@/Components/SyncChip.vue';
import PhoneScreen from '@/Layouts/PhoneScreen.vue';
import { formatEyebrowDate, formatNumber, formatRupiah } from '@/lib/format';
import { findHouseByCode, parseHouseQr } from '@/lib/houseQr';
import { keypadAppend, keypadBackspace, progress, recordedTotal, uuid, visibleBlocks } from '@/lib/patrolInput';
import { tenantUrl } from '@/lib/tenant';
import { patrolPages, prepareOffline } from '@/offline/serviceWorker';
import { flushSession, loadSeen, mergeRecords, pendingRecords, pruneOldRecords, saveRecord, saveSeen, sessionRecords } from '@/offline/syncQueue';

// P3 — Input per rumah (docs/mockup-v2; FLOWS: /ronda/input).
const props = defineProps({
    // { id, date, status, editable }
    session: {
        type: Object,
        required: true,
    },
    attendees: {
        type: Array,
        default: () => [],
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
    // Id perumahan di stiker QR (T-69): stiker perumahan lain ditolak.
    qrTenant: {
        type: Number,
        default: null,
    },
});

const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const flash = computed(() => page.props.flash?.status);
const homeUrl = tenantUrl('ronda');
// ?sesi= menjaga sesi yang dibuka tetap sama bila ini sesi malam sebelumnya (T-70).
const sesiQuery = `?sesi=${props.session.id}`;
const handoverUrl = tenantUrl('ronda/serah') + sesiQuery;
const doneUrl = tenantUrl('ronda/selesai') + sesiQuery;

// Salinan lokal: tiap ketukan langsung tampil, lalu dikirim ke server di belakang layar.
const blocks = reactive(props.blocks.map((block) => ({ ...block, houses: block.houses.map((house) => ({ ...house })) })));
const houseById = new Map(blocks.flatMap((block) => block.houses).map((house) => [house.id, house]));

const isRecorded = (house) => house.amount !== null && house.amount !== undefined;
const counts = computed(() => progress(blocks));
const total = computed(() => recordedTotal(blocks));
const percent = computed(() => (counts.value.total === 0 ? 0 : Math.round((counts.value.done / counts.value.total) * 100)));
const remaining = computed(() => counts.value.total - counts.value.done);

/* ---------- Pencarian & filter ---------- */

const search = ref('');
// 'all' | 'todo' (belum dicek) | 'done' (sudah dicek)
const filter = ref('all');
const shown = computed(() => visibleBlocks(blocks, search.value, filter.value));
const filters = computed(() => [
    { value: 'all', label: 'Semua' },
    { value: 'todo', label: `Belum ${remaining.value}` },
    { value: 'done', label: `Sudah ${counts.value.done}` },
]);

// Hitungan per blok ("12/17") selalu dari seluruh rumah berpenghuni di blok itu, bukan hasil saringan.
const blockCounts = computed(() =>
    Object.fromEntries(
        blocks.map((block) => {
            const active = block.houses.filter((house) => house.occupant !== null);

            return [block.block, `${active.filter(isRecorded).length}/${active.length}`];
        }),
    ),
);

// Tombol "Masih N rumah belum dicek ›": langsung tampilkan yang terlewat.
function showRemaining() {
    search.value = '';
    filter.value = 'todo';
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
            // "stale" berarti server menyimpan nilai yang lebih baru dari petugas lain (T-72).
            house.changedElsewhere = item.status === 'stale';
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
    // Waktu ubah yang terakhir dilihat HP ini dipakai untuk tanda "diubah petugas lain" (T-72).
    const seen = loadSeen(slug, sessionId);
    pendingCount.value = mergeRecords(blocks, await sessionRecords(slug, sessionId).catch(() => []), seen);
    saveSeen(slug, sessionId, seen);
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

// Pilihan cepat: Kosong, nominal dari pengaturan perumahan, lalu Lainnya.
const quickOptions = computed(() => {
    const current = selected.value?.amount;
    const isCustom = isRecorded(selected.value ?? {}) && current !== 0 && !props.quickAmounts.includes(current);

    return [
        { key: 'empty', label: 'Kosong', sub: 'Rp 0', selected: current === 0, amount: 0 },
        ...props.quickAmounts.map((amount) => ({ key: `q${amount}`, label: formatNumber(amount), sub: 'rupiah', selected: current === amount, amount })),
        { key: 'other', label: 'Lainnya', sub: isCustom ? formatRupiah(current) : 'ketik', selected: isCustom, amount: null },
    ];
});

function openHouse(house) {
    if (house.occupant === null || !editable.value) {
        return;
    }

    selected.value = house;
    keypadMode.value = false;
    keypadValue.value = 0;
    sheetOpen.value = true;
}

function choose(option) {
    if (option.amount === null) {
        // "Lainnya": keypad di sheet yang sama, dimulai dari nominal khusus yang sudah tercatat (bila ada).
        keypadValue.value = option.selected ? selected.value.amount : 0;
        keypadMode.value = true;

        return;
    }

    record(option.amount);
}

async function record(amount) {
    const house = selected.value;
    // Dicatat sebelum panel ditutup: penutupan panel tidak boleh dianggap "batal scan".
    const viaScan = scanFlow.value;
    recordedByScan = viaScan;

    house.amount = amount;
    // Rumah ini diisi lagi dari HP ini, jadi nilainya sekarang milik HP ini (T-72).
    house.changedElsewhere = false;
    sheetOpen.value = false;
    notice.value = null;

    try {
        await saveRecord(slug, sessionId, { client_uuid: uuid(), house_id: house.id, amount, updated_at: new Date().toISOString() });
    } catch {
        // Penyimpanan HP tidak bisa dipakai (mis. mode penyamaran): catatan tidak aman, jadi jangan dianggap tercatat.
        house.amount = house.confirmedAmount ?? null;
        notice.value = 'Catatan tidak bisa disimpan di HP ini. Tutup mode penyamaran atau kosongkan penyimpanan, lalu coba lagi.';
        scanFlow.value = false;

        return;
    }

    // Dibuka lewat scan: kamera langsung siap untuk rumah berikutnya.
    if (viaScan) {
        rescan(`Rumah ${house.code} tercatat ${amount === 0 ? 'Kosong' : formatRupiah(amount)}. Scan rumah berikutnya.`);
    }

    await refreshPending();
    flush();
}

/* ---------- Scan stiker QR (T-69): scan → panel nominal → simpan → scan berikutnya ---------- */

const scannerOpen = ref(false);
const qrSheet = ref(null);
const scanMessage = ref(null);
// Panel nominal sedang terbuka karena hasil scan.
const scanFlow = ref(false);
let recordedByScan = false;

function openScanner() {
    scanMessage.value = null;
    scannerOpen.value = true;
}

// Pesan untuk scan berikutnya. Kamera yang sudah terbuka cukup dilanjutkan (tanpa menutup overlay,
// supaya tidak berkedip dan tidak meminta kamera ulang); kamera yang sudah tertutup dibuka lagi.
async function rescan(message) {
    scanMessage.value = message;

    if (scannerOpen.value) {
        await qrSheet.value?.resume();

        return;
    }

    scannerOpen.value = true;
}

function onScan(text) {
    const result = parseHouseQr(text, props.qrTenant);

    if (result.error === 'foreign') {
        rescan('Stiker ini milik perumahan lain.');

        return;
    }

    if (result.error) {
        rescan('Ini bukan stiker rumah Guyub. Coba arahkan ke stiker di tabung jimpitan.');

        return;
    }

    const house = findHouseByCode(blocks, result.code);

    if (!house) {
        rescan(`Rumah ${result.code} tidak ada di daftar perumahan ini.`);

        return;
    }

    if (house.occupant === null) {
        rescan(`Rumah ${house.code} sedang tak dihuni malam ini, tidak perlu dicatat.`);

        return;
    }

    scannerOpen.value = false;
    scanFlow.value = true;
    recordedByScan = false;
    openHouse(house);
}

// Panel ditutup tanpa memilih nominal: berhenti dari alur scan.
watch(sheetOpen, (open) => {
    if (!open && scanFlow.value && !recordedByScan) {
        scanFlow.value = false;
    }

    recordedByScan = false;
});

watch(scannerOpen, (open) => {
    if (!open && !sheetOpen.value) {
        scanFlow.value = false;
    }
});

// Dibuka dari stiker lewat kamera HP biasa: .../ronda/input?rumah=165 langsung membuka rumah itu.
onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const code = params.get('rumah');

    if (code === null) {
        return;
    }

    params.delete('rumah');
    params.delete('p');
    window.history.replaceState(window.history.state, '', `${window.location.pathname}${params.toString() ? `?${params}` : ''}`);

    const house = findHouseByCode(blocks, code);

    if (house && house.occupant !== null && editable.value) {
        openHouse(house);
    } else if (house) {
        notice.value = editable.value ? `Rumah ${house.code} sedang tak dihuni malam ini.` : notice.value;
    } else {
        notice.value = `Rumah ${code} tidak ada di daftar perumahan ini.`;
    }
});

function pressKey(key) {
    keypadValue.value = key === 'Hapus' ? keypadBackspace(keypadValue.value) : keypadAppend(keypadValue.value, key, props.maxAmount);
}

const amountLabel = (amount) => (amount === 0 ? 'Kosong' : formatNumber(amount));

function tileLabel(house) {
    if (house.occupant === null) {
        return `Rumah ${house.code}, tak dihuni`;
    }

    const name = `Rumah ${house.code}, ${house.occupant}`;

    return isRecorded(house) ? `${name}, tercatat ${formatRupiah(house.amount)}` : `${name}, belum dicek`;
}
</script>

<template>
    <PhoneScreen title="Catat Jimpitan" brand>
        <template #top>
            <Link :href="homeUrl" class="flex min-h-11 min-w-0 items-center" aria-label="Kembali ke beranda petugas">
                <Eyebrow class="!tracking-[0.12em] whitespace-nowrap">{{ group.name }} · {{ formatEyebrowDate(session.date) }}</Eyebrow>
            </Link>
        </template>

        <template #fixed>
            <div class="flex flex-col gap-2.5">
                <!-- Ringkas: angka progres, bilah tipis, dan total uang dalam satu baris (menghemat tinggi layar HP). -->
                <div class="flex items-center gap-3 rounded-card border border-line bg-surface px-4 py-3" data-testid="progress">
                    <p class="shrink-0 text-2xl leading-none font-extrabold tracking-[-0.03em]" data-testid="progress-count">
                        {{ counts.done }}<span class="text-base font-bold text-muted">/{{ counts.total }}</span>
                    </p>
                    <div
                        class="h-1.5 min-w-0 flex-1 overflow-hidden rounded-full bg-surface-2"
                        role="progressbar"
                        :aria-valuenow="counts.done"
                        aria-valuemin="0"
                        :aria-valuemax="counts.total"
                        aria-label="Rumah yang sudah dicek"
                    >
                        <div class="h-full rounded-full bg-primary" :style="{ width: `${percent}%` }"></div>
                    </div>
                    <span class="shrink-0 rounded-[10px] bg-primary px-3 py-1.5 font-mono text-[17px] font-bold text-on-primary" data-testid="recorded-total">
                        {{ formatRupiah(total) }}
                    </span>
                </div>

                <div class="flex gap-2">
                    <div class="flex h-[50px] min-w-0 flex-1 items-center gap-2.5 rounded-input border border-line-strong bg-surface px-3.5 focus-within:border-primary" role="search">
                        <Search :size="18" class="shrink-0 text-muted" aria-hidden="true" />
                        <label for="cari" class="sr-only">Cari nomor rumah atau nama</label>
                        <input
                            id="cari"
                            v-model="search"
                            type="search"
                            name="cari"
                            inputmode="search"
                            autocomplete="off"
                            placeholder="Cari rumah / nama"
                            class="h-full min-w-0 flex-1 bg-transparent text-base text-ink outline-none"
                        />
                    </div>
                    <button
                        v-if="editable && blocks.length > 0"
                        type="button"
                        class="flex h-[50px] shrink-0 items-center gap-1.5 rounded-input bg-primary px-4 text-base font-extrabold text-on-primary"
                        data-testid="scan-button"
                        @click="openScanner"
                    >
                        <ScanLine :size="20" aria-hidden="true" />
                        Scan
                    </button>
                </div>

                <SegmentedControl v-model="filter" :options="filters" label="Tampilkan rumah" size="sm" />
            </div>
        </template>

        <div class="flex flex-col gap-[18px] pt-1">
            <p v-if="flash" role="status" class="rounded-input bg-primary-soft px-3.5 py-2.5 text-[15px] font-bold text-primary-text">{{ flash }}</p>
            <p v-if="notice" role="alert" class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-2.5 text-[15px] leading-snug font-semibold text-warn" data-testid="notice">
                {{ notice }}
            </p>

            <p v-if="blocks.length === 0" class="px-3 py-8 text-center text-[15px] leading-normal text-muted">
                Belum ada data rumah. Minta admin memasukkan data rumah dan penghuninya.
            </p>

            <section v-for="block in shown" :key="block.block" class="flex flex-col gap-2" :aria-label="`Blok ${block.block}`" data-testid="block">
                <div class="flex items-baseline justify-between">
                    <h2 class="text-base font-extrabold">Blok {{ block.block }}</h2>
                    <span class="font-mono text-xs text-muted" data-testid="block-count">{{ blockCounts[block.block] }}</span>
                </div>
                <!-- 3 kolom: nomor + nama penghuni (maks. 2 baris) + status (T-65). Nama lengkap ada di panel nominal. -->
                <div class="grid grid-cols-3 gap-2">
                    <template v-for="house in block.houses" :key="house.id">
                        <div
                            v-if="house.occupant === null"
                            class="flex h-[96px] flex-col items-center justify-center gap-0.5 rounded-tile border-[1.5px] border-dashed border-line-strong opacity-60"
                            :aria-label="tileLabel(house)"
                            data-state="vacant"
                            data-testid="house-tile"
                        >
                            <span class="text-[19px] leading-tight font-extrabold text-muted">{{ house.code }}</span>
                            <span class="text-[11px] leading-tight font-semibold text-muted">tak dihuni</span>
                        </div>
                        <button
                            v-else
                            type="button"
                            :disabled="!editable"
                            :aria-label="tileLabel(house)"
                            :class="[
                                'flex h-[96px] min-w-0 flex-col items-center justify-center gap-0.5 rounded-tile border-[1.5px] p-0',
                                isRecorded(house) ? 'border-done-line bg-done' : 'border-todo-line bg-todo',
                                editable ? 'cursor-pointer' : 'cursor-default',
                            ]"
                            :data-state="isRecorded(house) ? 'done' : 'todo'"
                            data-testid="house-tile"
                            @click="openHouse(house)"
                        >
                            <span class="text-[19px] leading-tight font-extrabold text-ink">{{ house.code }}</span>
                            <span class="line-clamp-2 w-full px-1.5 text-center text-[12.5px] leading-[1.15] font-normal break-words text-ink" data-testid="house-tile-occupant">
                                {{ house.occupant }}
                            </span>
                            <span v-if="isRecorded(house)" class="text-[13px] leading-tight font-bold text-done-text">{{ amountLabel(house.amount) }}</span>
                            <span v-else class="text-xs leading-tight font-bold text-todo-text">belum</span>
                            <span v-if="house.changedElsewhere" class="text-[11px] leading-tight font-bold text-warn" data-testid="house-tile-changed">diubah petugas lain</span>
                        </button>
                    </template>
                </div>
            </section>

            <p v-if="blocks.length > 0 && shown.length === 0" class="px-3 py-8 text-center text-[15px] leading-normal text-muted" data-testid="no-match">
                <template v-if="filter === 'todo' && search.trim() === ''">Semua rumah sudah dicek.</template>
                <template v-else-if="filter === 'done' && search.trim() === ''">Belum ada rumah yang dicatat.</template>
                <template v-else>Tidak ada rumah yang cocok. Coba ketik nomor lain, misalnya "A7".</template>
            </p>
        </div>

        <template v-if="blocks.length > 0" #footer>
            <div class="flex flex-col gap-2">
                <!-- Ringkasan sisa rumah dan status kirim (chip pindah ke sini agar baris atas tetap satu baris). -->
                <div class="flex items-center justify-between gap-2 px-1">
                    <p class="min-w-0 text-[13px] text-muted" data-testid="footer-summary">Sisa {{ remaining }} rumah · {{ formatRupiah(total) }} tercatat</p>
                    <SyncChip :pending="pendingCount" @retry="flush" />
                </div>

                <!-- Tautan biasa (bukan Link Inertia): halaman berikutnya harus bisa dibuka dari salinan di HP saat tanpa sinyal. -->
                <a
                    v-if="!editable"
                    :href="doneUrl"
                    class="flex min-h-16 items-center justify-center rounded-button border border-line-strong bg-surface px-4 text-center text-[18px] font-extrabold"
                    data-testid="report-link"
                >
                    Lihat Laporan Malam Ini
                </a>
                <AppButton v-else-if="remaining > 0" variant="todo" size="lg" data-testid="remaining-button" @click="showRemaining">
                    Masih {{ remaining }} rumah belum dicek ›
                </AppButton>
                <a
                    v-else
                    :href="handoverUrl"
                    class="flex min-h-16 items-center justify-center rounded-button bg-primary px-4 text-center text-[18px] font-extrabold text-on-primary"
                    data-testid="handover-link"
                >
                    Kirim Laporan &amp; Serahkan
                </a>
            </div>
        </template>

        <QrScannerSheet ref="qrSheet" v-model:open="scannerOpen" :message="scanMessage" @scan="onScan" />

        <BottomSheet v-model:open="sheetOpen">
            <template #header>
                <span
                    class="grid h-[60px] min-w-[72px] shrink-0 place-items-center rounded-tile bg-primary-soft px-3 text-[28px] leading-none font-extrabold text-primary-text"
                    data-testid="sheet-house"
                >
                    {{ selected?.code }}
                </span>
                <span class="flex min-w-0 flex-col gap-[3px]">
                    <span class="truncate text-[18px] leading-tight font-extrabold">{{ selected?.occupant }}</span>
                    <span v-if="selected && isRecorded(selected)" class="text-[13px] leading-tight font-semibold text-primary-text" data-testid="sheet-current">
                        Tercatat {{ selected.amount === 0 ? 'Kosong (Rp 0)' : formatRupiah(selected.amount) }} · ketuk untuk ubah
                    </span>
                    <span v-else class="text-sm leading-tight font-semibold text-muted">Belum dicek malam ini</span>
                </span>
            </template>

            <div v-if="selected && !keypadMode" class="grid grid-cols-3 gap-2.5" data-testid="quick-amounts">
                <button
                    v-for="option in quickOptions"
                    :key="option.key"
                    type="button"
                    :aria-pressed="option.selected"
                    :class="[
                        'flex h-[70px] cursor-pointer flex-col items-center justify-center gap-px rounded-tile',
                        option.selected ? 'border border-transparent bg-primary text-on-primary' : 'border border-line-strong bg-bg text-ink hover:bg-primary-soft',
                    ]"
                    @click="choose(option)"
                >
                    <span class="text-[21px] leading-tight font-extrabold">{{ option.label }}</span>
                    <span :class="['text-xs leading-tight font-semibold', option.selected ? 'opacity-85' : 'text-muted']">{{ option.sub }}</span>
                </button>
            </div>

            <div v-else-if="selected" class="flex flex-col gap-2.5">
                <div class="flex h-16 items-center justify-between rounded-input border-[1.5px] border-primary px-4" aria-live="polite">
                    <span class="text-[15px] font-bold text-muted">Rp</span>
                    <span class="text-[32px] leading-none font-extrabold" data-testid="keypad-value">{{ formatNumber(keypadValue) }}</span>
                </div>
                <div class="grid grid-cols-3 gap-2" data-testid="keypad">
                    <button
                        v-for="key in ['1', '2', '3', '4', '5', '6', '7', '8', '9', '000', '0', 'Hapus']"
                        :key="key"
                        type="button"
                        :aria-label="key === 'Hapus' ? 'Hapus satu angka' : key"
                        class="h-[54px] cursor-pointer rounded-input border border-line bg-bg text-[21px] font-bold text-ink"
                        @click="pressKey(key)"
                    >
                        {{ key }}
                    </button>
                </div>
                <div class="grid grid-cols-[1fr_2fr] gap-2">
                    <button type="button" class="h-[60px] cursor-pointer rounded-tile border border-line-strong bg-surface text-base font-bold text-ink" @click="keypadMode = false">
                        ‹ Kembali
                    </button>
                    <button type="button" class="h-[60px] cursor-pointer rounded-tile bg-primary text-[18px] font-extrabold text-on-primary" data-testid="keypad-save" @click="record(keypadValue)">
                        Simpan
                    </button>
                </div>
            </div>
        </BottomSheet>
    </PhoneScreen>
</template>
