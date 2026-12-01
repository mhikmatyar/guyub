<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { CirclePlus, House, Users, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';
import BottomNav from '@/Components/BottomNav.vue';
import BrandHeader from '@/Components/BrandHeader.vue';
import { tenantUrl } from '@/lib/tenant';

// Kerangka layar bendahara (mockup v2 B1, B4, B5): konten yang bisa digulir + navigasi bawah 4 tab.
// Layar satu tugas seperti "Cocokkan setoran" (B2) memakai PhoneScreen: tombol kembali, tanpa navigasi bawah.
defineProps({
    title: {
        type: String,
        required: true,
    },
});

const page = usePage();
const status = computed(() => page.props.flash?.status);
const currentPath = computed(() => page.url.split('?')[0].replace(/\/+$/, ''));

const tabs = [
    { key: 'beranda', label: 'Beranda', path: 'bendahara', icon: House },
    { key: 'setoran', label: 'Setoran', path: 'bendahara/setoran', icon: CirclePlus },
    { key: 'kas', label: 'Kas', path: 'bendahara/kas', icon: Wallet },
    { key: 'warga', label: 'Warga', path: 'bendahara/warga', icon: Users },
].map((tab) => ({ ...tab, href: tenantUrl(tab.path) }));

// Beranda hanya aktif di halamannya sendiri; tab lain juga aktif di sub-halamannya.
const items = computed(() =>
    tabs.map((tab) => ({
        ...tab,
        active: currentPath.value === tab.href || (tab.key !== 'beranda' && currentPath.value.startsWith(`${tab.href}/`)),
    })),
);
</script>

<template>
    <Head :title="title" />

    <div class="mx-auto flex h-dvh w-full max-w-[480px] flex-col bg-bg text-ink">
        <BrandHeader />

        <!-- Kartu di dalam kolom gulir tidak boleh menyusut (catatan implementasi mockup). -->
        <main class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto px-4 pt-4 pb-4 *:shrink-0">
            <p v-if="status" role="status" class="rounded-input bg-primary-soft px-3.5 py-2.5 text-[15px] font-bold text-primary-text">{{ status }}</p>

            <slot />
        </main>

        <div v-if="$slots.footer" class="shrink-0 px-4 py-3">
            <slot name="footer" />
        </div>

        <BottomNav :items="items" label="Menu bendahara" />
    </div>
</template>
