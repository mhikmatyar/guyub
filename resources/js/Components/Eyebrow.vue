<script setup>
// Label kecil kapital (DESIGN.md §3): JetBrains Mono, renggang, warna muted.
defineProps({
    as: {
        type: String,
        default: 'p',
    },
    // 'md' = 12px (layar HP), 'sm' = 11px (sidebar & tabel admin)
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['sm', 'md'].includes(value),
    },
});
</script>

<template>
    <component :is="as" :class="['font-mono leading-normal tracking-[0.16em] text-muted uppercase', size === 'sm' ? 'text-[11px]' : 'text-xs']">
        <slot />
    </component>
</template>
