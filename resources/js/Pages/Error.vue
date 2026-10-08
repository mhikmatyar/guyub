<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import Eyebrow from '@/Components/Eyebrow.vue';

// Halaman galat (UI-06): kalimat sederhana tanpa istilah teknis, dengan jalan keluar yang jelas.
// Bisa tampil tanpa perumahan aktif (alamat salah), jadi tidak bergantung pada props bersama.
const props = defineProps({
    status: {
        type: Number,
        required: true,
    },
    title: {
        type: String,
        required: true,
    },
    message: {
        type: String,
        required: true,
    },
});

const tenant = computed(() => usePage().props.tenant ?? null);
// 419 dan gangguan sementara: muat ulang; selain itu: kembali ke halaman sebelumnya.
const canRetry = computed(() => [419, 429, 500, 503].includes(props.status));

function reload() {
    window.location.reload();
}

function back() {
    if (window.history.length > 1) {
        window.history.back();
    } else {
        window.location.href = tenant.value ? `/${tenant.value.slug}` : '/';
    }
}
</script>

<template>
    <Head :title="title" />

    <div class="flex min-h-dvh items-center bg-bg px-4 py-10 text-ink">
        <main class="mx-auto flex w-full max-w-[440px] flex-col gap-5" data-testid="error-page">
            <div class="flex flex-col gap-2">
                <Eyebrow>{{ tenant ? tenant.name : 'Guyub' }}</Eyebrow>
                <h1 class="text-[30px] leading-[1.15] font-extrabold tracking-[-0.03em]" data-testid="error-title">{{ title }}</h1>
                <p class="text-base leading-relaxed text-muted" data-testid="error-message">{{ message }}</p>
            </div>

            <div class="flex flex-col gap-2.5">
                <AppButton v-if="canRetry" data-testid="error-reload" @click="reload">Muat Ulang</AppButton>
                <AppButton :variant="canRetry ? 'secondary' : 'primary'" data-testid="error-back" @click="back">Kembali</AppButton>
                <a
                    v-if="tenant"
                    :href="`/${tenant.slug}/login`"
                    class="flex min-h-12 items-center justify-center rounded-input text-[15px] font-bold text-primary-text"
                    data-testid="error-home"
                >
                    Ke halaman masuk
                </a>
            </div>
        </main>
    </div>
</template>
