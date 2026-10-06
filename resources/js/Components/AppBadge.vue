<script setup>
// Badge berbentuk pil. Warna tidak pernah dipakai sendirian: selalu ada teks label.
defineProps({
    tone: {
        type: String,
        default: 'neutral',
        validator: (value) => ['success', 'neutral', 'danger', 'warning'].includes(value),
    },
});

const tones = {
    success: 'bg-success-soft text-success',
    neutral: 'bg-neutral-soft text-neutral',
    danger: 'bg-danger-soft text-danger',
    warning: 'bg-pending-soft text-warning',
};
</script>

<template>
    <span :class="['inline-flex items-center rounded-full px-2.5 py-1 text-[13px] leading-tight font-bold', tones[tone]]">
        <slot />
    </span>
</template>
