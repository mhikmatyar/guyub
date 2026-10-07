<script setup>
import { Link } from '@inertiajs/vue3';
import { formatRupiah } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Kartu sisa pinjaman antar kas (mockup v2 B1; PRD F-20). Satu baris per pinjaman yang belum lunas;
// mengetuknya membuka halaman pinjaman.
defineProps({
    // [{ id, lender, purpose, principal, outstanding }]
    loans: {
        type: Array,
        required: true,
    },
});

const loansUrl = tenantUrl('bendahara/kas/pinjaman');
</script>

<template>
    <Link
        v-for="loan in loans"
        :key="loan.id"
        :href="loansUrl"
        class="flex items-center justify-between gap-3 rounded-card border border-line bg-surface px-[18px] py-3.5"
        data-testid="loan-balance"
    >
        <span class="min-w-0 text-sm leading-snug text-muted">
            Sisa pinjaman ke<br />
            <b class="text-ink">{{ loan.lender }}</b>
        </span>
        <span class="shrink-0 text-[19px] font-extrabold text-warn">{{ formatRupiah(loan.outstanding) }}</span>
    </Link>
</template>
