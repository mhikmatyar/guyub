// Pesan laporan harian untuk grup WA (PRD F-15). Padanan sisi HP dari
// App\Services\WhatsAppMessageBuilder: template dan aturannya datang dari server.

/**
 * Isi template dengan nilai: "{total}" → "Rp 48.500". Placeholder diganti sekali jalan,
 * jadi nilai yang kebetulan berisi teks seperti "{total}" tidak ikut diganti lagi.
 * Placeholder yang tidak punya nilai dibiarkan apa adanya.
 */
export function fillTemplate(template, values) {
    return String(template ?? '').replace(/\{([^{}\s]*)\}/g, (match, name) => (Object.hasOwn(values, name) ? String(values[name]) : match));
}

/** Tautan yang membuka WhatsApp dengan pesan terisi; pengirim tinggal memilih grup. */
export function whatsAppShareUrl(message) {
    return `https://wa.me/?text=${encodeURIComponent(message)}`;
}
