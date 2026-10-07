<script setup>
import { Moon, Sun } from 'lucide-vue-next';
import { useTheme } from '@/lib/theme';

// Tombol mode gelap/terang (PRD F-21): bulan saat terang, matahari saat gelap. Pilihan disimpan di HP ini.
const { theme, toggleTheme } = useTheme();
</script>

<template>
    <button
        type="button"
        class="grid size-11 shrink-0 cursor-pointer place-items-center rounded-input border border-line-strong bg-surface text-ink"
        :aria-label="theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'"
        :aria-pressed="theme === 'dark'"
        data-testid="theme-toggle"
        @click="toggleTheme"
    >
        <Sun v-if="theme === 'dark'" :size="20" :stroke-width="2" aria-hidden="true" />
        <Moon v-else :size="20" :stroke-width="2" aria-hidden="true" />
    </button>
</template>
