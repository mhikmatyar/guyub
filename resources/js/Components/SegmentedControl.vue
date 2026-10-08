<script setup>
// Pilihan bersegmen (mockup P1 & P3): wadah surface-2, pilihan aktif = surface + border.
const model = defineModel({ type: [String, Number], required: true });

defineProps({
    // [{ value, label }]
    options: {
        type: Array,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
    // 'md' = 46px (P1), 'sm' = 40px (P3)
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['sm', 'md'].includes(value),
    },
});
</script>

<template>
    <div
        role="group"
        :aria-label="label"
        class="grid gap-1 rounded-input border border-line bg-surface-2 p-1"
        :style="{ gridTemplateColumns: `repeat(${options.length}, minmax(0, 1fr))` }"
    >
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            :aria-pressed="model === option.value"
            :class="[
                'cursor-pointer px-1 leading-tight',
                size === 'sm' ? 'min-h-11 rounded-[10px] text-sm' : 'min-h-[46px] rounded-[11px] text-[15px]',
                model === option.value ? 'border border-line bg-surface font-bold text-ink' : 'border border-transparent bg-transparent font-semibold text-muted',
            ]"
            :data-testid="`segment-${option.value}`"
            @click="model = option.value"
        >
            {{ option.label }}
        </button>
    </div>
</template>
