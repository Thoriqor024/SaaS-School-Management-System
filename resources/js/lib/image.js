/**
 * Shrink a large photo in the browser before upload, so a phone picture fits
 * the server limit (PHP often caps uploads at 2 MB).
 * Files that are already small, or that are not raster images, come back as-is.
 */
const TARGET_BYTES = 1_500_000;
const MAX_SIDE = 1600;

const loadImage = (file) => {
    if ('createImageBitmap' in window) {
        return createImageBitmap(file);
    }

    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => {
            URL.revokeObjectURL(url);
            resolve(image);
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('Image could not be read'));
        };
        image.src = url;
    });
};

export async function compressImage(file, { maxBytes = TARGET_BYTES, maxSide = MAX_SIDE } = {}) {
    if (!file || !file.type?.startsWith('image/') || file.size <= maxBytes) return file;

    // Vector and icon files must keep their format.
    if (['image/svg+xml', 'image/x-icon', 'image/vnd.microsoft.icon'].includes(file.type)) return file;

    try {
        const source = await loadImage(file);
        const width = source.width || source.naturalWidth;
        const height = source.height || source.naturalHeight;
        if (!width || !height) return file;

        const scale = Math.min(1, maxSide / Math.max(width, height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));

        const context = canvas.getContext('2d');
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(source, 0, 0, canvas.width, canvas.height);

        const toBlob = (quality) => new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));

        let quality = 0.85;
        let blob = await toBlob(quality);
        while (blob && blob.size > maxBytes && quality > 0.4) {
            quality -= 0.1;
            blob = await toBlob(quality);
        }

        if (!blob || blob.size >= file.size) return file;

        const name = `${(file.name || 'photo').replace(/\.[^.]+$/, '')}.jpg`;

        return new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() });
    } catch {
        return file;
    }
}
