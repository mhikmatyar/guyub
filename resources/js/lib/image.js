// Mengecilkan foto sebelum diunggah (mis. foto nota): foto kamera HP bisa 3–8 MB, sedangkan
// nota cukup terbaca di sisi terpanjang 1600px. Unggahan jadi cepat walau sinyal lemah.

/** Ukuran baru yang muat di dalam kotak `max` × `max` tanpa mengubah perbandingan; tidak pernah memperbesar. */
export function fitWithin(width, height, max) {
    const longest = Math.max(width, height);

    if (longest <= max) {
        return { width, height };
    }

    const scale = max / longest;

    return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
}

/**
 * Kecilkan foto menjadi JPEG. Mengembalikan file asli bila bukan gambar, bila browser tidak
 * sanggup memprosesnya, atau bila hasilnya malah lebih besar.
 */
export async function compressImage(file, { max = 1600, quality = 0.8 } = {}) {
    if (!(file instanceof File) || !file.type.startsWith('image/')) {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const { width, height } = fitWithin(bitmap.width, bitmap.height, max);
        const canvas = document.createElement('canvas');

        canvas.width = width;
        canvas.height = height;
        canvas.getContext('2d').drawImage(bitmap, 0, 0, width, height);
        bitmap.close?.();

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));

        if (!blob || blob.size >= file.size) {
            return file;
        }

        return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
    } catch {
        return file;
    }
}
