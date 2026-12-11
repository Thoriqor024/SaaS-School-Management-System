/**
 * Resize and re-encode a photo in the browser before upload so the server does not need GD/Imagick.
 * Falls back to the original file when the browser cannot decode it.
 */
export async function compressImage(file, { maxSize = 1600, quality = 0.82 } = {}) {
    if (!file || !file.type?.startsWith('image/')) return file;
    if (typeof document === 'undefined' || typeof createImageBitmap !== 'function') return file;

    const bitmap = await createImageBitmap(file).catch(() => null);
    if (!bitmap) return file;

    const scale = Math.min(1, maxSize / Math.max(bitmap.width, bitmap.height));

    if (scale === 1 && file.size <= 900 * 1024) {
        bitmap.close?.();
        return file;
    }

    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(bitmap.width * scale));
    canvas.height = Math.max(1, Math.round(bitmap.height * scale));

    const context = canvas.getContext('2d');
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));

    if (!blob) return file;

    const name = file.name.replace(/\.[^.]+$/, '') || 'photo';

    return new File([blob], `${name}.jpg`, { type: 'image/jpeg' });
}
