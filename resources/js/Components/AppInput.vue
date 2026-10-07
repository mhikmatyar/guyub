<script setup>
import { computed, useId } from 'vue';

// Input form (DESIGN.md §5): label di atas, tinggi 48–56px,
// pesan error sebagai kotak berwarna di bawah input.
const model = defineModel({ type: [String, Number], default: '' });

const props = defineProps({
    label: {
        type: String,
        required: true,
    },
    type: {
        type: String,
        default: 'text',
    },
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['md', 'lg'].includes(value),
    },
    hint: {
        type: String,
        default: null,
    },
    error: {
        type: String,
        default: null,
    },
    id: {
        type: String,
        default: null,
    },
});

defineOptions({ inheritAttrs: false });

const generatedId = useId();
const inputId = computed(() => props.id ?? generatedId);
const describedBy = computed(() => {
    if (props.error) {
        return `${inputId.value}-error`;
    }

    return props.hint ? `${inputId.value}-hint` : undefined;
});

const sizes = {
    md: 'h-12 rounded-input px-3.5 text-base',
    lg: 'h-14 rounded-input px-4 text-base font-bold',
};
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <label :for="inputId" class="text-sm font-bold">{{ label }}</label>

        <input
            :id="inputId"
            v-model="model"
            :type="type"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="describedBy"
            :class="[
                'w-full bg-surface text-ink placeholder:font-normal placeholder:text-muted focus:border-[1.5px] focus:border-primary focus:outline-none',
                sizes[size],
                error ? 'border-[1.5px] border-danger' : 'border border-line-strong',
            ]"
            v-bind="$attrs"
        />

        <p v-if="hint && !error" :id="`${inputId}-hint`" class="text-sm text-muted">{{ hint }}</p>

        <p
            v-if="error"
            :id="`${inputId}-error`"
            role="alert"
            class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger"
        >
            {{ error }}
        </p>
    </div>
</template>
