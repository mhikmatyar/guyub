<script setup>
import { ref } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/AppInput.vue';
import BalanceBadge from '@/Components/BalanceBadge.vue';
import BottomSheet from '@/Components/BottomSheet.vue';
import EmptyState from '@/Components/EmptyState.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatDate, formatDateLong, formatDateShort, formatRupiah, formatSignedBalance } from '@/lib/format';

// Halaman contoh komponen (hanya environment local/testing) untuk QA UI-04.
const sheetOpen = ref(false);
const amount = ref('48500');
const note = ref('');
const sampleDate = '2026-10-05';
</script>

<template>
    <AppLayout title="Contoh Komponen">
        <div class="flex flex-col gap-3">
            <h1 class="text-[26px] leading-tight font-extrabold">Contoh Komponen</h1>

            <AppCard variant="primary" data-testid="card-primary">
                <p class="text-[15px] font-semibold opacity-90">Saldo kas jimpitan</p>
                <p class="text-[40px] leading-tight font-extrabold" data-testid="money">{{ formatRupiah(1250000) }}</p>
            </AppCard>

            <AppCard data-testid="card-surface">
                <h2 class="text-lg font-extrabold">Format</h2>
                <dl class="mt-2 flex flex-col gap-1 text-[15px]">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">Saldo bertanda</dt>
                        <dd class="font-bold" data-testid="signed">
                            {{ formatSignedBalance(3000) }} / {{ formatSignedBalance(-1500) }} / {{ formatSignedBalance(0) }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">Tanggal UI</dt>
                        <dd class="font-bold" data-testid="date-long">{{ formatDateLong(sampleDate) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">Tanggal tabel</dt>
                        <dd class="font-bold">{{ formatDateShort(sampleDate) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">Tanggal umum</dt>
                        <dd class="font-bold">{{ formatDate(sampleDate) }}</dd>
                    </div>
                </dl>
            </AppCard>

            <AppCard>
                <h2 class="text-lg font-extrabold">Badge</h2>
                <div class="mt-2 flex flex-wrap gap-2">
                    <BalanceBadge status="overpaid" />
                    <BalanceBadge status="settled" />
                    <BalanceBadge status="arrears" />
                    <BalanceBadge status="vacant" />
                    <AppBadge tone="warning">Sisa pinjaman</AppBadge>
                </div>
            </AppCard>

            <AppCard>
                <h2 class="text-lg font-extrabold">Form</h2>
                <div class="mt-2 flex flex-col gap-3">
                    <AppInput
                        v-model="amount"
                        label="Uang fisik yang Anda terima (Rp)"
                        size="lg"
                        inputmode="numeric"
                        placeholder="Hitung lalu ketik di sini"
                    />
                    <AppInput
                        v-model="note"
                        label="Keterangan selisih (wajib)"
                        placeholder="mis. ada uang terselip"
                        error="Keterangan wajib diisi karena jumlahnya berbeda."
                    />
                </div>
            </AppCard>

            <EmptyState message="Belum ada pengeluaran bulan ini" description="Pengeluaran yang dicatat akan tampil di sini." />

            <AppButton variant="secondary" size="sm" data-testid="open-sheet" @click="sheetOpen = true">
                Buka panel nominal
            </AppButton>
            <AppButton variant="accent">Cocokkan ›</AppButton>
            <AppButton variant="whatsapp">Kirim ke Grup WA</AppButton>
            <AppButton disabled size="lg">Masih 3 rumah belum dicek</AppButton>
            <AppButton size="lg" data-testid="button-primary">Kirim Laporan &amp; Serahkan</AppButton>
        </div>

        <BottomSheet v-model:open="sheetOpen">
            <template #header>
                <span class="text-[46px] leading-none font-extrabold tracking-tight">A-07</span>
                <span class="text-lg font-semibold">Pak Contoh</span>
                <span class="text-sm font-bold text-primary">Belum dicek</span>
            </template>

            <div class="grid grid-cols-3 gap-2.5">
                <button
                    v-for="label in ['Kosong', '500', '1.000', '2.000', '5.000', 'Lainnya']"
                    :key="label"
                    type="button"
                    class="h-[70px] cursor-pointer rounded-2xl border-2 border-line-strong bg-surface text-[22px] font-extrabold"
                    @click="sheetOpen = false"
                >
                    {{ label }}
                </button>
            </div>
        </BottomSheet>
    </AppLayout>
</template>
