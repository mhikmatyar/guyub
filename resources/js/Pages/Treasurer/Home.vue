<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppCard from '@/Components/AppCard.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import LoanBalanceCard from '@/Components/LoanBalanceCard.vue';
import LogoutButton from '@/Components/LogoutButton.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import TreasurerLayout from '@/Layouts/TreasurerLayout.vue';
import { formatDateDots, greeting } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// B1 — Beranda bendahara. Sementara hanya kepala halaman dan pintu ke Setoran;
// saldo kas, sesi malam ini, tunggakan, dan sisa pinjaman diisi di T-41.
defineProps({
    // Pinjaman antar kas yang belum lunas: [{ id, lender, purpose, principal, outstanding }]
    loans: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const depositsUrl = tenantUrl('bendahara/setoran');
</script>

<template>
    <TreasurerLayout title="Beranda">
        <div class="flex items-start justify-between gap-3 px-1 pb-1">
            <div>
                <Eyebrow>{{ formatDateDots(new Date()) }}</Eyebrow>
                <h1 class="mt-1 text-[26px] leading-[1.2] font-extrabold tracking-[-0.03em]">
                    {{ greeting() }},<br />
                    <span class="text-primary-text">{{ user.name }}</span>
                </h1>
            </div>
            <ThemeToggle />
        </div>

        <AppCard class="flex flex-col gap-3 !p-[18px]">
            <Eyebrow>Setoran ronda</Eyebrow>
            <p class="text-[15px] leading-normal text-muted">Cocokkan uang yang diterima dari petugas dengan catatannya, lalu kunci sesinya.</p>
            <Link
                :href="depositsUrl"
                class="grid min-h-[54px] place-items-center rounded-tile bg-accent px-5 text-[17px] font-extrabold text-on-accent"
                data-testid="home-deposits"
            >
                Buka Setoran ›
            </Link>
        </AppCard>

        <LoanBalanceCard :loans="loans" />

        <p class="rounded-card border border-dashed border-line-strong px-4 py-5 text-center text-[15px] leading-normal text-muted">
            Saldo kas, sesi malam ini, dan daftar tunggakan akan tampil di sini.
        </p>

        <LogoutButton />
    </TreasurerLayout>
</template>
