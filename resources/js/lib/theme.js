import { ref } from 'vue';

// Mode gelap opsional (PRD F-21). Pilihan disimpan per HP di localStorage; bawaannya terang.
// Tema dipasang sebagai atribut data-theme di <html>; skrip kecil di app.blade.php memasangnya
// sebelum halaman digambar supaya tidak berkedip terang dulu.

export const THEME_KEY = 'guyub-theme';

const isValid = (value) => value === 'light' || value === 'dark';

/** Tema tersimpan di HP ini; 'light' bila belum pernah memilih atau penyimpanan tidak bisa dibaca. */
export function storedTheme(storage = globalThis.localStorage) {
    try {
        const value = storage?.getItem(THEME_KEY);

        return isValid(value) ? value : 'light';
    } catch {
        return 'light';
    }
}

/** Pasang tema ke dokumen dan simpan pilihannya. */
export function applyTheme(value, { root = globalThis.document?.documentElement, storage = globalThis.localStorage } = {}) {
    const next = isValid(value) ? value : 'light';

    if (root) {
        root.dataset.theme = next;
    }

    try {
        storage?.setItem(THEME_KEY, next);
    } catch {
        // Penyimpanan penuh atau diblokir: tema tetap berganti untuk kunjungan ini.
    }

    return next;
}

// Satu keadaan untuk seluruh aplikasi, supaya semua tombol tema selalu sepakat.
const theme = ref(typeof document === 'undefined' ? 'light' : storedTheme());

export function useTheme() {
    function setTheme(value) {
        theme.value = applyTheme(value);
    }

    function toggleTheme() {
        setTheme(theme.value === 'dark' ? 'light' : 'dark');
    }

    return { theme, setTheme, toggleTheme };
}
