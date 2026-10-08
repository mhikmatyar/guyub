<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate, formatNumber } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    maxFileKb: {
        type: Number,
        required: true,
    },
    maxRows: {
        type: Number,
        required: true,
    },
    columns: {
        type: Array,
        required: true,
    },
    // Hasil pemeriksaan: { token, extension, file_name, summary: { total, new, residents, skipped, errors },
    //   sample: [baris baru], problems: [{ line, code, message }] }
    preview: {
        type: Object,
        default: null,
    },
    // Hasil impor: { summary, failed: [{ line, code, message }] }
    result: {
        type: Object,
        default: null,
    },
});

const listUrl = tenantUrl('admin/rumah');
const templateUrl = tenantUrl('admin/rumah/import/contoh');
const fileInput = ref(null);
const fileName = ref('');

const uploadForm = useForm({ file: null });
const importForm = useForm({ token: '', extension: '' });

function pickFile(event) {
    const file = event.target.files[0] ?? null;

    uploadForm.file = file;
    uploadForm.clearErrors();
    fileName.value = file ? file.name : '';
}

function check() {
    uploadForm.post(tenantUrl('admin/rumah/import/periksa'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            uploadForm.reset();
            fileName.value = '';

            if (fileInput.value) {
                fileInput.value.value = '';
            }
        },
    });
}

function runImport() {
    importForm.token = props.preview.token;
    importForm.extension = props.preview.extension;
    importForm.post(tenantUrl('admin/rumah/import'), { preserveScroll: true });
}
</script>

<template>
    <AdminLayout title="Import Rumah & Penghuni" subtitle="Isi data awal dari file Excel atau CSV">
        <Link :href="listUrl" class="self-start text-[15px] font-bold text-primary underline">‹ Kembali ke daftar rumah</Link>

        <AppCard v-if="result" variant="success" data-testid="import-result">
            <h2 class="text-lg font-extrabold">Impor selesai</h2>
            <ul class="mt-1 flex flex-col gap-0.5 text-[15px] font-semibold">
                <li>{{ formatNumber(result.summary.new) }} rumah ditambahkan, {{ formatNumber(result.summary.residents) }} di antaranya berpenghuni.</li>
                <li v-if="result.summary.skipped > 0">{{ formatNumber(result.summary.skipped) }} rumah sudah terdaftar dan dilewati.</li>
                <li v-if="result.summary.errors > 0">{{ formatNumber(result.summary.errors) }} baris tidak diimpor (lihat daftar di bawah).</li>
            </ul>
        </AppCard>

        <AppCard v-if="result && result.failed.length > 0" variant="danger" data-testid="import-failed">
            <h2 class="text-lg font-extrabold">Baris yang tidak diimpor</h2>
            <ul class="mt-1 flex flex-col gap-0.5 text-[15px]">
                <li v-for="row in result.failed" :key="row.line">
                    <strong>Baris {{ row.line }}</strong><template v-if="row.code"> ({{ row.code }})</template>: {{ row.message }}
                </li>
            </ul>
        </AppCard>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <AppCard>
                <div class="flex flex-col gap-3">
                    <h2 class="text-lg font-extrabold">1. Siapkan file</h2>
                    <p class="text-[15px] text-muted">Baris pertama berisi judul kolom, lalu satu baris untuk tiap rumah:</p>
                    <ul class="flex flex-wrap gap-1.5">
                        <li v-for="column in columns" :key="column"><AppBadge>{{ column }}</AppBadge></li>
                    </ul>
                    <ul class="flex list-disc flex-col gap-1 pl-5 text-[15px] text-muted">
                        <li>Hanya <strong>Blok</strong> dan <strong>Nomor</strong> yang wajib.</li>
                        <li>Nama penghuni dikosongkan bila rumah tidak berpenghuni.</li>
                        <li>Mulai menghuni ditulis seperti 01/11/2026. Bila kosong, dipakai tanggal mulai pakai Guyub.</li>
                        <li>Rumah yang sudah terdaftar dilewati, tidak diubah.</li>
                    </ul>
                    <a
                        :href="templateUrl"
                        class="flex min-h-12 items-center justify-center rounded-input border border-line-strong px-4 text-base font-semibold"
                        download
                    >
                        Unduh file contoh (.xlsx)
                    </a>
                </div>
            </AppCard>

            <AppCard>
                <form class="flex flex-col gap-3" novalidate data-testid="upload-form" @submit.prevent="check">
                    <h2 class="text-lg font-extrabold">2. Unggah dan periksa</h2>
                    <p class="text-[15px] text-muted">
                        File Excel (.xlsx) atau CSV, paling besar {{ formatNumber(maxFileKb / 1024) }} MB dan {{ formatNumber(maxRows) }} rumah.
                        Pemeriksaan belum menyimpan apa pun.
                    </p>

                    <label for="file" class="flex min-h-12 cursor-pointer items-center justify-center rounded-input border border-line-strong px-4 text-base font-semibold">
                        {{ fileName ? 'Ganti file' : 'Pilih file' }}
                    </label>
                    <input
                        id="file"
                        ref="fileInput"
                        type="file"
                        name="file"
                        accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        class="sr-only"
                        @change="pickFile"
                    />
                    <p v-if="fileName" class="truncate text-[15px] font-semibold">{{ fileName }}</p>

                    <p v-if="uploadForm.errors.file" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                        {{ uploadForm.errors.file }}
                    </p>

                    <AppButton type="submit" :disabled="uploadForm.file === null" :loading="uploadForm.processing">
                        {{ uploadForm.file === null ? 'Pilih file dulu' : 'Periksa File' }}
                    </AppButton>
                </form>
            </AppCard>
        </div>

        <section v-if="preview" class="flex flex-col gap-3" data-testid="import-preview">
            <h2 class="text-lg font-extrabold">3. Hasil pemeriksaan: {{ preview.file_name }}</h2>

            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-2xl border border-line bg-surface p-3">
                    <dt class="text-[13px] text-muted">Rumah baru</dt>
                    <dd class="text-2xl font-extrabold text-success">{{ formatNumber(preview.summary.new) }}</dd>
                </div>
                <div class="rounded-2xl border border-line bg-surface p-3">
                    <dt class="text-[13px] text-muted">Berpenghuni</dt>
                    <dd class="text-2xl font-extrabold">{{ formatNumber(preview.summary.residents) }}</dd>
                </div>
                <div class="rounded-2xl border border-line bg-surface p-3">
                    <dt class="text-[13px] text-muted">Sudah terdaftar</dt>
                    <dd class="text-2xl font-extrabold text-neutral">{{ formatNumber(preview.summary.skipped) }}</dd>
                </div>
                <div class="rounded-2xl border border-line bg-surface p-3">
                    <dt class="text-[13px] text-muted">Baris bermasalah</dt>
                    <dd :class="['text-2xl font-extrabold', preview.summary.errors > 0 ? 'text-danger' : '']">{{ formatNumber(preview.summary.errors) }}</dd>
                </div>
            </dl>

            <AppCard v-if="preview.problems.length > 0" variant="danger">
                <h3 class="font-extrabold">Baris bermasalah (tidak akan diimpor)</h3>
                <ul class="mt-1 flex flex-col gap-0.5 text-[15px]" data-testid="import-problems">
                    <li v-for="row in preview.problems" :key="row.line">
                        <strong>Baris {{ row.line }}</strong><template v-if="row.code"> ({{ row.code }})</template>: {{ row.message }}
                    </li>
                </ul>
            </AppCard>

            <div v-if="preview.sample.length > 0" class="overflow-x-auto rounded-[18px] border border-line bg-surface">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <caption class="px-3 py-2 text-left text-[13px] text-muted">
                        Contoh {{ preview.sample.length }} dari {{ formatNumber(preview.summary.new) }} rumah yang akan ditambahkan
                    </caption>
                    <thead class="bg-surface-2 font-mono text-[11px] tracking-[0.12em] text-muted uppercase">
                        <tr>
                            <th scope="col" class="px-3 py-2.5 font-medium">Baris</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Rumah</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Penghuni</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">No HP</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Mulai menghuni</th>
                            <th scope="col" class="px-3 py-2.5 font-medium">Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in preview.sample" :key="row.line" class="border-t border-table-line">
                            <td class="px-3 py-2 text-muted">{{ row.line }}</td>
                            <td class="px-3 py-2 font-bold">{{ row.code }}</td>
                            <td class="px-3 py-2">{{ row.resident_name ?? 'Tidak berpenghuni' }}</td>
                            <td class="px-3 py-2">{{ row.phone ?? '—' }}</td>
                            <td class="px-3 py-2">{{ row.starts_on ? formatDate(row.starts_on) : '—' }}</td>
                            <td class="px-3 py-2 text-muted">{{ row.notes ?? '' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p v-if="importForm.errors.file" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                {{ importForm.errors.file }}
            </p>

            <div class="max-w-md">
                <AppButton :disabled="preview.summary.new === 0" :loading="importForm.processing" data-testid="import-button" @click="runImport">
                    {{ preview.summary.new === 0 ? 'Tidak ada rumah baru untuk diimpor' : `Impor ${formatNumber(preview.summary.new)} Rumah` }}
                </AppButton>
            </div>
        </section>
    </AdminLayout>
</template>
