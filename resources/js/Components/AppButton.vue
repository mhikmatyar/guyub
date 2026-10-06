<script setup>
import { computed } from 'vue';

// Tombol dasar (DESIGN.md §5). Tombol nonaktif tampil bergaris putus-putus;
// isi slot harus menjelaskan alasannya, mis. "Masih 3 rumah belum dicek".
const props = defineProps({
    variant: {
        type: String,
        default: 'primary',
        validator: (value) => ['primary', 'secondary', 'accent', 'whatsapp', 'danger'].includes(value),
    },
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['sm', 'md', 'lg'].includes(value),
    },
    type: {
        type: String,
        default: 'button',
    },
    block: {
        type: Boolean,
        default: true,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    loading: {
        type: Boolean,
        default: false,
    },
});

const variants = {
    primary: 'border-2 border-transparent bg-primary text-on-primary font-extrabold',
    secondary: 'border border-line-strong bg-transparent text-ink font-semibold',
    accent: 'border-2 border-transparent bg-accent text-on-accent font-extrabold',
    whatsapp: 'border-2 border-transparent bg-online text-on-primary font-extrabold',
    danger: 'border-2 border-transparent bg-danger text-on-primary font-extrabold',
};

const sizes = {
    sm: 'min-h-12 rounded-input px-4 text-base',
    md: 'min-h-14 rounded-button px-5 text-[17px]',
    lg: 'min-h-16 rounded-button px-5 text-xl',
};

const classes = computed(() => [
    'inline-flex items-center justify-center gap-2 text-center leading-tight transition-colors',
    sizes[props.size],
    props.block ? 'w-full' : '',
    props.disabled
        ? 'cursor-not-allowed border-2 border-dashed border-line-strong bg-transparent font-bold text-muted'
        : [variants[props.variant], props.loading ? 'cursor-wait opacity-80' : 'cursor-pointer'],
]);
</script>

<template>
    <button :type="type" :class="classes" :disabled="disabled || loading" :aria-busy="loading || undefined">
        <slot />
    </button>
</template>
