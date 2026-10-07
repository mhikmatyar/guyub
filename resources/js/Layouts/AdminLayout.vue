<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LogoutButton from '@/Components/LogoutButton.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { formatDateLong } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Layout dashboard admin (DESIGN.md §2 "Dashboard admin" + mockup Admin):
// sidebar hijau tua di desktop, strip menu mendatar di HP, top bar putih.
defineProps({
    title: {
        type: String,
        required: true,
    },
    subtitle: {
        type: String,
        default: null,
    },
});

const page = usePage();
const tenant = computed(() => page.props.tenant);
const user = computed(() => page.props.auth.user);
const status = computed(() => page.props.flash?.status);

const roleLabels = { admin: 'Admin', treasurer: 'Bendahara', super_admin: 'Super Admin' };
const roleText = computed(() => (user.value?.roles ?? []).map((role) => roleLabels[role] ?? role).join(' · '));
const initials = computed(() =>
    (user.value?.name ?? '')
        .replace(/^(Pak|Bu|Ibu|Bapak)\s+/i, '')
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join(''),
);

// Menu ditambah seiring halamannya dibuat.
const menu = [
    {
        label: 'Beranda',
        path: 'admin',
        color: '#2F8F5B',
        icon: 'M4 13h6V4H4zM14 20h6V11h-6zM4 20h6v-3H4zM14 7h6V4h-6z',
    },
    {
        label: 'Rumah & Penghuni',
        path: 'admin/rumah',
        color: '#2457A6',
        icon: 'M3 11l9-7 9 7M5 10v10h14V10M10 20v-6h4v6',
    },
    {
        label: 'Kelompok Ronda',
        path: 'admin/kelompok',
        color: '#6247AD',
        icon: 'M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM17 11a2.5 2.5 0 1 0 0-5M3 20c.6-3.4 2.9-5 6-5s5.4 1.6 6 5M16.5 15c2.4.2 4 1.7 4.5 5',
    },
    {
        label: 'Saldo Awal',
        path: 'admin/saldo-awal',
        color: '#23855A',
        icon: 'M4 7h16v11H4zM4 10h16M16 14.5h1.5M8 4h8',
    },
    {
        label: 'Kategori & Kebijakan',
        path: 'admin/kategori',
        color: '#B42318',
        icon: 'M4 6h7v7H4zM13 6h7M13 10h7M4 17h16M4 20h10',
    },
    {
        label: 'Laporan',
        path: 'laporan/kas',
        color: '#2F8F5B',
        icon: 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6',
    },
    {
        label: 'Pengguna',
        path: 'admin/pengguna',
        color: '#0F7A74',
        icon: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c.8-4 3.8-6 8-6s7.2 2 8 6',
    },
    {
        label: 'Pengaturan',
        path: 'admin/pengaturan',
        color: '#B45309',
        icon: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM4 12h2M18 12h2M12 4v2M12 18v2M6.3 6.3l1.4 1.4M16.3 16.3l1.4 1.4M6.3 17.7l1.4-1.4M16.3 7.7l1.4-1.4',
    },
].map((item) => ({ ...item, href: tenantUrl(item.path) }));

const currentPath = computed(() => page.url.split('?')[0].replace(/\/+$/, ''));

// Beranda hanya aktif di halamannya sendiri; menu lain juga aktif di sub-halamannya.
function isActive(item) {
    return currentPath.value === item.href || (item.path !== 'admin' && currentPath.value.startsWith(`${item.href}/`));
}
</script>

<template>
    <Head :title="title" />

    <div class="flex min-h-screen flex-col bg-admin-background text-ink lg:flex-row">
        <nav
            aria-label="Menu admin"
            class="flex shrink-0 flex-col gap-3 bg-sidebar px-3.5 py-3 text-sidebar-ink lg:w-60 lg:gap-5 lg:py-5"
        >
            <div class="flex items-center gap-2.5 px-2">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-accent">
                    <svg
                        width="28"
                        height="28"
                        viewBox="0 0 32 32"
                        fill="none"
                        stroke="#10291F"
                        stroke-width="2.2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M4 14 L16 4 L28 14" />
                        <circle cx="11" cy="17.5" r="3" />
                        <circle cx="21" cy="17.5" r="3" />
                        <path d="M6 27c.8-3 2.6-4.5 5-4.5s4.2 1.5 5 4.5M16 27c.8-3 2.6-4.5 5-4.5s4.2 1.5 5 4.5" />
                    </svg>
                </span>
                <div class="flex flex-col leading-tight">
                    <span class="text-[22px] font-extrabold text-white">Guyub</span>
                    <span class="text-[13px] text-sidebar-accent">Iuran warga, rapi &amp; terbuka</span>
                </div>
            </div>

            <ul class="flex gap-1 overflow-x-auto lg:flex-col lg:overflow-visible">
                <li v-for="item in menu" :key="item.path" class="shrink-0">
                    <Link
                        :href="item.href"
                        :aria-current="isActive(item) ? 'page' : undefined"
                        :class="[
                            'flex min-h-[50px] items-center gap-3 rounded-xl px-3 text-base font-bold whitespace-nowrap',
                            isActive(item) ? 'bg-primary text-white' : 'text-sidebar-ink',
                        ]"
                    >
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-[9px]" :style="{ background: item.color }">
                            <svg
                                width="18"
                                height="18"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="#FFFFFF"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path :d="item.icon" />
                            </svg>
                        </span>
                        {{ item.label }}
                    </Link>
                </li>
            </ul>
        </nav>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex flex-wrap items-center gap-3 border-b border-admin-line bg-surface px-4 py-3 lg:px-7">
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    <img
                        v-if="tenant.logo_url"
                        :src="tenant.logo_url"
                        :alt="`Logo ${tenant.name}`"
                        class="size-11 shrink-0 rounded-xl border border-admin-line object-contain"
                        data-testid="tenant-logo"
                    />
                    <span class="truncate text-lg font-extrabold" data-testid="tenant-name">{{ tenant.name }}</span>
                </div>

                <span class="hidden h-11 items-center rounded-full border border-admin-line px-3.5 text-sm font-bold sm:flex">
                    {{ formatDateLong(new Date()) }}
                </span>

                <ThemeToggle />

                <div class="flex items-center gap-2.5">
                    <span class="flex size-[42px] shrink-0 items-center justify-center rounded-full bg-primary font-extrabold text-white" aria-hidden="true">
                        {{ initials }}
                    </span>
                    <span class="hidden flex-col leading-snug sm:flex">
                        <span class="text-sm font-extrabold">{{ user.name }}</span>
                        <span class="text-[13px] text-muted">{{ roleText }}</span>
                    </span>
                    <div class="w-24">
                        <LogoutButton />
                    </div>
                </div>
            </header>

            <main class="mx-auto flex w-full max-w-[1100px] flex-col gap-5 px-4 py-5 lg:px-7">
                <div class="flex flex-col gap-0.5">
                    <h1 class="text-[28px] leading-tight font-extrabold tracking-tight">{{ title }}</h1>
                    <p v-if="subtitle" class="text-[15px] text-muted">{{ subtitle }}</p>
                </div>

                <p v-if="status" role="status" class="rounded-xl bg-success-soft px-4 py-3 text-[15px] font-bold text-success">
                    {{ status }}
                </p>

                <slot />
            </main>
        </div>
    </div>
</template>
