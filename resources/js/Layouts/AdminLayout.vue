<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronRight, FileText, House, LayoutDashboard, Menu, Settings, Tags, UserCog, Users, Wallet, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import LogoutButton from '@/Components/LogoutButton.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { tenantUrl } from '@/lib/tenant';

// Layout dashboard admin (mockup v2 A1 + menu HP): sidebar 248px di desktop; di HP, bar atas
// berisi merek + tombol menu, dan menu terbuka sebagai daftar vertikal (bukan strip mendatar).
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

const brandLine = computed(() => (tenant.value?.name ? `JIMPITAN · ${tenant.value.name.toUpperCase()}` : 'JIMPITAN'));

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
    'flex min-h-[52px] shrink-0 items-center gap-3 rounded-[14px] px-3 text-[15px] font-bold whitespace-nowrap lg:h-11 lg:min-h-0 lg:rounded-xl',
    isActive(item) ? 'bg-primary-soft text-primary-text shadow-[inset_3px_0_0_var(--primary)]' : 'text-ink hover:bg-surface-2',
];

/* ---------- Menu HP ---------- */

// Menu HP terbuka penuh di bawah bar atas; tertutup otomatis saat berpindah halaman.
const menuOpen = ref(false);
watch(
    () => page.url,
    () => (menuOpen.value = false),
);
</script>

<template>
    <Head :title="title" />

    <div class="flex min-h-dvh flex-col bg-bg text-ink lg:flex-row">
        <!-- HP: merek + mode gelap + tombol menu. Desktop: tersembunyi (merek ada di sidebar). -->
        <header class="flex shrink-0 items-center justify-between gap-2.5 border-b border-line bg-surface px-4 py-2.5 lg:hidden" data-testid="admin-mobile-bar">
            <div class="flex min-w-0 items-center gap-2.5">
                <span class="grid size-8 shrink-0 place-items-center rounded-[10px] bg-primary text-[17px] font-extrabold text-on-primary" aria-hidden="true">G</span>
                <div class="min-w-0">
                    <div class="text-base leading-[1.1] font-extrabold">Guyub</div>
                    <div class="mt-0.5 truncate font-mono text-[11px] tracking-[0.08em] whitespace-nowrap text-muted">{{ brandLine }}</div>
                </div>
            </div>
            <div class="flex shrink-0 gap-2">
                <ThemeToggle />
                <button
                    type="button"
                    :aria-expanded="menuOpen"
                    aria-controls="admin-menu"
                    :aria-label="menuOpen ? 'Tutup menu' : 'Buka menu'"
                    :class="[
                        'grid size-11 cursor-pointer place-items-center rounded-xl border',
                        menuOpen ? 'border-primary bg-primary text-on-primary' : 'border-line-strong bg-surface text-ink',
                    ]"
                    data-testid="admin-menu-toggle"
                    @click="menuOpen = !menuOpen"
                >
                    <X v-if="menuOpen" :size="20" :stroke-width="2.2" aria-hidden="true" />
                    <Menu v-else :size="20" :stroke-width="2.2" aria-hidden="true" />
                </button>
            </div>
        </header>

        <nav
            id="admin-menu"
            aria-label="Menu admin"
            :class="[
                'min-h-0 flex-col border-line bg-surface lg:sticky lg:top-0 lg:h-dvh lg:w-[248px] lg:flex-none lg:border-r lg:border-b-0',
                menuOpen ? 'flex flex-1 overflow-y-auto border-b' : 'hidden lg:flex',
            ]"
            data-testid="admin-sidebar"
        >
            <div class="hidden h-[68px] items-center gap-2.5 px-5 lg:flex">
                <span class="grid size-9 shrink-0 place-items-center rounded-[10px] bg-primary text-[19px] font-extrabold text-on-primary" aria-hidden="true">G</span>
                <div class="min-w-0">
                    <div class="text-lg leading-[1.1] font-extrabold tracking-[-0.02em]">Guyub</div>
                    <div class="mt-0.5 truncate font-mono text-[11px] tracking-[0.08em] whitespace-nowrap text-muted">{{ brandLine }}</div>
                </div>
            </div>

            <!-- HP: daftar vertikal yang bisa digulir. Desktop: menu berkelompok dengan eyebrow. -->
            <div class="flex flex-col gap-5 px-3 pt-2 pb-3 lg:flex-1 lg:overflow-y-auto lg:pt-2">
                <div v-for="group in groups" :key="group.label" class="flex flex-col gap-1" role="group" :aria-label="group.label">
                    <Eyebrow size="sm" class="px-3 pt-3 pb-1 lg:pt-0">{{ group.label }}</Eyebrow>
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

            <!-- HP: pengguna dan keluar ada di dalam menu. -->
            <div class="flex items-center justify-between gap-3 border-t border-line px-4 py-4 lg:hidden">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface-2 font-extrabold" aria-hidden="true">{{ initials }}</span>
                    <span class="flex min-w-0 flex-col leading-snug">
                        <span class="truncate text-[15px] font-bold">{{ user.name }}</span>
                        <span class="truncate text-[13px] text-muted">{{ roleText }}</span>
                    </span>
                </div>
                <div class="w-24 shrink-0">
                    <LogoutButton />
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

        <div class="flex min-w-0 flex-1 flex-col" :class="{ 'hidden lg:flex': menuOpen }">
            <header class="hidden min-h-[68px] flex-wrap items-center gap-3 border-b border-line bg-surface px-8 py-2.5 lg:flex" data-testid="admin-topbar">
                <div class="flex min-w-0 flex-1 items-center gap-2.5">
                    <img
                        v-if="tenant.logo_url"
                        :src="tenant.logo_url"
                        :alt="`Logo ${tenant.name}`"
                        class="size-10 shrink-0 rounded-xl border border-line object-contain"
                        data-testid="tenant-logo"
                    />
                    <nav aria-label="Jejak halaman" class="flex min-w-0 items-center gap-1.5 text-[15px]">
                        <span class="truncate text-muted" data-testid="tenant-name">{{ tenant.name }}</span>
                        <ChevronRight :size="16" class="shrink-0 text-muted" aria-hidden="true" />
                        <span class="truncate font-extrabold" aria-current="page" data-testid="admin-breadcrumb">{{ title }}</span>
                    </nav>
                </div>

                <ThemeToggle />
                <span class="flex size-[42px] shrink-0 items-center justify-center rounded-full bg-primary-soft font-extrabold text-primary-text" aria-hidden="true">{{ initials }}</span>
                <div class="w-24">
                    <LogoutButton />
                </div>
            </header>

            <main :class="['mx-auto flex w-full max-w-[1100px] flex-col gap-5 px-4 py-6 lg:px-8 lg:py-8', menuOpen ? 'hidden lg:flex' : 'flex']">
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
