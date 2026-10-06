<script setup>
// Empty state (DESIGN.md §5): kalimat sederhana, mis. "Belum ada pengeluaran bulan ini".
defineProps({
    message: {
        type: String,
        required: true,
    },
    description: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <div class="flex flex-col items-center gap-2 rounded-card border border-dashed border-line-strong px-4 py-8 text-center">
        <p class="text-base font-bold">{{ message }}</p>
        <p v-if="description" class="text-[15px] text-muted">{{ description }}</p>
        <div v-if="$slots.default" class="mt-2 w-full">
            <slot />
        </div>
    </div>
</template>
