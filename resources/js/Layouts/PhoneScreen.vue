<script setup>
import { Head } from '@inertiajs/vue3';
import BrandHeader from '@/Components/BrandHeader.vue';

// Kerangka layar HP (docs/mockup-v2/README.md "Screens"): top bar → konten yang bisa digulir →
// tombol utama tetap di bawah. Lebar maks 480px di tengah pada layar lebar.
//
// Slot: `top` (top bar, tidak ikut tergulir), `fixed` (bagian di bawah top bar yang juga tidak
// ikut tergulir, mis. progres & pencarian di P3), default (konten), `footer` (tombol utama).
defineProps({
    title: {
        type: String,
        default: null,
    },
    // Tampilkan header merek (logo G + Guyub) di paling atas layar.
    brand: {
        type: Boolean,
        default: false,
    },
    // Garis pemisah di atas area tombol bawah (P1 dan P6 tidak memakainya).
    footerBorder: {
        type: Boolean,
        default: true,
    },
});
</script>

<template>
    <Head :title="title" />

    <div class="mx-auto flex h-dvh w-full max-w-[480px] flex-col bg-bg text-ink">
        <BrandHeader v-if="brand" />

        <header v-if="$slots.top" class="flex shrink-0 items-center justify-between gap-2 px-4 pt-3 pb-3">
            <slot name="top" />
        </header>

        <div v-if="$slots.fixed" class="shrink-0 px-4 pb-3">
            <slot name="fixed" />
        </div>

        <!-- Kartu di dalam kolom gulir tidak boleh menyusut (catatan implementasi mockup). -->
        <main class="flex min-h-0 flex-1 flex-col overflow-y-auto px-4 pb-4 *:shrink-0">
            <slot />
        </main>

        <footer v-if="$slots.footer" :class="['shrink-0 px-4 pt-3 pb-[max(1.625rem,env(safe-area-inset-bottom))]', footerBorder ? 'border-t border-line' : '']">
            <slot name="footer" />
        </footer>
    </div>
</template>
