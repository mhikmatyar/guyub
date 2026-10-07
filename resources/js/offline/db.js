import Dexie from 'dexie';

// Penyimpanan di HP untuk layar petugas (ARCHITECTURE §6).
//
// records: satu baris per rumah per sesi ronda.
//   key        "<slug>:<sessionId>:<houseId>"
//   scope      "<slug>:<sessionId>" (untuk mengambil semua catatan satu sesi)
//   synced     0 = belum dipastikan server (masih antre), 1 = sudah
//   client_uuid, house_id, amount, updated_at (ISO) = isi kiriman ke server
//   stored_at  kapan terakhir disentuh di HP ini (ms), untuk membersihkan catatan lama
export const db = new Dexie('guyub-ronda');

db.version(1).stores({
    records: 'key, scope, slug, [slug+synced], stored_at',
});

// submissions: permintaan "serahkan laporan" per sesi (PRD F-05), supaya bisa dilakukan tanpa sinyal.
//   key     "<slug>:<sessionId>"
//   synced  0 = belum sampai ke server, 1 = sudah
db.version(2).stores({
    records: 'key, scope, slug, [slug+synced], stored_at',
    submissions: 'key, slug, [slug+synced], stored_at',
});

export function scopeKey(slug, sessionId) {
    return `${slug}:${sessionId}`;
}

export function recordKey(slug, sessionId, houseId) {
    return `${slug}:${sessionId}:${houseId}`;
}
