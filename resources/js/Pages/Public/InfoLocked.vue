<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import { tenantUrl } from '@/lib/tenant';

// Info kas warga saat perumahan memakai kode akses (F-12): minta kode dulu.
const tenant = computed(() => usePage().props.tenant);
const form = useForm({ code: '' });
const url = tenantUrl('info/kode');

function submit() {
    form.post(url, { onError: () => form.reset('code') });
}
</script>

<template>
    <Head :title="`Info kas ${tenant.name}`" />

    <div class="min-h-dvh bg-bg text-ink">
        <main class="mx-auto flex w-full max-w-[480px] flex-col gap-4 px-4 pt-5 pb-10">
            <header class="flex items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <img v-if="tenant.logo_url" :src="tenant.logo_url" :alt="`Logo ${tenant.name}`" class="size-11 shrink-0 rounded-xl object-contain" />
                    <div class="min-w-0">
                        <h1 class="truncate text-lg leading-tight font-extrabold tracking-[-0.02em]">{{ tenant.name }}</h1>
                        <p class="text-sm text-muted">info kas jimpitan</p>
                    </div>
                </div>
                <ThemeToggle />
            </header>

            <AppCard data-testid="info-locked">
                <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-xl font-extrabold tracking-[-0.02em]">Masukkan kode akses</h2>
                        <p class="text-[15px] text-muted">Kode dibagikan pengurus di grup WA warga. Cukup sekali di HP ini.</p>
                    </div>

                    <AppInput
                        v-model="form.code"
                        label="Kode akses"
                        name="code"
                        size="lg"
                        autocomplete="off"
                        autocapitalize="none"
                        :error="form.errors.code"
                        data-testid="info-code"
                    />

                    <AppButton type="submit" :loading="form.processing" data-testid="info-unlock">Lihat Info Kas</AppButton>
                </form>
            </AppCard>

            <p class="px-1 text-center text-sm text-muted">Hanya total kas. Data per rumah tidak ditampilkan.</p>
        </main>
    </div>
</template>
