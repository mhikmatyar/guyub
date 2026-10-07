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
    // Pemeriksaan sebelum keluar: fungsi (boleh async) yang mengembalikan pesan alasan keluar
    // dicegah, atau null bila boleh. Dipakai layar petugas selama masih ada catatan belum terkirim.
    guard: {
        type: Function,
        default: null,
    },
    // Dipanggil setelah berhasil keluar. Berupa prop (bukan event) karena saat itu
    // komponen ini sudah dilepas dari layar, dan event dari komponen yang sudah dilepas diabaikan Vue.
    afterLogout: {
        type: Function,
        default: null,
    },
});

const processing = ref(false);
const blockedMessage = ref(null);
const logoutUrl = tenantUrl(props.path);

async function logout() {
    blockedMessage.value = null;

    if (props.guard) {
        processing.value = true;
        blockedMessage.value = await props.guard();
        processing.value = false;

        if (blockedMessage.value) {
            return;
        }
    }

    router.post(
        logoutUrl,
        {},
        {
            onStart: () => (processing.value = true),
            onSuccess: () => props.afterLogout?.(),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <div class="flex flex-col gap-2">
        <p
            v-if="blockedMessage"
            role="alert"
            class="rounded-xl border border-pending-line bg-pending-soft px-3 py-2.5 text-[15px] leading-snug font-semibold text-warning"
            data-testid="logout-blocked"
        >
            {{ blockedMessage }}
        </p>
        <AppButton variant="secondary" size="sm" :loading="processing" @click="logout">Keluar</AppButton>
    </div>
</template>
