<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppCard from '@/Components/AppCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import LogoutButton from '@/Components/LogoutButton.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

// Halaman sementara petugas ronda; alur absensi dan input dibuat mulai T-25.
const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const tenant = computed(() => page.props.tenant);
</script>

<template>
    <AppLayout title="Ronda">
        <div class="flex flex-col gap-3">
            <AppCard variant="primary">
                <p class="text-[15px] font-semibold opacity-90">{{ tenant.name }}</p>
                <h1 class="text-[26px] leading-tight font-extrabold">{{ group.name }}</h1>
                <p class="mt-1 text-[15px] opacity-90">Petugas ronda</p>
            </AppCard>

            <EmptyState message="Halaman ronda belum tersedia" description="Absensi petugas dan pencatatan jimpitan akan tampil di sini." />

            <LogoutButton path="ronda/keluar" />
        </div>
    </AppLayout>
</template>
