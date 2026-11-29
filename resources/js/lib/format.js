// Formatter tampilan sesuai docs/DESIGN.md §3.
// Uang selalu bilangan bulat rupiah; tanggal selalu zona waktu Asia/Jakarta.

const MINUS = '−';
const TIME_ZONE = 'Asia/Jakarta';
const DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const DAYS_SHORT = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
const MONTHS_LONG = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

function groupThousands(value) {
    return String(Math.abs(Math.trunc(value))).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/** 1250000 → "1.250.000" */
export function formatNumber(value) {
    const number = Number(value) || 0;

    return (number < 0 ? MINUS : '') + groupThousands(number);
}

/** 1250000 → "Rp 1.250.000" */
export function formatRupiah(value) {
    const number = Number(value) || 0;

    return (number < 0 ? MINUS : '') + 'Rp ' + groupThousands(number);
}

/** Saldo bertanda: 3000 → "+3.000", -1500 → "−1.500", 0 → "0" */
export function formatSignedBalance(value) {
    const number = Number(value) || 0;

    if (number === 0) {
        return '0';
    }

    return (number > 0 ? '+' : MINUS) + groupThousands(number);
}

/** Selisih bertanda dengan "Rp": -1000 → "−Rp 1.000", 500 → "+Rp 500", 0 → "Rp 0" */
export function formatSignedRupiah(value) {
    const number = Number(value) || 0;

    return (number > 0 ? '+' : number < 0 ? MINUS : '') + 'Rp ' + groupThousands(number);
}

/** Sapaan menurut jam di perangkat: "Selamat pagi" / "siang" / "sore" / "malam" */
export function greeting(date = new Date()) {
    const hour = date.getHours();

    return hour < 11 ? 'Selamat pagi' : hour < 15 ? 'Selamat siang' : hour < 18 ? 'Selamat sore' : 'Selamat malam';
}

function pad(value) {
    return String(value).padStart(2, '0');
}

function withWeekday(year, month, day) {
    return { year, month, day, weekday: new Date(Date.UTC(year, month - 1, day)).getUTCDay() };
}

// Mengembalikan { year, month, day, weekday } pada zona waktu Asia/Jakarta.
// String "YYYY-MM-DD" dibaca sebagai tanggal kalender apa adanya (tanpa pergeseran zona waktu).
function dateParts(value) {
    if (typeof value === 'string') {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);

        if (match) {
            return withWeekday(Number(match[1]), Number(match[2]), Number(match[3]));
        }
    }

    const date = value instanceof Date ? value : new Date(value);

    if (Number.isNaN(date.getTime())) {
        return null;
    }

    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-CA', {
            timeZone: TIME_ZONE,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        })
            .formatToParts(date)
            .map((part) => [part.type, part.value]),
    );

    return withWeekday(Number(parts.year), Number(parts.month), Number(parts.day));
}

/** "2026-10-05" → "Senin, 5 Okt 2026" (UI) */
export function formatDateLong(value) {
    const parts = dateParts(value);

    return parts ? `${DAYS[parts.weekday]}, ${parts.day} ${MONTHS[parts.month - 1]} ${parts.year}` : '';
}

/** "2026-10-06" → "Selasa, 6 Okt" (judul layar HP; tahunnya sudah jelas dari konteks) */
export function formatDayMonth(value) {
    const parts = dateParts(value);

    return parts ? `${DAYS[parts.weekday]}, ${parts.day} ${MONTHS[parts.month - 1]}` : '';
}

/** "2026-10-06" → "Selasa · 6 Okt" atau, dengan tahun, "Selasa · 6 Okt · 2026" (eyebrow) */
export function formatDateDots(value, withYear = false) {
    const parts = dateParts(value);

    if (!parts) {
        return '';
    }

    return [DAYS[parts.weekday], `${parts.day} ${MONTHS[parts.month - 1]}`, ...(withYear ? [String(parts.year)] : [])].join(' · ');
}

/** "2026-10-05" → "Sen, 5 Okt" (baris daftar transaksi) */
export function formatDayShort(value) {
    const parts = dateParts(value);

    return parts ? `${DAYS_SHORT[parts.weekday]}, ${parts.day} ${MONTHS[parts.month - 1]}` : '';
}

/** "2026-10-05" → "5 Okt" (keterangan singkat di daftar) */
export function formatDayMonthShort(value) {
    const parts = dateParts(value);

    return parts ? `${parts.day} ${MONTHS[parts.month - 1]}` : '';
}

/** "2026-10" → "Oktober 2026" */
export function formatMonthLong(value) {
    const match = /^(\d{4})-(\d{2})/.exec(String(value ?? ''));

    return match && MONTHS_LONG[Number(match[2]) - 1] ? `${MONTHS_LONG[Number(match[2]) - 1]} ${match[1]}` : '';
}

/** "2026-10-05" → "05 Okt" (tabel laporan) */
export function formatDateShort(value) {
    const parts = dateParts(value);

    return parts ? `${pad(parts.day)} ${MONTHS[parts.month - 1]}` : '';
}

/** "2026-11-29" → "MIN, 29 NOV 26" (eyebrow ringkas layar HP, kapital semua) */
export function formatEyebrowDate(value) {
    const parts = dateParts(value);

    return parts ? `${DAYS[parts.weekday].slice(0, 3).toUpperCase()}, ${parts.day} ${MONTHS[parts.month - 1].toUpperCase()} ${String(parts.year).slice(-2)}` : '';
}

/** "2026-10-05" → "05/10/2026" (input & teks umum) */
export function formatDate(value) {
    const parts = dateParts(value);

    return parts ? `${pad(parts.day)}/${pad(parts.month)}/${parts.year}` : '';
}
