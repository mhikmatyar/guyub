<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppCard from '@/Components/AppCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import LogoutButton from '@/Components/LogoutButton.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

// Beranda sementara bendahara; isi sebenarnya dibuat di T-33 dan T-41.
const page = usePage();
const user = computed(() => page.props.auth.user);
const tenant = computed(() => page.props.tenant);
</script>

<template>
    <AppLayout title="Beranda Bendahara">
        <div class="flex flex-col gap-3">
            <AppCard variant="primary">
                <p class="text-[15px] font-semibold opacity-90">{{ tenant.name }}</p>
                <h1 class="text-[26px] leading-tight font-extrabold">Beranda Bendahara</h1>
                <p class="mt-1 text-[15px] opacity-90">Masuk sebagai {{ user.name }}</p>
            </AppCard>

            <EmptyState message="Halaman bendahara belum tersedia" description="Setoran, kas, dan saldo warga akan tampil di sini." />

            <LogoutButton />
        </div>
    </AppLayout>
</template>
