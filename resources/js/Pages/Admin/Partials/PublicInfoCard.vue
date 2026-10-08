<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import { tenantUrl } from '@/lib/tenant';

// Kartu "Halaman info warga" di Pengaturan (F-12): link untuk dibagikan dan kode akses opsional.
const props = defineProps({
    // { url, has_code, min_length, max_length } — kodenya sendiri tidak pernah dikirim ke browser.
    publicInfo: {
        type: Object,
        required: true,
    },
});

const form = useForm({ code: '', remove: false });
const saveUrl = tenantUrl('admin/pengaturan/info-warga');
const copied = ref(false);

function save() {
    form.transform((data) => ({ code: data.code })).post(saveUrl, { preserveScroll: true, onSuccess: () => form.reset() });
}

function remove() {
    form.transform(() => ({ remove: true })).post(saveUrl, { preserveScroll: true, onSuccess: () => form.reset() });
}

async function copy() {
    try {
        await navigator.clipboard.writeText(props.publicInfo.url);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2500);
    } catch {
        copied.value = false;
    }
}
</script>

<template>
    <AppCard data-testid="public-info-card">
        <div class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-extrabold">Halaman info warga</h2>
                <AppBadge :tone="publicInfo.has_code ? 'success' : 'neutral'" data-testid="public-info-status">
                    {{ publicInfo.has_code ? 'Pakai kode akses' : 'Tanpa kode akses' }}
                </AppBadge>
            </div>
            <p class="text-[15px] text-muted">
                Warga melihat total kas jimpitan lewat link ini tanpa login. Hanya angka total; nama penghuni, saldo, dan tunggakan per rumah tidak
                ditampilkan.
            </p>

            <div class="flex flex-col gap-2">
                <p class="rounded-xl border border-line bg-surface-soft px-3 py-2.5 font-mono text-sm break-all" data-testid="public-info-url">{{ publicInfo.url }}</p>
                <AppButton variant="secondary" size="sm" @click="copy">{{ copied ? 'Link tersalin' : 'Salin link' }}</AppButton>
            </div>

            <form class="flex flex-col gap-3 border-t border-line pt-4" novalidate @submit.prevent="save">
                <AppInput
                    v-model="form.code"
                    :label="publicInfo.has_code ? 'Ganti kode akses' : 'Kode akses (boleh dikosongkan)'"
                    name="code"
                    autocomplete="off"
                    autocapitalize="none"
                    :maxlength="publicInfo.max_length"
                    :hint="`Paling sedikit ${publicInfo.min_length} huruf atau angka, tanpa spasi. Kode yang tersimpan tidak bisa dilihat lagi.`"
                    :error="form.errors.code"
                    data-testid="public-info-code"
                />
                <AppButton type="submit" :loading="form.processing" :disabled="form.code.length === 0" data-testid="public-info-save">Simpan Kode Akses</AppButton>
                <AppButton v-if="publicInfo.has_code" variant="secondary" size="sm" :disabled="form.processing" data-testid="public-info-remove" @click="remove">
                    Hapus kode akses
                </AppButton>
            </form>
        </div>
    </AppCard>
</template>
