<script setup>
import { Link } from '@inertiajs/vue3';

// Navigasi bawah layar HP (mockup v2 "Bendahara"): tinggi 78px; tab aktif = ikon di dalam
// pil primary-soft + label tebal hijau.
defineProps({
    // [{ key, label, href, icon (komponen), active }]
    items: {
        type: Array,
        required: true,
    },
    label: {
        type: String,
        default: 'Menu utama',
    },
});
</script>

<template>
    <nav :aria-label="label" class="shrink-0 border-t border-line bg-surface pb-[max(0.625rem,env(safe-area-inset-bottom))]">
        <ul class="grid h-[67px]" :style="{ gridTemplateColumns: `repeat(${items.length}, minmax(0, 1fr))` }">
            <li v-for="item in items" :key="item.key" class="flex">
                <Link
                    :href="item.href"
                    :aria-current="item.active ? 'page' : undefined"
                    :class="[
                        'flex flex-1 flex-col items-center justify-center gap-1 text-xs',
                        item.active ? 'font-extrabold text-primary-text' : 'font-semibold text-muted',
                    ]"
                    :data-testid="`nav-${item.key}`"
                >
                    <span :class="['rounded-full px-4 py-[3px]', item.active ? 'bg-primary-soft' : '']">
                        <component :is="item.icon" :size="22" :stroke-width="2" aria-hidden="true" />
                    </span>
                    {{ item.label }}
                </Link>
            </li>
        </ul>
    </nav>
</template>
