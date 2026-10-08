<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronRight, FileText, House, LayoutDashboard, Settings, Tags, UserCog, Users, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import LogoutButton from '@/Components/LogoutButton.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { tenantUrl } from '@/lib/tenant';

// Layout dashboard admin (mockup v2 A1): sidebar terang 248px dengan menu berkelompok,
// top bar 68px berisi jejak halaman, tombol tema, dan akun. Di HP, menu menjadi strip mendatar.
defineProps({
    title: {
        type: String,
        required: true,
    },
    subtitle: {
        type: String,
        default: null,
    },
    // Halaman yang punya sapaan sendiri (Beranda) tidak perlu judul besar dari layout.
    showTitle: {
        type: Boolean,
        default: true,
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
const groups = [
    {
        label: 'Utama',
        items: [
            { label: 'Beranda', path: 'admin', icon: LayoutDashboard },
            { label: 'Kelompok Ronda', path: 'admin/kelompok', icon: Users },
        ],
    },
    {
        label: 'Keuangan',
        items: [
            { label: 'Laporan', path: 'laporan/kas', icon: FileText },
            { label: 'Saldo Awal', path: 'admin/saldo-awal', icon: Wallet },
            { label: 'Kategori & Kebijakan', path: 'admin/kategori', icon: Tags },
        ],
    },
    {
        label: 'Data',
        items: [
            { label: 'Rumah & Penghuni', path: 'admin/rumah', icon: House },
            { label: 'Pengguna', path: 'admin/pengguna', icon: UserCog },
            { label: 'Pengaturan', path: 'admin/pengaturan', icon: Settings },
        ],
    },
].map((group) => ({ ...group, items: group.items.map((item) => ({ ...item, href: tenantUrl(item.path) })) }));

const currentPath = computed(() => page.url.split('?')[0].replace(/\/+$/, ''));

// Beranda hanya aktif di halamannya sendiri; menu lain juga aktif di sub-halamannya.
function isActive(item) {
    return currentPath.value === item.href || (item.path !== 'admin' && currentPath.value.startsWith(`${item.href}/`));
}

const itemClass = (item) => [
    'flex h-11 shrink-0 items-center gap-3 rounded-xl px-3 text-[15px] font-bold whitespace-nowrap',
    isActive(item) ? 'bg-primary-soft text-primary-text shadow-[inset_3px_0_0_var(--primary)]' : 'text-ink hover:bg-surface-2',
];
</script>

<template>
    <Head :title="title" />

    <div class="flex min-h-dvh flex-col bg-bg text-ink lg:flex-row">
        <nav
            aria-label="Menu admin"
            class="flex shrink-0 flex-col border-b border-line bg-surface lg:sticky lg:top-0 lg:h-dvh lg:w-[248px] lg:border-r lg:border-b-0"
            data-testid="admin-sidebar"
        >
            <div class="flex h-[60px] items-center gap-2.5 px-4 lg:h-[68px] lg:px-5">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-[10px] bg-primary text-on-primary">
                    <svg width="22" height="22" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 14 L16 4 L28 14" />
                        <circle cx="11" cy="17.5" r="3" />
                        <circle cx="21" cy="17.5" r="3" />
                        <path d="M6 27c.8-3 2.6-4.5 5-4.5s4.2 1.5 5 4.5M16 27c.8-3 2.6-4.5 5-4.5s4.2 1.5 5 4.5" />
                    </svg>
                </span>
                <span class="text-xl font-extrabold tracking-[-0.03em]">Guyub</span>
            </div>

            <!-- HP: satu strip mendatar; desktop: menu berkelompok dengan eyebrow. -->
            <div class="flex gap-1 overflow-x-auto px-3 pb-3 lg:flex-1 lg:flex-col lg:gap-5 lg:overflow-x-visible lg:overflow-y-auto lg:pt-2">
                <div v-for="group in groups" :key="group.label" class="flex shrink-0 gap-1 lg:flex-col" role="group" :aria-label="group.label">
                    <Eyebrow size="sm" class="hidden px-3 pb-1 lg:block">{{ group.label }}</Eyebrow>
                    <Link
                        v-for="item in group.items"
                        :key="item.path"
                        :href="item.href"
                        :aria-current="isActive(item) ? 'page' : undefined"
                        :class="itemClass(item)"
                        data-testid="admin-menu-item"
                    >
                        <component :is="item.icon" :size="18" :stroke-width="2" aria-hidden="true" class="shrink-0" />
                        {{ item.label }}
                    </Link>
                </div>
            </div>

            <div class="hidden items-center gap-3 border-t border-line px-5 py-4 lg:flex" data-testid="admin-sidebar-user">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-soft font-extrabold text-primary-text" aria-hidden="true">{{ initials }}</span>
                <span class="flex min-w-0 flex-col leading-snug">
                    <span class="truncate text-sm font-extrabold">{{ user.name }}</span>
                    <span class="truncate text-[13px] text-muted">{{ roleText }}</span>
                </span>
            </div>
        </nav>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex min-h-[68px] flex-wrap items-center gap-3 border-b border-line bg-surface px-4 py-2.5 lg:px-8" data-testid="admin-topbar">
                <div class="flex min-w-0 flex-1 items-center gap-2.5">
                    <img
                        v-if="tenant.logo_url"
                        :src="tenant.logo_url"
                        :alt="`Logo ${tenant.name}`"
                        class="size-10 shrink-0 rounded-xl border border-line object-contain"
                        data-testid="tenant-logo"
                    />
                    <nav aria-label="Jejak halaman" class="flex min-w-0 items-center gap-1.5 text-[15px]">
                        <!-- HP: cukup nama perumahan (judul halaman sudah ada di bawah); layar lebar: jejak lengkap. -->
                        <span class="truncate font-bold sm:font-normal sm:text-muted" data-testid="tenant-name">{{ tenant.name }}</span>
                        <ChevronRight :size="16" class="hidden shrink-0 text-muted sm:block" aria-hidden="true" />
                        <span class="hidden truncate font-extrabold sm:block" aria-current="page" data-testid="admin-breadcrumb">{{ title }}</span>
                    </nav>
                </div>

                <ThemeToggle />
                <span class="flex size-[42px] shrink-0 items-center justify-center rounded-full bg-primary-soft font-extrabold text-primary-text lg:hidden" aria-hidden="true">{{ initials }}</span>
                <div class="w-24">
                    <LogoutButton />
                </div>
            </header>

            <main class="mx-auto flex w-full max-w-[1100px] flex-col gap-5 px-4 py-6 lg:px-8 lg:py-8">
                <div v-if="showTitle" class="flex flex-col gap-1">
                    <h1 class="text-[30px] leading-tight font-extrabold tracking-[-0.03em]">{{ title }}</h1>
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
