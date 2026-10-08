import { describe, expect, it, vi } from 'vitest';
import { CONNECTION_MESSAGE, showConnectionNotice, watchConnection } from './connectionNotice';

// Dokumen tiruan secukupnya: body, pembuatan elemen, dan pencarian berdasarkan id.
function fakeDocument() {
    const nodes = [];
    const body = { appendChild: (node) => nodes.push(node) };

    return {
        body,
        nodes,
        createElement: () => {
            const node = { attributes: {}, dataset: {}, className: '', textContent: '' };
            node.setAttribute = (name, value) => (node.attributes[name] = value);
            node.remove = () => nodes.splice(nodes.indexOf(node), 1);

            return node;
        },
        getElementById: (id) => nodes.find((node) => node.id === id) ?? null,
    };
}

describe('pemberitahuan tidak tersambung (UI-06)', () => {
    it('memakai kalimat biasa tanpa istilah teknis', () => {
        expect(CONNECTION_MESSAGE).toBe('Tidak tersambung. Periksa sinyal, lalu coba lagi.');
        expect(CONNECTION_MESSAGE).not.toMatch(/error|server|network|sync|gagal memuat/i);
    });

    it('menampilkan satu pemberitahuan dan menghilangkannya sendiri', () => {
        vi.useFakeTimers();
        const doc = fakeDocument();

        const notice = showConnectionNotice(undefined, { doc, duration: 1000 });
        expect(notice.textContent).toBe(CONNECTION_MESSAGE);
        expect(notice.attributes.role).toBe('alert');

        // Galat kedua tidak menumpuk pemberitahuan baru.
        showConnectionNotice(undefined, { doc, duration: 1000 });
        expect(doc.nodes).toHaveLength(1);

        vi.advanceTimersByTime(1000);
        expect(doc.nodes).toHaveLength(0);
        vi.useRealTimers();
    });

    it('tidak melakukan apa pun tanpa dokumen', () => {
        expect(showConnectionNotice(undefined, { doc: null })).toBeNull();
    });

    it('menangkap galat jaringan Inertia dan mencegah galat senyap', () => {
        const handlers = {};
        const router = { on: (name, handler) => (handlers[name] = handler) };
        const event = { preventDefault: vi.fn() };

        watchConnection(router);
        expect(Object.keys(handlers)).toEqual(['networkError']);

        handlers.networkError(event);
        expect(event.preventDefault).toHaveBeenCalledTimes(1);
    });
});
