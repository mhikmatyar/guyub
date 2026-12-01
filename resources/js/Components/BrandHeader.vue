<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Header merek yang sama di layar petugas, bendahara, dan admin (desain: logo "G" + "Guyub"
// + subjudul mono "JIMPITAN · <NAMA PERUMAHAN>"). Nama perumahan dari props tenant.
const page = usePage();
const subtitle = computed(() => {
    const name = page.props.tenant?.name;
    return name ? `JIMPITAN · ${name.toUpperCase()}` : 'JIMPITAN';
});
</script>

<template>
    <header class="flex shrink-0 items-center gap-2.5 border-b border-line bg-surface px-4 pt-3 pb-2.5" data-testid="brand-header">
        <span class="grid size-8 shrink-0 place-items-center rounded-[10px] bg-primary text-[17px] font-extrabold text-on-primary" aria-hidden="true">G</span>
        <div class="min-w-0">
            <div class="text-base leading-[1.1] font-extrabold">Guyub</div>
            <div class="mt-0.5 truncate font-mono text-[11px] tracking-[0.08em] whitespace-nowrap text-muted">{{ subtitle }}</div>
        </div>
    </header>
</template>
