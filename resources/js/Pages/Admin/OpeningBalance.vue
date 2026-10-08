<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate, formatRupiah, formatSignedBalance } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

const props = defineProps({
    today: {
        type: String,
        required: true,
    },
    // "YYYY-MM-DD" atau null bila belum diatur
    goLiveDate: {
        type: String,
        default: null,
    },
    hasClosedMonths: {
        type: Boolean,
        required: true,
    },
    // Nominal baris pembuka kas, atau null bila belum ada
    cashOpening: {
        type: Number,
        default: null,
    },
    // Urut kode rumah: [{ id, house_code, name, opening_balance, opening_note }]
    occupants: {
        type: Array,
        required: true,
    },
    // Kategori pengeluaran aktif: [{ id, name }]
    categories: {
        type: Array,
        required: true,
    },
    // [{ id, lender_name, purpose, category, principal, remaining, borrowed_on, disbursed_to_cash, status, note }]
    loans: {
        type: Array,
        required: true,
    },
});

const baseUrl = tenantUrl('admin/saldo-awal');
const digits = (value) => String(value ?? '').replace(/\D/g, '');
const selectClass = 'h-12 w-full rounded-xl border-2 border-line-strong bg-surface-soft px-3 text-base text-ink';

/* ---------- 1. Tanggal mulai pakai ---------- */

const goLiveForm = useForm({ go_live_date: props.goLiveDate ?? '', reason: '' });
const editingGoLive = ref(props.goLiveDate === null);

function saveGoLive() {
    goLiveForm.put(`${baseUrl}/tanggal`, {
        preserveScroll: true,
        onSuccess: () => {
            goLiveForm.reason = '';
            editingGoLive.value = false;
        },
    });
}

/* ---------- 2. Saldo kas awal ---------- */

const cashForm = useForm({ amount: props.cashOpening ?? '', reason: '' });
const editingCash = ref(props.cashOpening === null);

function saveCash() {
    cashForm
        .transform((data) => ({ ...data, amount: digits(data.amount) }))
        .put(`${baseUrl}/kas`, {
            preserveScroll: true,
            onSuccess: () => {
                cashForm.reason = '';
                editingCash.value = false;
            },
        });
}

/* ---------- 3. Saldo awal per penghuni ---------- */

const withOpening = computed(() => props.occupants.filter((occupant) => occupant.opening_balance !== 0 || occupant.opening_note !== null));
const startingClean = computed(() => props.occupants.length - withOpening.value.length);

// Penghuni yang sedang diisi/diubah; null = form tertutup.
const occupantForm = useForm({ occupancy_id: '', direction: 'plus', amount: '', note: '', reason: '' });
const showOccupantForm = ref(false);
const selectedOccupant = computed(() => props.occupants.find((occupant) => occupant.id === occupantForm.occupancy_id) ?? null);
const selectedAlreadySet = computed(
    () => selectedOccupant.value !== null && (selectedOccupant.value.opening_balance !== 0 || selectedOccupant.value.opening_note !== null),
);

function openOccupantForm(occupant = null) {
    occupantForm.clearErrors();
    occupantForm.occupancy_id = occupant?.id ?? '';
    occupantForm.direction = occupant && occupant.opening_balance < 0 ? 'minus' : 'plus';
    occupantForm.amount = occupant ? Math.abs(occupant.opening_balance) : '';
    occupantForm.note = occupant?.opening_note ?? '';
    occupantForm.reason = '';
    showOccupantForm.value = true;
}

function pickOccupant() {
    openOccupantForm(selectedOccupant.value);
}

function saveOccupant() {
    occupantForm
        .transform((data) => ({
            amount: (data.direction === 'minus' ? -1 : 1) * Number(digits(data.amount) || 0),
            note: data.note,
            reason: data.reason,
        }))
        .put(`${baseUrl}/penghuni/${occupantForm.occupancy_id}`, {
            preserveScroll: true,
            onSuccess: () => (showOccupantForm.value = false),
        });
}

const choiceClass = (active) => [
    'min-h-11 cursor-pointer rounded-[10px] border-2 px-2 text-sm font-bold',
    active ? 'border-primary bg-primary-soft text-success' : 'border-line-strong bg-surface text-ink',
];

/* ---------- 4. Pinjaman berjalan ---------- */

const loanForm = useForm({ lender_name: '', purpose: '', purpose_category_id: '', principal: '', borrowed_on: '', note: '' });
const showLoanForm = ref(false);
const totalRemaining = computed(() => props.loans.reduce((sum, loan) => sum + loan.remaining, 0));

function saveLoan() {
    loanForm
        .transform((data) => ({ ...data, principal: digits(data.principal), purpose_category_id: data.purpose_category_id || null }))
        .post(`${baseUrl}/pinjaman`, {
            preserveScroll: true,
            onSuccess: () => {
                loanForm.reset();
                showLoanForm.value = false;
            },
        });
}

const rowButtonClass = 'flex min-h-11 cursor-pointer items-center rounded-[10px] border border-line-strong bg-surface px-3 text-[13px] font-bold whitespace-nowrap';
</script>

<template>
    <AdminLayout title="Saldo Awal" subtitle="Kondisi kas dan penghuni saat mulai memakai Guyub">
        <p class="text-[15px] leading-snug text-muted">
            Diisi sekali di awal. Setelah tersimpan, setiap perubahan wajib disertai alasan dan tercatat di riwayat perubahan.
        </p>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <!-- 1. Tanggal mulai pakai -->
            <AppCard data-testid="go-live-card">
                <div class="flex flex-col gap-3">
                    <h2 class="text-lg font-extrabold">1. Tanggal mulai pakai</h2>
                    <p class="text-sm leading-snug text-muted">Kewajiban jimpitan harian tiap penghuni dihitung mulai tanggal ini. Hari-hari sebelumnya dianggap selesai.</p>

                    <div v-if="!editingGoLive" class="flex flex-wrap items-center justify-between gap-3">
                        <span class="text-2xl font-extrabold" data-testid="go-live-value">{{ formatDate(goLiveDate) }}</span>
                        <button v-if="!hasClosedMonths" type="button" :class="rowButtonClass" @click="editingGoLive = true">Ubah tanggal</button>
                        <AppBadge v-else>Terkunci: sudah ada tutup buku</AppBadge>
                    </div>

                    <form v-else class="flex flex-col gap-3" novalidate data-testid="go-live-form" @submit.prevent="saveGoLive">
                        <AppInput v-model="goLiveForm.go_live_date" label="Mulai pakai tanggal" type="date" name="go_live_date" :error="goLiveForm.errors.go_live_date" />
                        <AppInput
                            v-if="goLiveDate !== null"
                            v-model="goLiveForm.reason"
                            label="Alasan perubahan"
                            name="reason"
                            maxlength="255"
                            placeholder="mis. salah ketik tanggal"
                            :error="goLiveForm.errors.reason"
                        />
                        <AppButton type="submit" :loading="goLiveForm.processing">Simpan Tanggal</AppButton>
                        <AppButton v-if="goLiveDate !== null" variant="secondary" size="sm" @click="editingGoLive = false">Batal</AppButton>
                    </form>
                </div>
            </AppCard>

            <!-- 2. Saldo kas awal -->
            <AppCard data-testid="cash-card">
                <div class="flex flex-col gap-3">
                    <h2 class="text-lg font-extrabold">2. Saldo kas awal</h2>
                    <p class="text-sm leading-snug text-muted">
                        Total uang kas jimpitan menurut catatan bendahara pada tanggal mulai pakai. Menjadi satu baris pembuka di buku kas.
                    </p>

                    <div v-if="!editingCash" class="flex flex-wrap items-center justify-between gap-3">
                        <span class="text-2xl font-extrabold" data-testid="cash-value">{{ formatRupiah(cashOpening ?? 0) }}</span>
                        <button type="button" :class="rowButtonClass" @click="editingCash = true">Ubah saldo</button>
                    </div>

                    <p v-else-if="goLiveDate === null" class="rounded-xl bg-pending-soft px-3 py-2 text-sm font-semibold text-warning">
                        Atur tanggal mulai pakai dulu.
                    </p>

                    <form v-else class="flex flex-col gap-3" novalidate data-testid="cash-form" @submit.prevent="saveCash">
                        <AppInput
                            v-model="cashForm.amount"
                            label="Saldo kas (Rp)"
                            name="amount"
                            inputmode="numeric"
                            placeholder="mis. 2000000"
                            :error="cashForm.errors.amount"
                        />
                        <AppInput
                            v-if="cashOpening !== null"
                            v-model="cashForm.reason"
                            label="Alasan perubahan"
                            name="reason"
                            maxlength="255"
                            placeholder="mis. hitung ulang uang kas"
                            :error="cashForm.errors.reason"
                        />
                        <AppButton type="submit" :loading="cashForm.processing">Simpan Saldo Kas</AppButton>
                        <AppButton v-if="cashOpening !== null" variant="secondary" size="sm" @click="editingCash = false">Batal</AppButton>
                    </form>
                </div>
            </AppCard>
        </div>

        <!-- 3. Saldo awal per penghuni -->
        <AppCard data-testid="occupant-card">
            <div class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-lg font-extrabold">3. Saldo awal per penghuni</h2>
                    <div class="w-56">
                        <AppButton variant="secondary" size="sm" @click="openOccupantForm()">+ Isi saldo penghuni</AppButton>
                    </div>
                </div>
                <p class="text-sm leading-snug text-muted">
                    Semua penghuni mulai dari <strong>Rp 0</strong>. Isi hanya untuk yang sudah titip uang (lebih) atau disepakati menunggak (kurang).
                    Saldo awal penghuni tidak mengubah saldo kas, karena uangnya sudah termasuk saldo kas awal.
                </p>
                <p class="text-[15px] font-semibold" data-testid="clean-count">{{ startingClean }} penghuni mulai dari Rp 0 · {{ withOpening.length }} punya saldo awal</p>

                <form
                    v-if="showOccupantForm"
                    class="flex flex-col gap-3 rounded-2xl border-2 border-primary bg-surface-soft p-3.5"
                    novalidate
                    data-testid="occupant-form"
                    @submit.prevent="saveOccupant"
                >
                    <div class="flex flex-col gap-1.5">
                        <label for="occupancy_id" class="text-[15px] font-bold">Penghuni</label>
                        <select id="occupancy_id" v-model="occupantForm.occupancy_id" name="occupancy_id" :class="selectClass" @change="pickOccupant">
                            <option value="" disabled>Pilih rumah</option>
                            <option v-for="occupant in occupants" :key="occupant.id" :value="occupant.id">{{ occupant.house_code }} · {{ occupant.name }}</option>
                        </select>
                    </div>

                    <template v-if="selectedOccupant">
                        <fieldset class="flex flex-col gap-1.5">
                            <legend class="mb-1.5 text-[15px] font-bold">Jenis saldo awal</legend>
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" :aria-pressed="occupantForm.direction === 'plus'" :class="choiceClass(occupantForm.direction === 'plus')" @click="occupantForm.direction = 'plus'">
                                    Lebih (titip uang)
                                </button>
                                <button type="button" :aria-pressed="occupantForm.direction === 'minus'" :class="choiceClass(occupantForm.direction === 'minus')" @click="occupantForm.direction = 'minus'">
                                    Kurang (menunggak)
                                </button>
                            </div>
                        </fieldset>
                        <AppInput
                            v-model="occupantForm.amount"
                            label="Nominal (Rp)"
                            name="amount"
                            inputmode="numeric"
                            placeholder="mis. 10000"
                            hint="Isi 0 untuk mengembalikan ke mulai bersih."
                            :error="occupantForm.errors.amount"
                        />
                        <AppInput
                            v-model="occupantForm.note"
                            label="Keterangan"
                            name="note"
                            maxlength="255"
                            placeholder="mis. titip uang jimpitan Oktober"
                            :error="occupantForm.errors.note"
                        />
                        <AppInput
                            v-if="selectedAlreadySet"
                            v-model="occupantForm.reason"
                            label="Alasan perubahan"
                            name="reason"
                            maxlength="255"
                            :error="occupantForm.errors.reason"
                        />
                        <AppButton type="submit" :loading="occupantForm.processing">Simpan Saldo Penghuni</AppButton>
                    </template>
                    <AppButton variant="secondary" size="sm" @click="showOccupantForm = false">Batal</AppButton>
                </form>

                <div v-if="withOpening.length > 0" class="overflow-x-auto rounded-2xl border border-line">
                    <table class="w-full min-w-[560px] text-left text-sm">
                        <thead class="bg-surface-2 font-mono text-[11px] tracking-[0.12em] text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-3 py-2.5 font-medium">Rumah</th>
                                <th scope="col" class="px-3 py-2.5 font-medium">Penghuni</th>
                                <th scope="col" class="px-3 py-2.5 text-right font-medium">Saldo awal</th>
                                <th scope="col" class="px-3 py-2.5 font-medium">Keterangan</th>
                                <th scope="col" class="px-3 py-2.5 font-medium">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="occupant in withOpening" :key="occupant.id" class="border-t border-table-line" data-testid="opening-row">
                                <td class="px-3 py-2 font-bold">{{ occupant.house_code }}</td>
                                <td class="px-3 py-2">{{ occupant.name }}</td>
                                <td :class="['px-3 py-2 text-right font-extrabold whitespace-nowrap', occupant.opening_balance < 0 ? 'text-danger' : 'text-success']">
                                    {{ formatSignedBalance(occupant.opening_balance) }}
                                </td>
                                <td class="px-3 py-2 text-muted">{{ occupant.opening_note }}</td>
                                <td class="px-3 py-1.5">
                                    <button type="button" :class="rowButtonClass" :aria-label="`Ubah saldo awal ${occupant.house_code}`" @click="openOccupantForm(occupant)">Ubah</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </AppCard>

        <!-- 4. Pinjaman berjalan -->
        <AppCard data-testid="loan-card">
            <div class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-lg font-extrabold">4. Pinjaman yang masih berjalan</h2>
                    <div class="w-56">
                        <AppButton variant="secondary" size="sm" @click="showLoanForm = !showLoanForm">+ Catat pinjaman</AppButton>
                    </div>
                </div>
                <p class="text-sm leading-snug text-muted">
                    Utang kas jimpitan ke kas lain yang belum lunas saat mulai pakai. Dicatat sebagai utang saja: saldo kas tidak berubah.
                    Cicilan pengembaliannya nanti dicatat bendahara.
                </p>

                <form
                    v-if="showLoanForm"
                    class="grid gap-3 rounded-2xl border-2 border-primary bg-surface-soft p-3.5 sm:grid-cols-2"
                    novalidate
                    data-testid="loan-form"
                    @submit.prevent="saveLoan"
                >
                    <AppInput v-model="loanForm.lender_name" label="Pemberi pinjaman" name="lender_name" maxlength="100" placeholder="mis. Kas Bapak-bapak" :error="loanForm.errors.lender_name" />
                    <AppInput v-model="loanForm.principal" label="Sisa utang saat ini (Rp)" name="principal" inputmode="numeric" placeholder="mis. 1500000" :error="loanForm.errors.principal" />
                    <AppInput v-model="loanForm.purpose" label="Keperluan" name="purpose" maxlength="150" placeholder="mis. Pembangunan gapura" :error="loanForm.errors.purpose" />
                    <AppInput v-model="loanForm.borrowed_on" label="Tanggal pinjam" type="date" name="borrowed_on" :max="today" :error="loanForm.errors.borrowed_on" />
                    <div class="flex flex-col gap-1.5">
                        <label for="purpose_category_id" class="text-[15px] font-bold">Kategori keperluan (boleh kosong)</label>
                        <select id="purpose_category_id" v-model="loanForm.purpose_category_id" name="purpose_category_id" :class="selectClass">
                            <option value="">Tanpa kategori</option>
                            <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                        </select>
                        <p v-if="loanForm.errors.purpose_category_id" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">
                            {{ loanForm.errors.purpose_category_id }}
                        </p>
                    </div>
                    <AppInput v-model="loanForm.note" label="Catatan (boleh kosong)" name="note" maxlength="500" :error="loanForm.errors.note" />
                    <div class="sm:col-span-2">
                        <AppButton type="submit" :loading="loanForm.processing">Simpan Pinjaman</AppButton>
                    </div>
                </form>

                <p v-if="loans.length === 0" class="text-[15px] font-semibold">Belum ada pinjaman tercatat.</p>

                <template v-else>
                    <div class="overflow-x-auto rounded-2xl border border-line">
                        <table class="w-full min-w-[620px] text-left text-sm">
                            <thead class="bg-surface-2 font-mono text-[11px] tracking-[0.12em] text-muted uppercase">
                                <tr>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Pemberi pinjaman</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Keperluan</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Tanggal</th>
                                    <th scope="col" class="px-3 py-2.5 text-right font-medium">Jumlah</th>
                                    <th scope="col" class="px-3 py-2.5 text-right font-medium">Sisa utang</th>
                                    <th scope="col" class="px-3 py-2.5 font-medium">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="loan in loans" :key="loan.id" class="border-t border-table-line" data-testid="loan-row">
                                    <td class="px-3 py-2 font-bold">{{ loan.lender_name }}</td>
                                    <td class="px-3 py-2">
                                        {{ loan.purpose }}
                                        <span v-if="loan.category" class="block text-[13px] text-muted">{{ loan.category }}</span>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ formatDate(loan.borrowed_on) }}</td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">{{ formatRupiah(loan.principal) }}</td>
                                    <td class="px-3 py-2 text-right font-extrabold whitespace-nowrap text-warning">{{ formatRupiah(loan.remaining) }}</td>
                                    <td class="px-3 py-2">
                                        <AppBadge :tone="loan.status === 'paid' ? 'success' : 'warning'">{{ loan.status === 'paid' ? 'Lunas' : 'Berjalan' }}</AppBadge>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-[15px] font-semibold" data-testid="loan-total">Total sisa utang: {{ formatRupiah(totalRemaining) }}</p>
                </template>
            </div>
        </AppCard>
    </AdminLayout>
</template>
