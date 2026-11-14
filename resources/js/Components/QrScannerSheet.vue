<script setup>
import { Flashlight, FlashlightOff, X } from 'lucide-vue-next';
import QrScanner from 'qr-scanner';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

// Kamera pemindai stiker QR rumah (T-69). Layar penuh; jalan tanpa sinyal karena pustaka dan
// pembacanya ikut tersimpan di HP (service worker menyimpan semua file build).
const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    // Pesan singkat di bawah kamera, mis. hasil scan sebelumnya.
    message: {
        type: String,
        default: null,
    },
});

const emit = defineEmits(['update:open', 'scan']);

const video = ref(null);
const error = ref(null);
const starting = ref(false);
const hasFlash = ref(false);
const flashOn = ref(false);
let scanner = null;

async function start() {
    error.value = null;
    starting.value = true;
    await nextTick();

    let reader = null;

    try {
        if (!(await QrScanner.hasCamera())) {
            error.value = 'Kamera tidak ditemukan di HP ini. Ketuk kotak rumah untuk mencatat.';

            return;
        }

        // Selalu pembaca baru: elemen <video> dibuat ulang setiap kali kamera dibuka (v-if), dan pembaca
        // lama masih terikat ke video yang sudah dibuang → layar kamera kosong pada scan berikutnya.
        teardown();
        reader = new QrScanner(
            video.value,
            (result) => {
                stop();
                emit('scan', result.data);
            },
            {
                preferredCamera: 'environment',
                maxScansPerSecond: 6,
                highlightScanRegion: true,
                highlightCodeOutline: true,
                returnDetailedScanResult: true,
            },
        );
        scanner = reader;

        await reader.start();
        const flash = await reader.hasFlash().catch(() => false);

        // Kamera ditutup saat masih membuka: pembaca ini sudah dibuang, jangan tampilkan apa pun.
        if (scanner === reader) {
            hasFlash.value = flash;
        }
    } catch {
        // Kamera sudah ditutup saat masih dibuka: pembaca ini sudah dibuang, tidak perlu pesan.
        if (reader && scanner !== reader) {
            return;
        }

        error.value = 'Kamera tidak bisa dibuka. Izinkan akses kamera untuk Guyub di pengaturan browser, atau ketuk kotak rumah untuk mencatat.';
    } finally {
        starting.value = false;
    }
}

function stop() {
    scanner?.stop();
    flashOn.value = false;
}

// Lepas kamera dan buang pembaca (dipanggil saat kamera ditutup).
function teardown() {
    scanner?.destroy();
    scanner = null;
    flashOn.value = false;
    hasFlash.value = false;
}

async function toggleFlash() {
    try {
        await scanner?.toggleFlash();
        flashOn.value = scanner?.isFlashOn() ?? false;
    } catch {
        hasFlash.value = false;
    }
}

function close() {
    stop();
    emit('update:open', false);
}

// Lanjut membaca tanpa menutup kamera (dipanggil induk setelah stiker yang tidak dipakai).
// Membuka ulang overlay akan meminta kamera lagi dan menampilkan "Membuka kamera…" berkedip.
async function resume() {
    if (!props.open || !scanner) {
        return;
    }

    try {
        await scanner.start();
        hasFlash.value = await scanner.hasFlash().catch(() => false);
    } catch {
        error.value = 'Kamera tidak bisa dibuka. Izinkan akses kamera untuk Guyub di pengaturan browser, atau ketuk kotak rumah untuk mencatat.';
    }
}

defineExpose({ resume });

watch(
    () => props.open,
    (open) => (open ? start() : teardown()),
    { immediate: true },
);

onBeforeUnmount(teardown);
</script>

<template>
    <div v-if="open" class="fixed inset-0 z-50 flex flex-col bg-black text-white" role="dialog" aria-modal="true" aria-label="Scan stiker rumah" data-testid="qr-scanner">
        <div class="flex items-center justify-between gap-3 px-4 py-3">
            <p class="text-lg font-extrabold">Scan stiker rumah</p>
            <button type="button" class="grid size-11 place-items-center rounded-full bg-white/15" aria-label="Tutup scan" data-testid="qr-close" @click="close">
                <X :size="22" aria-hidden="true" />
            </button>
        </div>

        <div class="relative min-h-0 flex-1 overflow-hidden">
            <video ref="video" class="h-full w-full object-cover" muted playsinline></video>
            <p v-if="starting" class="absolute inset-x-0 top-1/2 -translate-y-1/2 text-center text-[15px] font-semibold">Membuka kamera…</p>
            <p v-if="error" role="alert" class="absolute inset-x-4 top-1/2 -translate-y-1/2 rounded-input bg-white px-4 py-3 text-center text-[15px] leading-snug font-semibold text-ink" data-testid="qr-error">
                {{ error }}
            </p>
        </div>

        <div class="flex flex-col gap-3 px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
            <!-- Tinggi tetap: pesan yang berbeda panjang tidak mendorong tombol di bawahnya. -->
            <p v-if="message" role="status" class="flex min-h-14 items-center justify-center rounded-input bg-white/15 px-3.5 py-2.5 text-center text-[15px] leading-snug font-semibold" data-testid="qr-message">{{ message }}</p>
            <p v-else class="flex min-h-14 items-center justify-center text-center text-[15px] leading-snug text-white/80">Arahkan kamera ke stiker QR di tabung jimpitan.</p>
            <div class="flex gap-2.5">
                <button
                    v-if="hasFlash"
                    type="button"
                    class="flex min-h-14 flex-1 items-center justify-center gap-2 rounded-button bg-white/15 text-base font-bold"
                    :aria-pressed="flashOn"
                    data-testid="qr-flash"
                    @click="toggleFlash"
                >
                    <component :is="flashOn ? FlashlightOff : Flashlight" :size="20" aria-hidden="true" />
                    {{ flashOn ? 'Matikan senter' : 'Senter' }}
                </button>
                <button type="button" class="flex min-h-14 flex-1 items-center justify-center rounded-button bg-white text-base font-extrabold text-ink" @click="close">
                    Ketuk kotak saja
                </button>
            </div>
        </div>
    </div>
</template>
