<script setup>
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';

// Bottom sheet (DESIGN.md §5, mockup P3): panel dari bawah, radius atas 26px, pegangan kecil
// di atas, muncul dengan geser ~200ms. Ditutup dengan mengetuk latar gelap, tombol Esc,
// atau tombol tutup (hanya untuk pembaca layar).
const open = defineModel('open', { type: Boolean, default: false });

defineProps({
    title: {
        type: String,
        default: null,
    },
    closeLabel: {
        type: String,
        default: 'Tutup',
    },
});

const titleId = useId();
const panel = ref(null);
let previouslyFocused = null;

function close() {
    open.value = false;
}

function onKeydown(event) {
    if (event.key === 'Escape') {
        close();
    }
}

watch(open, async (isOpen) => {
    if (isOpen) {
        previouslyFocused = document.activeElement;
        document.addEventListener('keydown', onKeydown);
        document.body.style.overflow = 'hidden';
        await nextTick();
        panel.value?.focus();
    } else {
        document.removeEventListener('keydown', onKeydown);
        document.body.style.overflow = '';
        previouslyFocused?.focus?.();
    }
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown);
    document.body.style.overflow = '';
});
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="fixed inset-0 z-50 flex flex-col justify-end">
            <div class="absolute inset-0 animate-fade-in bg-overlay" data-testid="sheet-backdrop" @click="close"></div>

            <div
                ref="panel"
                role="dialog"
                aria-modal="true"
                :aria-labelledby="title || $slots.header ? titleId : undefined"
                tabindex="-1"
                class="relative mx-auto flex max-h-[92dvh] w-full max-w-[480px] animate-sheet-up flex-col gap-3.5 overflow-y-auto rounded-t-sheet border-t border-line bg-surface px-4 pt-3 pb-[max(1.625rem,env(safe-area-inset-bottom))] text-ink outline-none"
            >
                <span class="h-1 w-10 shrink-0 self-center rounded-full bg-line-strong" aria-hidden="true"></span>

                <div :id="titleId" class="flex min-w-0 items-center gap-3.5">
                    <slot name="header">
                        <span v-if="title" class="text-[22px] leading-tight font-extrabold">{{ title }}</span>
                    </slot>
                </div>

                <slot />

                <button type="button" class="sr-only" @click="close">{{ closeLabel }}</button>
            </div>
        </div>
    </Teleport>
</template>
