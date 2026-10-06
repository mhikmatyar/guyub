<script setup>
import { Link } from '@inertiajs/vue3';

// Navigasi halaman untuk hasil paginate() Laravel: "Menampilkan 1–50 dari 100 rumah".
defineProps({
    // Objek paginator: { from, to, total, prev_page_url, next_page_url }
    paginator: {
        type: Object,
        required: true,
    },
    noun: {
        type: String,
        default: 'data',
    },
});

const linkClass = 'flex min-h-11 items-center rounded-xl border border-line-strong bg-surface px-4 text-[15px] font-bold';
const disabledClass = 'flex min-h-11 items-center rounded-xl border border-dashed border-line-strong px-4 text-[15px] font-bold text-muted';
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-muted">
        <span v-if="paginator.total > 0">Menampilkan {{ paginator.from }}–{{ paginator.to }} dari {{ paginator.total }} {{ noun }}</span>
        <span v-else>Tidak ada {{ noun }}</span>

        <nav v-if="paginator.prev_page_url || paginator.next_page_url" class="flex gap-2 text-ink" aria-label="Halaman">
            <Link v-if="paginator.prev_page_url" :href="paginator.prev_page_url" :class="linkClass" preserve-scroll>‹ Sebelumnya</Link>
            <span v-else :class="disabledClass" aria-disabled="true">‹ Sebelumnya</span>

            <Link v-if="paginator.next_page_url" :href="paginator.next_page_url" :class="linkClass" preserve-scroll>Berikutnya ›</Link>
            <span v-else :class="disabledClass" aria-disabled="true">Berikutnya ›</span>
        </nav>
    </div>
</template>
