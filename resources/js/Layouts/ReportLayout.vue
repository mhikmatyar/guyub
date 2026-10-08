<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronLeft, Download, Printer, Sheet } from 'lucide-vue-next';
import { computed } from 'vue';

// Kerangka halaman laporan (mockup v2 L1): bilah alat di layar (kembali, pilihan, cetak) dan
// "kertas" A4 yang selalu terang, termasuk saat aplikasi memakai mode gelap. Saat dicetak,
// hanya kertasnya yang keluar.
defineProps({
    title: {
        type: String,
        required: true,
    },
    // Judul besar di kop, mis. "Laporan Kas Jimpitan"
    heading: {
        type: String,
        required: true,
    },
    // Baris di bawah judul, mis. "September 2026 · 1–30 Sep"
    period: {
        type: String,
        default: null,
    },
    backUrl: {
        type: String,
        required: true,
    },
    backLabel: {
        type: String,
        default: 'Kembali',
    },
    // Alamat unduhan PDF laporan ini; tanpa nilai, tombol PDF tidak tampil.
    pdfUrl: {
        type: String,
        default: null,
    },
    // Alamat unduhan Excel laporan ini; tanpa nilai, tombol Excel tidak tampil.
    excelUrl: {
        type: String,
        default: null,
    },
    // Laporan lebar (mis. matriks tahunan) dicetak A4 mendatar.
    landscape: {
        type: Boolean,
        default: false,
    },
});

const tenant = computed(() => usePage().props.tenant);

function print() {
    window.print();
}
</script>

<template>
    <Head :title="title" />

    <div class="min-h-dvh bg-bg text-ink print:bg-white">
        <header class="sticky top-0 z-10 border-b border-line bg-surface print:hidden">
            <div class="mx-auto flex w-full max-w-[860px] flex-wrap items-center gap-2 px-4 py-2.5">
                <Link :href="backUrl" class="flex min-h-11 items-center gap-1 pr-2 text-[15px] font-bold text-muted" data-testid="report-back">
                    <ChevronLeft :size="20" :stroke-width="2.2" aria-hidden="true" />
                    {{ backLabel }}
                </Link>

                <div class="flex flex-1 flex-wrap items-center justify-end gap-2">
                    <slot name="tools" />
                    <!-- Tautan biasa (bukan Inertia): browser langsung mengunduh berkasnya. -->
                    <a
                        v-if="pdfUrl"
                        :href="pdfUrl"
                        class="flex h-11 items-center gap-2 rounded-xl border border-line-strong bg-surface px-3.5 text-sm font-bold"
                        data-testid="report-pdf"
                    >
                        <Download :size="16" aria-hidden="true" />
                        PDF
                    </a>
                    <a
                        v-if="excelUrl"
                        :href="excelUrl"
                        class="flex h-11 items-center gap-2 rounded-xl border border-line-strong bg-surface px-3.5 text-sm font-bold"
                        data-testid="report-excel"
                    >
                        <Sheet :size="16" aria-hidden="true" />
                        Excel
                    </a>
                    <button
                        type="button"
                        class="flex h-11 cursor-pointer items-center gap-2 rounded-xl border border-line-strong bg-surface px-3.5 text-sm font-bold"
                        data-testid="report-print"
                        @click="print"
                    >
                        <Printer :size="16" aria-hidden="true" />
                        Cetak
                    </button>
                </div>
            </div>

            <nav v-if="$slots.tabs" class="mx-auto flex w-full max-w-[860px] gap-1.5 overflow-x-auto px-4 pb-2.5" aria-label="Jenis laporan">
                <slot name="tabs" />
            </nav>
        </header>

        <!-- Kertas laporan: selalu terang (data-theme="light"), lebar A4 di layar lebar. -->
        <main class="mx-auto w-full max-w-[860px] px-0 py-0 sm:px-4 sm:py-6 print:max-w-none print:p-0">
            <article
                data-theme="light"
                :class="landscape ? 'report-paper report-landscape' : 'report-paper'"
                class="flex min-h-[60dvh] flex-col gap-6 border-line-strong bg-white px-4 py-6 text-[#131A15] sm:border sm:px-14 sm:py-14 print:min-h-0 print:border-0 print:p-0"
                data-testid="report-paper"
            >
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#E4E7E1] pb-[18px]">
                    <div class="flex min-w-0 items-start gap-3">
                        <img v-if="tenant.logo_url" :src="tenant.logo_url" :alt="`Logo ${tenant.name}`" class="size-12 shrink-0 rounded-lg object-contain" data-testid="report-logo" />
                        <div class="min-w-0">
                            <p class="font-mono text-xs tracking-[0.18em] text-[#5F6A62] uppercase" data-testid="report-tenant">{{ tenant.name }}</p>
                            <h1 class="mt-1.5 text-[26px] leading-tight font-extrabold tracking-[-0.03em] sm:text-[29px]">{{ heading }}</h1>
                            <p v-if="period" class="mt-0.5 text-[15px] text-[#5F6A62]" data-testid="report-period">{{ period }}</p>
                        </div>
                    </div>
                    <slot name="badge" />
                </div>

                <slot />

                <p class="mt-auto flex justify-between gap-3 border-t border-[#E4E7E1] pt-2.5 font-mono text-[11px] text-[#5F6A62]">
                    <span>dihitung otomatis dari transaksi · guyub</span>
                    <slot name="footnote" />
                </p>
            </article>
        </main>
    </div>
</template>
