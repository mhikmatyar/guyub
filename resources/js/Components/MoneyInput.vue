<script setup>
import { ref, watch } from 'vue';
import { formatNumber } from '@/lib/format';

// Kolom uang besar (mockup v2 B2, B3): awalan "Rp", hanya angka, ditampilkan dengan titik ribuan.
// Nilainya bilangan bulat rupiah, atau null selama masih kosong.
const model = defineModel({ type: Number, default: null });

defineOptions({ inheritAttrs: false });

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    max: {
        type: Number,
        required: true,
    },
    invalid: {
        type: Boolean,
        default: false,
    },
});

const display = (value) => (value === null || value === undefined ? '' : formatNumber(value));
const text = ref(display(model.value));

// Nilai yang diubah dari luar (mis. tombol nominal cepat) ikut tampil.
watch(model, (value) => (text.value = display(value)));

function onInput(event) {
    const digits = event.target.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    const amount = digits === '' ? null : Math.min(Number(digits), props.max);

    model.value = amount;
    text.value = display(amount);
    event.target.value = text.value;
}
</script>

<template>
    <div
        :class="[
            'flex h-[58px] items-center gap-2.5 rounded-input bg-surface px-4 focus-within:border-[1.5px] focus-within:border-primary',
            invalid ? 'border-[1.5px] border-danger' : 'border border-line-strong',
        ]"
    >
        <span class="text-[15px] font-bold text-muted" aria-hidden="true">Rp</span>
        <input
            :id="id"
            :value="text"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            placeholder="0"
            class="h-full w-full min-w-0 bg-transparent text-2xl font-extrabold text-ink placeholder:text-muted focus:outline-none"
            :aria-invalid="invalid ? 'true' : undefined"
            v-bind="$attrs"
            @input="onInput"
        />
    </div>
</template>
