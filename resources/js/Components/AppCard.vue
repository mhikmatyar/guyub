<script setup>
// Kartu dasar (DESIGN.md §4–5): tanpa shadow, pemisahan dengan border & warna latar.
defineProps({
    variant: {
        type: String,
        default: 'surface',
        validator: (value) => ['surface', 'primary', 'success', 'danger'].includes(value),
    },
    padded: {
        type: Boolean,
        default: true,
    },
});

const variants = {
    surface: 'rounded-card border border-line bg-surface text-ink',
    primary: 'rounded-card-lg bg-primary text-on-primary',
    success: 'rounded-card bg-success-soft text-success',
    danger: 'rounded-card bg-danger-soft text-danger',
};
</script>

<template>
    <div :class="[variants[variant], padded ? 'p-4' : 'overflow-hidden']">
        <slot />
    </div>
</template>
