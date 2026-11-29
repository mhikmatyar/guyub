import { describe, expect, it } from 'vitest';
import { formatDate, formatDateDots, formatDateLong, formatDateShort, formatDayMonth, formatEyebrowDate, formatNumber, formatRupiah, formatDayMonthShort, formatDayShort, formatMonthLong, formatSignedBalance, formatSignedRupiah, greeting } from './format';

describe('formatRupiah (UI-01)', () => {
    it('memakai awalan Rp dan pemisah ribuan titik', () => {
        expect(formatRupiah(1250000)).toBe('Rp 1.250.000');
        expect(formatRupiah(0)).toBe('Rp 0');
        expect(formatRupiah(500)).toBe('Rp 500');
    });

    it('menerima string angka dan nilai kosong', () => {
        expect(formatRupiah('15000')).toBe('Rp 15.000');
        expect(formatRupiah(null)).toBe('Rp 0');
    });

    it('memakai minus asli untuk nilai negatif', () => {
        expect(formatRupiah(-1500)).toBe('−Rp 1.500');
    });
});

describe('formatNumber', () => {
    it('memisahkan ribuan', () => {
        expect(formatNumber(1250000)).toBe('1.250.000');
        expect(formatNumber(999)).toBe('999');
    });
});

describe('formatSignedBalance (UI-02)', () => {
    it('memberi tanda plus, minus asli, atau nol polos', () => {
        expect(formatSignedBalance(3000)).toBe('+3.000');
        expect(formatSignedBalance(-1500)).toBe('−1.500');
        expect(formatSignedBalance(0)).toBe('0');
    });

    it('tidak memakai tanda hubung biasa', () => {
        expect(formatSignedBalance(-1500)).not.toContain('-');
    });
});

describe('format tanggal (UI-03)', () => {
    it('memformat tanggal kalender', () => {
        expect(formatDateLong('2026-10-05')).toBe('Senin, 5 Okt 2026');
        expect(formatDateShort('2026-10-05')).toBe('05 Okt');
        expect(formatDate('2026-10-05')).toBe('05/10/2026');
    });

    it('memakai zona waktu Asia/Jakarta untuk waktu lengkap', () => {
        // 18.30 UTC tanggal 5 = 01.30 WIB tanggal 6
        expect(formatDate('2026-10-05T18:30:00Z')).toBe('06/10/2026');
        expect(formatDateLong(new Date('2026-10-05T18:30:00Z'))).toBe('Selasa, 6 Okt 2026');
    });

    it('mengembalikan string kosong untuk tanggal tidak valid', () => {
        expect(formatDate('bukan tanggal')).toBe('');
    });
});

describe('tanggal layar HP v2', () => {
    it('formatDayMonth: hari dan tanggal tanpa tahun', () => {
        expect(formatDayMonth('2026-10-06')).toBe('Selasa, 6 Okt');
        expect(formatDayMonth('')).toBe('');
    });

    it('formatEyebrowDate: singkat dan kapital, tahun dua digit', () => {
        expect(formatEyebrowDate('2026-11-29')).toBe('MIN, 29 NOV 26');
        expect(formatEyebrowDate('')).toBe('');
    });

    it('formatDateDots: bentuk eyebrow, dengan atau tanpa tahun', () => {
        expect(formatDateDots('2026-10-06')).toBe('Selasa · 6 Okt');
        expect(formatDateDots('2026-10-06', true)).toBe('Selasa · 6 Okt · 2026');
        expect(formatDateDots('')).toBe('');
    });
});

describe('formatSignedRupiah', () => {
    it('menandai selisih kurang, lebih, dan nol', () => {
        expect(formatSignedRupiah(-1000)).toBe('−Rp 1.000');
        expect(formatSignedRupiah(500)).toBe('+Rp 500');
        expect(formatSignedRupiah(0)).toBe('Rp 0');
    });
});

describe('greeting', () => {
    it('mengikuti jam di perangkat', () => {
        expect(greeting(new Date(2026, 9, 13, 6, 0))).toBe('Selamat pagi');
        expect(greeting(new Date(2026, 9, 13, 12, 0))).toBe('Selamat siang');
        expect(greeting(new Date(2026, 9, 13, 16, 0))).toBe('Selamat sore');
        expect(greeting(new Date(2026, 9, 13, 23, 50))).toBe('Selamat malam');
        expect(greeting(new Date(2026, 9, 13, 2, 0))).toBe('Selamat pagi');
    });
});

describe('formatDayShort dan formatMonthLong', () => {
    it('menyingkat hari untuk baris transaksi', () => {
        expect(formatDayShort('2026-10-05')).toBe('Sen, 5 Okt');
        expect(formatDayShort('2026-10-04')).toBe('Min, 4 Okt');
        expect(formatDayShort('bukan tanggal')).toBe('');
    });

    it('menulis bulan lengkap dari "YYYY-MM"', () => {
        expect(formatMonthLong('2026-10')).toBe('Oktober 2026');
        expect(formatMonthLong('2027-01')).toBe('Januari 2027');
        expect(formatMonthLong('2026-13')).toBe('');
        expect(formatMonthLong(null)).toBe('');
    });
});

describe('formatDayMonthShort', () => {
    it('menulis tanggal dan bulan saja', () => {
        expect(formatDayMonthShort('2026-10-05')).toBe('5 Okt');
        expect(formatDayMonthShort('2026-09-14')).toBe('14 Sep');
        expect(formatDayMonthShort('bukan tanggal')).toBe('');
    });
});
