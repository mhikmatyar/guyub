import { ref } from 'vue';

// Mode gelap opsional (PRD F-21); bawaannya terang.
// - Akun kelompok ronda dan warga: pilihan disimpan per HP di localStorage.
// - Pengurus (bendahara/admin): pilihan juga disimpan di akunnya (users.preferred_theme),
//   jadi ikut ke HP lain setelah login.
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

// Alamat penyimpan tema akun pengurus yang sedang login ("/{slug}/tema"), atau null.
let accountUrl = null;
let wasStaff = false;

function xsrfToken() {
    const cookie = globalThis.document?.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

/** Simpan tema ke akun pengurus. Gagal (mis. tanpa sinyal) diabaikan: tema di HP ini tetap berganti. */
export async function saveAccountTheme(url, value, fetcher = globalThis.fetch) {
    try {
        const response = await fetcher(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({ theme: value }),
        });

        return response.ok;
    } catch {
        return false;
    }
}

/**
 * Dipanggil tiap halaman berganti dengan props bersama Inertia.
 * Saat pengurus baru masuk (login, atau halaman pertama dibuka sebagai pengurus), tema mengikuti
 * pilihan di akunnya. Sesudah itu tombol tema yang berkuasa, supaya pilihan yang baru ditekan
 * tidak ditimpa props lama.
 */
export function syncAccountTheme(props, options = {}) {
    const user = props?.auth?.user ?? null;
    const slug = props?.tenant?.slug ?? null;

    accountUrl = user && slug ? `/${slug}/tema` : null;

    if (user && !wasStaff && isValid(user.theme) && user.theme !== theme.value) {
        theme.value = applyTheme(user.theme, options);
    }

    wasStaff = Boolean(user);

    return theme.value;
}

export function useTheme() {
    function setTheme(value) {
        theme.value = applyTheme(value);

        if (accountUrl) {
            saveAccountTheme(accountUrl, theme.value);
        }
    }

    function toggleTheme() {
        setTheme(theme.value === 'dark' ? 'light' : 'dark');
    }

    return { theme, setTheme, toggleTheme };
}
