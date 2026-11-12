// Isi stiker QR rumah (T-69, dibuat server di App\Support\HouseQr):
//   https://<domain>/<perumahan>/ronda/input?rumah=165&p=1
// Yang dibaca hanya `rumah` (kode rumah) dan `p` (id perumahan). Domain dan alamat perumahan diabaikan,
// jadi stiker tetap berlaku bila alamat/domain berganti.

/**
 * @returns {{ code: string } | { error: 'unknown' | 'foreign' }}
 *   unknown = bukan stiker Guyub; foreign = stiker perumahan lain.
 */
export function parseHouseQr(text, tenantId) {
    let url;

    try {
        url = new URL(String(text ?? '').trim());
    } catch {
        return { error: 'unknown' };
    }

    const code = (url.searchParams.get('rumah') ?? '').trim().toUpperCase();

    if (code === '' || !/\/ronda\/input\/?$/.test(url.pathname)) {
        return { error: 'unknown' };
    }

    const owner = url.searchParams.get('p');

    if (owner !== null && tenantId !== null && tenantId !== undefined && owner !== String(tenantId)) {
        return { error: 'foreign' };
    }

    return { code };
}

/** Cari rumah berdasarkan kode di daftar blok layar input (tanpa membedakan huruf besar). */
export function findHouseByCode(blocks, code) {
    const wanted = String(code ?? '').toUpperCase();

    for (const block of blocks) {
        const house = block.houses.find((item) => String(item.code).toUpperCase() === wanted);

        if (house) {
            return house;
        }
    }

    return null;
}
