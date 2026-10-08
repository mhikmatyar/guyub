import { describe, expect, it, vi } from 'vitest';
import { applyTheme, saveAccountTheme, storedTheme, syncAccountTheme, THEME_KEY, useTheme } from './theme';

function memoryStorage(initial = {}) {
    const data = { ...initial };

    return {
        getItem: (key) => (key in data ? data[key] : null),
        setItem: (key, value) => {
            data[key] = String(value);
        },
        data,
    };
}

describe('tema (F-21)', () => {
    it('bawaannya terang bila belum pernah memilih (F21-01)', () => {
        expect(storedTheme(memoryStorage())).toBe('light');
    });

    it('membaca pilihan yang tersimpan di HP ini (F21-03)', () => {
        expect(storedTheme(memoryStorage({ [THEME_KEY]: 'dark' }))).toBe('dark');
    });

    it('mengabaikan nilai yang tidak dikenal dan penyimpanan yang rusak', () => {
        expect(storedTheme(memoryStorage({ [THEME_KEY]: 'ungu' }))).toBe('light');
        expect(storedTheme({ getItem: () => { throw new Error('diblokir'); } })).toBe('light');
        expect(storedTheme(null)).toBe('light');
    });

    it('memasang data-theme di dokumen dan menyimpan pilihannya', () => {
        const root = { dataset: {} };
        const storage = memoryStorage();

        expect(applyTheme('dark', { root, storage })).toBe('dark');
        expect(root.dataset.theme).toBe('dark');
        expect(storage.data[THEME_KEY]).toBe('dark');

        expect(applyTheme('light', { root, storage })).toBe('light');
        expect(root.dataset.theme).toBe('light');
    });

    it('tetap berganti tema walau penyimpanan gagal, dan menolak nilai asing', () => {
        const root = { dataset: {} };

        expect(applyTheme('dark', { root, storage: { setItem: () => { throw new Error('penuh'); } } })).toBe('dark');
        expect(root.dataset.theme).toBe('dark');
        expect(applyTheme('ungu', { root, storage: memoryStorage() })).toBe('light');
    });
});

describe('tema di akun pengurus (F21-02)', () => {
    const staff = (theme) => ({ tenant: { slug: 'griya-demo' }, auth: { user: { name: 'Bu Sari', roles: ['treasurer'], theme } } });
    const guest = { tenant: { slug: 'griya-demo' }, auth: { user: null } };

    it('mengirim pilihan ke server dan tidak mengganggu bila gagal', async () => {
        const fetcher = vi.fn().mockResolvedValue({ ok: true });

        expect(await saveAccountTheme('/griya-demo/tema', 'dark', fetcher)).toBe(true);
        expect(fetcher).toHaveBeenCalledTimes(1);

        const [url, options] = fetcher.mock.calls[0];
        expect(url).toBe('/griya-demo/tema');
        expect(options.method).toBe('POST');
        expect(JSON.parse(options.body)).toEqual({ theme: 'dark' });

        expect(await saveAccountTheme('/griya-demo/tema', 'dark', vi.fn().mockRejectedValue(new Error('tanpa sinyal')))).toBe(false);
        expect(await saveAccountTheme('/griya-demo/tema', 'dark', vi.fn().mockResolvedValue({ ok: false }))).toBe(false);
    });

    it('memakai tema akun saat pengurus baru masuk, lalu tombol tema yang berkuasa', () => {
        const root = { dataset: {} };
        const storage = memoryStorage();
        const options = { root, storage };
        const { theme } = useTheme();

        // Tamu (halaman login): tema HP ini tidak disentuh.
        expect(syncAccountTheme(guest, options)).toBe('light');
        expect(root.dataset.theme).toBeUndefined();

        // Login dengan akun yang menyimpan gelap: langsung gelap dan tersimpan di HP ini.
        expect(syncAccountTheme(staff('dark'), options)).toBe('dark');
        expect(theme.value).toBe('dark');
        expect(root.dataset.theme).toBe('dark');
        expect(storage.data[THEME_KEY]).toBe('dark');

        // Pindah halaman dengan props lama (mis. tombol baru saja ditekan): tidak ditimpa.
        theme.value = applyTheme('light', options);
        expect(syncAccountTheme(staff('dark'), options)).toBe('light');
        expect(root.dataset.theme).toBe('light');

        // Logout: tema HP tetap; login berikutnya kembali mengikuti akun.
        expect(syncAccountTheme(guest, options)).toBe('light');
        expect(syncAccountTheme(staff('dark'), options)).toBe('dark');

        // Nilai asing dari server diabaikan.
        syncAccountTheme(guest, options);
        expect(syncAccountTheme(staff('ungu'), options)).toBe('dark');
        syncAccountTheme(guest, options);
    });
});
