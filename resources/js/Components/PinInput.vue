<script setup>
import { computed, ref, useId } from 'vue';

// PIN 6 kotak (mockup P1): kotak terisi = garis primary + titik. Satu input asli yang
// tidak terlihat menutupi seluruh baris, jadi keyboard angka, tempel, dan pengelola
// kata sandi bekerja seperti input biasa.
const model = defineModel({ type: String, default: '' });

const props = defineProps({
    label: {
        type: String,
        required: true,
    },
    name: {
        type: String,
        required: true,
    },
    length: {
        type: Number,
        default: 6,
    },
    autocomplete: {
        type: String,
        default: 'off',
    },
    hint: {
        type: String,
        default: null,
    },
    error: {
        type: String,
        default: null,
    },
});

const id = useId();
const focused = ref(false);
const describedBy = computed(() => (props.error ? `${id}-error` : props.hint ? `${id}-hint` : undefined));

function onInput(event) {
    const digits = event.target.value.replace(/\D/g, '').slice(0, props.length);

    event.target.value = digits;
    model.value = digits;
}
</script>

<template>
    <div class="flex flex-col gap-2">
        <label :for="id" class="text-sm font-bold">{{ label }}</label>

        <div class="relative">
            <div class="grid gap-2" :style="{ gridTemplateColumns: `repeat(${length}, minmax(0, 1fr))` }" aria-hidden="true">
                <span
                    v-for="index in length"
                    :key="index"
                    :class="[
                        'grid h-[58px] place-items-center rounded-input bg-surface',
                        index <= model.length ? 'border-[1.5px] border-primary' : error ? 'border-[1.5px] border-danger' : 'border border-line-strong',
                        focused && index === Math.min(model.length + 1, length) ? 'outline-[3px] outline-offset-2 outline-accent' : '',
                    ]"
                >
                    <span v-if="index <= model.length" class="size-3 rounded-full bg-ink"></span>
                </span>
            </div>

            <!-- font-size 16px mencegah browser HP memperbesar halaman saat input difokus. -->
            <input
                :id="id"
                :value="model"
                type="password"
                :name="name"
                inputmode="numeric"
                pattern="[0-9]*"
                :maxlength="length"
                :autocomplete="autocomplete"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="describedBy"
                class="absolute inset-0 size-full cursor-pointer text-base opacity-0 outline-none"
                @input="onInput"
                @focus="focused = true"
                @blur="focused = false"
            />
        </div>

        <p v-if="error" :id="`${id}-error`" role="alert" class="rounded-xl bg-danger-soft px-3 py-2 text-sm font-semibold text-danger">{{ error }}</p>
        <p v-else-if="hint" :id="`${id}-hint`" class="text-sm text-muted">{{ hint }}</p>
    </div>
</template>
