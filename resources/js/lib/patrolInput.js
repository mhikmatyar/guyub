// Logika layar input jimpitan petugas (tanpa DOM, supaya bisa diuji).

/**
 * UUID v4 untuk tiap catatan. `crypto.randomUUID` hanya ada di alamat aman (https / localhost),
 * padahal HP bisa membuka aplikasi lewat alamat jaringan lokal; maka ada cadangannya.
 */
export function uuid() {
    const source = globalThis.crypto;

    if (typeof source?.randomUUID === 'function') {
        return source.randomUUID();
    }

    const bytes = new Uint8Array(16);

    if (typeof source?.getRandomValues === 'function') {
        source.getRandomValues(bytes);
    } else {
        for (let index = 0; index < 16; index += 1) {
            bytes[index] = Math.floor(Math.random() * 256);
        }
    }

    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/** Rumah yang berpenghuni malam ini (yang wajib dicek). */
export function activeHouses(blocks) {
    return blocks.flatMap((block) => block.houses).filter((house) => house.occupant !== null);
}

/** { done, total }: rumah berpenghuni yang sudah dicatat (termasuk yang dicatat 0) dari semua rumah berpenghuni. */
export function progress(blocks) {
    const houses = activeHouses(blocks);

    return {
        done: houses.filter((house) => house.amount !== null && house.amount !== undefined).length,
        total: houses.length,
    };
}

/** Total rupiah yang sudah dicatat malam ini. */
export function recordedTotal(blocks) {
    return activeHouses(blocks).reduce((sum, house) => sum + (house.amount ?? 0), 0);
}

/**
 * Keypad "Lainnya": tambahkan angka ("7") atau "000" ke nilai yang sedang diketik.
 * Nilai dijaga tetap bilangan bulat dan tidak melewati batas.
 */
export function keypadAppend(current, key, max) {
    const next = Number(`${current === 0 ? '' : current}${key}`);

    return Number.isSafeInteger(next) && next <= max ? next : current;
}

/** Keypad "Lainnya": hapus satu angka terakhir. */
export function keypadBackspace(current) {
    return Math.floor(current / 10);
}

const isRecorded = (house) => house.amount !== null && house.amount !== undefined;

/**
 * Cocokkan rumah dengan kata kunci petugas: nomor ("7" → 07, bukan 17), kode dengan atau
 * tanpa strip dan nol ("A7", "a-07", "A07"), atau potongan nama penghuni.
 */
export function matchesSearch(house, term) {
    const text = String(term ?? '').trim();

    if (text === '') {
        return true;
    }

    const compact = text.replace(/[\s-]/g, '').toUpperCase();
    // Kode "A-07" (blok-nomor) atau "165" (nomor saja, T-68).
    const code = house.code.toUpperCase();
    const [block, number] = code.includes('-') ? code.split('-') : ['', code];
    const shortNumber = number.replace(/^0+/, '');

    return (
        `${block}${number}`.startsWith(compact) ||
        `${block}${shortNumber}`.startsWith(compact) ||
        number.startsWith(compact) ||
        (shortNumber !== '' && shortNumber.startsWith(compact)) ||
        // Nomor saja: "07" diketik untuk rumah 7.
        (block === '' && compact.replace(/^0+/, '') !== '' && shortNumber === compact.replace(/^0+/, '')) ||
        // Nama baru dicocokkan mulai 3 huruf; kalau tidak, mengetik blok "A" akan memunculkan hampir semua nama.
        (text.length >= 3 && (house.occupant ?? '').toLowerCase().includes(text.toLowerCase()))
    );
}

/**
 * Blok dan rumah yang tampil untuk kata kunci dan filter tertentu.
 * filter: 'all' (semua, termasuk rumah tak dihuni) | 'todo' (belum dicek) | 'done' (sudah dicek).
 * Blok yang tidak punya rumah cocok ikut disembunyikan.
 */
export function visibleBlocks(blocks, term, filter) {
    return blocks
        .map((block) => ({
            ...block,
            houses: block.houses.filter((house) => {
                if (filter === 'todo' && (house.occupant === null || isRecorded(house))) {
                    return false;
                }

                if (filter === 'done' && (house.occupant === null || !isRecorded(house))) {
                    return false;
                }

                return matchesSearch(house, term);
            }),
        }))
        .filter((block) => block.houses.length > 0);
}

/**
 * Ringkasan untuk serah terima: total rupiah, jumlah rumah yang setor, yang wadahnya kosong (0),
 * dan yang belum dicek, dari semua rumah berpenghuni.
 */
export function summary(blocks) {
    const houses = activeHouses(blocks);
    const recorded = houses.filter(isRecorded);

    return {
        total: recorded.reduce((sum, house) => sum + house.amount, 0),
        paid: recorded.filter((house) => house.amount > 0).length,
        empty: recorded.filter((house) => house.amount === 0).length,
        unchecked: houses.length - recorded.length,
        houses: houses.length,
    };
}
