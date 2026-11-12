<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PublicInfoCard from '@/Pages/Admin/Partials/PublicInfoCard.vue';
import RateCard from '@/Pages/Admin/Partials/RateCard.vue';
import WhatsAppCard from '@/Pages/Admin/Partials/WhatsAppCard.vue';
import { formatNumber } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    // { name, max_logo_kb }
    profile: {
        type: Object,
        required: true,
    },
    // { format: 'block_number' | 'number' }
    houseCode: {
        type: Object,
        required: true,
    },
    // { amounts: number[], max_items }
    quickAmounts: {
        type: Object,
        required: true,
    },
    // Format pesan laporan WA; bentuknya dijelaskan di Partials/WhatsAppCard.vue
    whatsapp: {
        type: Object,
        required: true,
    },
    // Halaman info warga; bentuknya dijelaskan di Partials/PublicInfoCard.vue
    publicInfo: {
        type: Object,
        required: true,
    },
    // Tarif jimpitan; bentuknya dijelaskan di Partials/RateCard.vue
    rates: {
        type: Object,
        required: true,
    },
});

const tenant = computed(() => usePage().props.tenant);

/* ---------- Perumahan: nama & logo ---------- */

const profileForm = useForm({
    name: props.profile.name,
    logo: null,
    remove_logo: false,
});

const profileUrl = tenantUrl('admin/pengaturan/perumahan');
const logoInput = ref(null);
const logoPreview = ref(null);

const shownLogo = computed(() => {
    if (logoPreview.value) {
        return logoPreview.value;
    }

    return profileForm.remove_logo ? null : tenant.value.logo_url;
});

function pickLogo(event) {
    const file = event.target.files[0] ?? null;

    profileForm.logo = file;
    profileForm.remove_logo = false;
    profileForm.clearErrors('logo');
    logoPreview.value = file ? URL.createObjectURL(file) : null;
}

function removeLogo() {
    profileForm.logo = null;
    profileForm.remove_logo = true;
    logoPreview.value = null;

    if (logoInput.value) {
        logoInput.value.value = '';
    }
}

function saveProfile() {
    profileForm.post(profileUrl, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            profileForm.logo = null;
            profileForm.remove_logo = false;
            logoPreview.value = null;

            if (logoInput.value) {
                logoInput.value.value = '';
            }
        },
    });
}

/* ---------- Alamat perumahan (slug) ---------- */

const slugForm = useForm({
    slug: props.profile.slug,
});

const origin = typeof window === 'undefined' ? '' : window.location.origin;
const slugChanged = computed(() => slugForm.slug.trim() !== props.profile.slug);

function saveSlug() {
    const next = slugForm.slug.trim();

    if (
        !window.confirm(
            `Ganti alamat perumahan menjadi ${origin}/${next}? Alamat lama tetap dialihkan ke alamat baru, tetapi petugas perlu memasang ulang aplikasi di layar utama HP.`,
        )
    ) {
        return;
    }

    // Alamat halaman ini ikut berganti, jadi tautan dibuat saat dikirim (bukan disimpan di awal).
    slugForm.post(tenantUrl('admin/pengaturan/alamat'), { preserveScroll: true });
}

/* ---------- Format kode rumah (T-68) ---------- */

const houseCodeOptions = [
    { value: 'block_number', label: 'Blok + nomor', example: 'A-07', note: 'Nomor boleh sama di blok berbeda. Mengganti blok ikut mengubah kode rumah.' },
    { value: 'number', label: 'Nomor saja', example: '165', note: 'Nomor tidak boleh kembar se-perumahan. Blok hanya pengelompokan dan boleh diganti tanpa mengubah kode.' },
];

const houseCodeForm = useForm({ format: props.houseCode.format });
const houseCodeChanged = computed(() => houseCodeForm.format !== props.houseCode.format);

function saveHouseCode() {
    const chosen = houseCodeOptions.find((option) => option.value === houseCodeForm.format);

    if (!window.confirm(`Ganti kode rumah menjadi "${chosen.label}" (contoh ${chosen.example})? Kode semua rumah dihitung ulang; riwayat setoran dan saldo tidak berubah.`)) {
        return;
    }

    houseCodeForm.post(tenantUrl('admin/pengaturan/kode-rumah'), { preserveScroll: true });
}

/* ---------- Tombol nominal cepat ---------- */

const amountsForm = useForm({
    amounts: [...props.quickAmounts.amounts],
});

const amountsUrl = tenantUrl('admin/pengaturan/nominal');
const newAmount = ref('');
const canAddAmount = computed(() => amountsForm.amounts.length < props.quickAmounts.max_items);

// Error per baris datang sebagai "amounts.0", "amounts.1", ...; tampilkan yang pertama.
const amountsError = computed(() => {
    const key = Object.keys(amountsForm.errors).find((name) => name === 'amounts' || name.startsWith('amounts.'));

    return key ? amountsForm.errors[key] : null;
});

function addAmount() {
    const digits = String(newAmount.value).replace(/\D/g, '');

    if (digits === '' || !canAddAmount.value) {
        return;
    }

    amountsForm.amounts.push(Number(digits));
    newAmount.value = '';
}

function removeAmount(index) {
    amountsForm.amounts.splice(index, 1);
}

function saveAmounts() {
    addAmount();

    amountsForm.post(amountsUrl, {
        preserveScroll: true,
        onSuccess: () => {
            amountsForm.amounts = [...props.quickAmounts.amounts];
        },
    });
}
</script>

<template>
    <AdminLayout title="Pengaturan" subtitle="Tarif jimpitan, data perumahan, dan tombol nominal petugas">
        <div class="grid items-start gap-4 lg:grid-cols-2">
            <RateCard :rates="rates" />

            <AppCard>
                <form class="flex flex-col gap-4" novalidate @submit.prevent="saveProfile">
                    <h2 class="text-lg font-extrabold">Perumahan</h2>

                    <AppInput
                        v-model="profileForm.name"
                        label="Nama perumahan"
                        name="name"
                        maxlength="100"
                        :error="profileForm.errors.name"
                    />

                    <div class="flex flex-col gap-1.5">
                        <span class="text-[15px] font-bold">Logo</span>

                        <div class="flex items-center gap-3">
                            <div class="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-line-strong bg-surface-soft">
                                <img v-if="shownLogo" :src="shownLogo" alt="Pratinjau logo" class="size-full object-contain" data-testid="logo-preview" />
                                <span v-else class="px-1 text-center text-[13px] text-muted">Belum ada logo</span>
                            </div>

                            <div class="flex min-w-0 flex-1 flex-col gap-2">
                                <label
                                    for="logo"
                                    class="flex min-h-12 cursor-pointer items-center justify-center rounded-input border border-line-strong px-4 text-base font-semibold"
                                >
                                    {{ shownLogo ? 'Ganti logo' : 'Pilih logo' }}
                                </label>
                                <input
                                    id="logo"
                                    ref="logoInput"
                                    type="file"
                                    name="logo"
                                    accept="image/png,image/jpeg,image/webp"
                                    class="sr-only"
                                    @change="pickLogo"
                                />
                                <button
                                    v-if="shownLogo"
                                    type="button"
                                    class="min-h-11 cursor-pointer text-[15px] font-semibold text-danger underline"
                                    @click="removeLogo"
                                >
                                    Hapus logo
                                </button>
                            </div>
                        </div>

                        <p v-if="!profileForm.errors.logo" class="text-sm text-muted">
                            Gambar JPG, PNG, atau WebP. Paling besar {{ formatNumber(profile.max_logo_kb / 1024) }} MB.
                        </p>
                        <p v-else role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                            {{ profileForm.errors.logo }}
                        </p>
                    </div>

                    <AppButton type="submit" :loading="profileForm.processing">Simpan Perumahan</AppButton>
                </form>
            </AppCard>

            <AppCard>
                <form class="flex flex-col gap-4" novalidate data-testid="slug-form" @submit.prevent="saveSlug">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-lg font-extrabold">Alamat perumahan</h2>
                        <p class="text-[15px] text-muted">
                            Alamat yang dibuka petugas, pengurus, dan warga. Sekarang:
                            <span class="font-mono text-[13px] break-all text-ink" data-testid="slug-current">{{ origin }}/{{ profile.slug }}</span>
                        </p>
                    </div>

                    <AppInput
                        v-model="slugForm.slug"
                        label="Alamat baru"
                        name="slug"
                        :maxlength="profile.max_slug_length"
                        autocapitalize="none"
                        autocomplete="off"
                        spellcheck="false"
                        hint="Huruf kecil, angka, dan tanda hubung. Contoh: griya-asri"
                        :error="slugForm.errors.slug"
                    />

                    <p class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-2.5 text-[15px] leading-snug text-warn">
                        Alamat lama otomatis dialihkan ke alamat baru. Petugas perlu memasang ulang aplikasi di layar utama HP, dan alamat di
                        pesan WA berikutnya ikut berganti.
                    </p>

                    <AppButton type="submit" variant="secondary" :loading="slugForm.processing" :disabled="!slugChanged">Ganti Alamat</AppButton>
                </form>
            </AppCard>

            <AppCard>
                <form class="flex flex-col gap-4" novalidate data-testid="house-code-form" @submit.prevent="saveHouseCode">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-lg font-extrabold">Kode rumah</h2>
                        <p class="text-[15px] text-muted">Kode yang tampil di layar petugas, laporan, dan stiker QR.</p>
                    </div>

                    <fieldset class="flex flex-col gap-2.5">
                        <legend class="sr-only">Format kode rumah</legend>
                        <label
                            v-for="option in houseCodeOptions"
                            :key="option.value"
                            :class="[
                                'flex cursor-pointer items-start gap-3 rounded-input border px-3.5 py-3',
                                houseCodeForm.format === option.value ? 'border-primary bg-primary-soft' : 'border-line-strong bg-surface',
                            ]"
                        >
                            <input v-model="houseCodeForm.format" type="radio" name="format" :value="option.value" class="mt-1 size-4 accent-[var(--primary)]" />
                            <span class="flex min-w-0 flex-col gap-0.5">
                                <span class="text-[15px] font-bold">
                                    {{ option.label }} <span class="font-mono text-[13px] font-semibold text-muted">contoh {{ option.example }}</span>
                                </span>
                                <span class="text-sm leading-snug text-muted">{{ option.note }}</span>
                            </span>
                        </label>
                    </fieldset>

                    <p v-if="houseCodeForm.errors.format" role="alert" class="rounded-input border border-danger bg-danger-soft px-3.5 py-2.5 text-sm leading-snug font-semibold text-danger" data-testid="house-code-error">
                        {{ houseCodeForm.errors.format }}
                    </p>

                    <AppButton type="submit" variant="secondary" :loading="houseCodeForm.processing" :disabled="!houseCodeChanged">Simpan Kode Rumah</AppButton>
                </form>
            </AppCard>

            <AppCard>
                <form class="flex flex-col gap-4" novalidate @submit.prevent="saveAmounts">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-lg font-extrabold">Tombol nominal cepat</h2>
                        <p class="text-[15px] text-muted">
                            Tombol yang muncul saat petugas mengetuk rumah, selain "Kosong" dan "Lainnya". Paling banyak
                            {{ quickAmounts.max_items }} nominal.
                        </p>
                    </div>

                    <ul v-if="amountsForm.amounts.length > 0" class="flex flex-wrap gap-2" data-testid="amount-list">
                        <li
                            v-for="(amount, index) in amountsForm.amounts"
                            :key="`${amount}-${index}`"
                            class="flex min-h-12 items-center gap-1 rounded-input border-2 border-line-strong bg-surface pr-1 pl-3.5"
                        >
                            <span class="text-lg font-extrabold">{{ formatNumber(amount) }}</span>
                            <button
                                type="button"
                                :aria-label="`Hapus nominal ${formatNumber(amount)}`"
                                class="flex size-11 cursor-pointer items-center justify-center rounded-xl text-muted"
                                @click="removeAmount(index)"
                            >
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                                    <path d="M18 6 6 18M6 6l12 12" />
                                </svg>
                            </button>
                        </li>
                    </ul>
                    <p v-else class="rounded-card border border-dashed border-line-strong px-4 py-5 text-center text-[15px] text-muted">
                        Belum ada nominal. Tambahkan paling sedikit satu.
                    </p>

                    <div v-if="canAddAmount" class="flex items-end gap-2">
                        <div class="min-w-0 flex-1">
                            <AppInput
                                v-model="newAmount"
                                label="Tambah nominal (Rp)"
                                name="new_amount"
                                inputmode="numeric"
                                placeholder="mis. 3000"
                                @keydown.enter.prevent="addAmount"
                            />
                        </div>
                        <div class="w-28">
                            <AppButton variant="secondary" size="sm" @click="addAmount">Tambah</AppButton>
                        </div>
                    </div>

                    <p v-if="amountsError" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                        {{ amountsError }}
                    </p>

                    <AppButton type="submit" :loading="amountsForm.processing">Simpan Tombol Nominal</AppButton>
                </form>
            </AppCard>

            <PublicInfoCard :public-info="publicInfo" />

            <WhatsAppCard :whatsapp="whatsapp" />
        </div>
    </AdminLayout>
</template>
