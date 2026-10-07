import { describe, expect, it } from 'vitest';
import { fillTemplate, whatsAppShareUrl } from './whatsapp';

describe('fillTemplate (F15-01)', () => {
    it('mengganti semua placeholder yang punya nilai', () => {
        expect(fillTemplate('Total {total} dari {rumah_setor} rumah. {total}', { total: 'Rp 48.500', rumah_setor: '71' })).toBe(
            'Total Rp 48.500 dari 71 rumah. Rp 48.500',
        );
    });

    it('membiarkan placeholder tanpa nilai dan tidak mengganti ulang isi nilai', () => {
        expect(fillTemplate('{petugas} | {tidak_ada}', { petugas: '{total}', total: 'Rp 1' })).toBe('{total} | {tidak_ada}');
    });

    it('aman untuk template kosong', () => {
        expect(fillTemplate(null, {})).toBe('');
    });
});

describe('whatsAppShareUrl (F15-03, F15-06)', () => {
    it('membuka wa.me dengan pesan ter-encode, termasuk &, #, dan baris baru', () => {
        const url = whatsAppShareUrl('Kelompok Budi & Ani #1\nTotal: *Rp 48.500*');

        expect(url).toBe('https://wa.me/?text=Kelompok%20Budi%20%26%20Ani%20%231%0ATotal%3A%20*Rp%2048.500*');
        expect(decodeURIComponent(url.split('text=')[1])).toBe('Kelompok Budi & Ani #1\nTotal: *Rp 48.500*');
    });
});
