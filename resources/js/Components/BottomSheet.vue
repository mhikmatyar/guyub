<script setup>
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';

// Bottom sheet (DESIGN.md §5): panel dari bawah, radius atas 26px.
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
        <div v-if="open" class="fixed inset-0 z-50 flex flex-col justify-end bg-overlay" @click.self="close">
            <div
                ref="panel"
                role="dialog"
                aria-modal="true"
                :aria-labelledby="title || $slots.header ? titleId : undefined"
                tabindex="-1"
                class="mx-auto flex max-h-[90vh] w-full max-w-[480px] flex-col gap-3.5 overflow-y-auto rounded-t-sheet bg-surface px-4 pt-5 pb-6 text-ink outline-none"
            >
                <div class="flex items-start justify-between gap-3">
                    <div :id="titleId" class="flex min-w-0 flex-col gap-0.5">
                        <slot name="header">
                            <span v-if="title" class="text-[22px] leading-tight font-extrabold">{{ title }}</span>
                        </slot>
                    </div>

                    <button
                        type="button"
                        :aria-label="closeLabel"
                        class="flex size-12 shrink-0 cursor-pointer items-center justify-center rounded-input border border-line-strong bg-transparent text-ink"
                        @click="close"
                    >
                        <svg
                            width="20"
                            height="20"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <path d="M18 6 6 18M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <slot />
            </div>
        </div>
    </Teleport>
</template>
