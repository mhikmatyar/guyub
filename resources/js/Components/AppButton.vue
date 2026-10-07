<script setup>
import { computed } from 'vue';

// Tombol dasar (DESIGN.md §5, mockup v2). Tombol nonaktif tampil bergaris putus-putus;
// isi slot harus menjelaskan alasannya, mis. "Masih 3 rumah belum dicek".
const props = defineProps({
    // 'todo' = tombol bergaris putus-putus kuning yang tetap bisa diketuk ("Masih N rumah belum dicek ›")
    variant: {
        type: String,
        default: 'primary',
        validator: (value) => ['primary', 'secondary', 'accent', 'whatsapp', 'danger', 'todo'].includes(value),
    },
    // sm = 48px · md = 56px · lg = 64px (tombol aksi utama)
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
    primary: 'border border-transparent bg-primary text-on-primary font-extrabold',
    secondary: 'border border-line-strong bg-surface text-ink font-bold',
    accent: 'border border-transparent bg-accent text-on-accent font-extrabold',
    whatsapp: 'border border-transparent bg-wa text-on-wa font-extrabold',
    danger: 'border border-transparent bg-danger text-surface font-extrabold',
    todo: 'border-[1.5px] border-dashed border-todo-line bg-transparent text-todo-text font-extrabold',
};

const sizes = {
    sm: 'min-h-12 rounded-input px-4 text-base',
    md: 'min-h-14 rounded-button px-5 text-[17px]',
    lg: 'min-h-16 rounded-button px-5 text-[18px]',
};

const classes = computed(() => [
    'inline-flex items-center justify-center gap-2 text-center leading-tight transition-colors',
    sizes[props.size],
    props.block ? 'w-full' : '',
    props.disabled
        ? 'cursor-not-allowed border-[1.5px] border-dashed border-line-strong bg-transparent font-bold text-muted'
        : [variants[props.variant], props.loading ? 'cursor-wait opacity-80' : 'cursor-pointer'],
]);
</script>

<template>
    <button :type="type" :class="classes" :disabled="disabled || loading" :aria-busy="loading || undefined">
        <slot />
    </button>
</template>
