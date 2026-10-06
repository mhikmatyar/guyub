<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import { tenantUrl } from '@/lib/tenant';

const processing = ref(false);
const logoutUrl = tenantUrl('logout');

function logout() {
    router.post(
        logoutUrl,
        {},
        {
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <AppButton variant="secondary" size="sm" :loading="processing" @click="logout">Keluar</AppButton>
</template>
