<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/AppInput.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { tenantUrl } from '@/lib/tenant';

const tenant = computed(() => usePage().props.tenant);

const form = useForm({
    phone: '',
    pin: '',
});

const loginUrl = tenantUrl('login');

function submit() {
    form.post(loginUrl, {
        onFinish: () => form.reset('pin'),
    });
}
</script>

<template>
    <AppLayout title="Masuk">
        <div class="flex min-h-[calc(100vh-3rem)] flex-col justify-center gap-6">
            <header class="flex flex-col gap-1">
                <p class="text-[15px] font-semibold text-muted">Guyub</p>
                <h1 class="text-[28px] leading-tight font-extrabold">{{ tenant?.name }}</h1>
                <p class="text-muted">Masuk sebagai pengurus dengan nomor HP dan PIN.</p>
            </header>

            <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
                <AppInput
                    v-model="form.phone"
                    label="Nomor HP"
                    type="tel"
                    size="lg"
                    name="phone"
                    inputmode="tel"
                    autocomplete="username"
                    placeholder="mis. 0812 3456 7890"
                    :error="form.errors.phone"
                />

                <AppInput
                    v-model="form.pin"
                    label="PIN (6 angka)"
                    type="password"
                    size="lg"
                    name="pin"
                    inputmode="numeric"
                    maxlength="6"
                    autocomplete="current-password"
                    placeholder="••••••"
                    :error="form.errors.pin"
                />

                <AppButton type="submit" size="lg" :loading="form.processing">Masuk</AppButton>
            </form>
        </div>
    </AppLayout>
</template>
