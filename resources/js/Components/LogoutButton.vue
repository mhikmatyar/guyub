<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    // Path logout di dalam perumahan: 'logout' (pengurus) atau 'ronda/keluar' (akun kelompok).
    path: {
        type: String,
        default: 'logout',
    },
});

const processing = ref(false);
const logoutUrl = tenantUrl(props.path);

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
