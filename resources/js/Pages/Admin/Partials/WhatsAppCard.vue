<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import { tenantUrl } from '@/lib/tenant';
import { fillTemplate } from '@/lib/whatsapp';

// Kartu "Pesan laporan WA" di halaman Pengaturan: format pesan harian yang dikirim petugas ke grup.
const props = defineProps({
    // { template, default_template, is_default, max_length,
    //   placeholders: [{ name, description }], sample: { perumahan, tanggal, ... } }
    whatsapp: {
        type: Object,
        required: true,
    },
});

const form = useForm({ template: props.whatsapp.template });
const editing = ref(false);
const saveUrl = tenantUrl('admin/pengaturan/pesan-wa');
const textarea = ref(null);

// Pratinjau memakai contoh angka, bukan data sungguhan.
const preview = computed(() => fillTemplate(editing.value ? form.template : props.whatsapp.template, props.whatsapp.sample));

function startEditing() {
    form.clearErrors();
    form.template = props.whatsapp.template;
    editing.value = true;
}

const code = (name) => `{${name}}`;

function insert(name) {
    const field = textarea.value;
    const start = field?.selectionStart ?? form.template.length;
    const end = field?.selectionEnd ?? form.template.length;

    form.template = form.template.slice(0, start) + code(name) + form.template.slice(end);
    field?.focus();
}

function save() {
    form.post(saveUrl, { preserveScroll: true, onSuccess: () => (editing.value = false) });
}

function useDefault() {
    form.template = props.whatsapp.default_template;
}
</script>

<template>
    <AppCard class="lg:col-span-2" data-testid="whatsapp-card">
        <div class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-extrabold">Pesan laporan WA</h2>
                <AppBadge :tone="whatsapp.is_default ? 'neutral' : 'success'">{{ whatsapp.is_default ? 'Format bawaan' : 'Format sendiri' }}</AppBadge>
            </div>
            <p class="text-sm leading-snug text-muted">
                Setelah menyerahkan laporan, petugas menekan "Kirim ke Grup WA" dan pesan ini terbuka di WhatsApp. Pesan hanya berisi ringkasan;
                nomor rumah, nama penghuni, dan tunggakan tidak pernah ikut.
            </p>

            <div class="grid items-start gap-4 lg:grid-cols-2">
                <div class="flex flex-col gap-3">
                    <template v-if="editing">
                        <form class="flex flex-col gap-3" novalidate data-testid="whatsapp-form" @submit.prevent="save">
                            <div class="flex flex-col gap-1.5">
                                <label for="wa-template" class="text-[15px] font-bold">Isi pesan</label>
                                <textarea
                                    id="wa-template"
                                    ref="textarea"
                                    v-model="form.template"
                                    name="template"
                                    rows="12"
                                    :maxlength="whatsapp.max_length"
                                    :aria-invalid="form.errors.template ? 'true' : undefined"
                                    :class="['w-full rounded-xl border-2 bg-surface-soft px-3 py-2.5 font-mono text-[14px] leading-relaxed text-ink', form.errors.template ? 'border-danger' : 'border-line-strong']"
                                ></textarea>
                                <p v-if="form.errors.template" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                                    {{ form.errors.template }}
                                </p>
                                <p v-else class="text-sm text-muted">Tulisan di antara tanda bintang, mis. *Total*, tampil tebal di WhatsApp.</p>
                            </div>

                            <div class="flex flex-col gap-1.5">
                                <span class="text-[15px] font-bold">Kode isian (ketuk untuk menyisipkan)</span>
                                <ul class="flex flex-col divide-y divide-line rounded-2xl border border-line">
                                    <li v-for="item in whatsapp.placeholders" :key="item.name">
                                        <button
                                            type="button"
                                            class="flex min-h-11 w-full cursor-pointer items-center justify-between gap-3 px-3 py-1.5 text-left text-sm"
                                            @click="insert(item.name)"
                                        >
                                            <code class="font-mono font-bold">{{ code(item.name) }}</code>
                                            <span class="text-right text-muted">{{ item.description }}</span>
                                        </button>
                                    </li>
                                </ul>
                            </div>

                            <AppButton type="submit" :loading="form.processing">Simpan Format Pesan</AppButton>
                            <AppButton variant="secondary" size="sm" @click="useDefault">Isi dengan format bawaan</AppButton>
                            <AppButton variant="secondary" size="sm" @click="editing = false">Batal</AppButton>
                        </form>
                    </template>
                    <AppButton v-else variant="secondary" size="sm" @click="startEditing">Ubah format pesan</AppButton>
                </div>

                <div class="flex flex-col gap-1.5">
                    <span class="text-[15px] font-bold">Pratinjau (angka contoh)</span>
                    <p class="rounded-2xl border border-line bg-surface-soft px-4 py-3 text-[15px] leading-relaxed whitespace-pre-wrap" data-testid="whatsapp-preview">{{ preview }}</p>
                </div>
            </div>
        </div>
    </AppCard>
</template>
