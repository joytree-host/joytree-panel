export const BANNER_WIDTH = 1280;
export const BANNER_HEIGHT = 360;
const MAX_BYTES = 900 * 1024; // the panel accepts 1 MB

/**
 * Crops an image to the banner shape (centre, "cover") and re-encodes it as a JPEG small enough for the upload limit,
 * so people can pick any photo without worrying about size.
 */
export default (file: File): Promise<Blob> =>
    new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('That file is not an image the browser can read.'));
        };
        img.onload = () => {
            URL.revokeObjectURL(url);
            const canvas = document.createElement('canvas');
            canvas.width = BANNER_WIDTH;
            canvas.height = BANNER_HEIGHT;
            const ctx = canvas.getContext('2d');
            if (!ctx) return reject(new Error('Your browser cannot process images.'));

            const scale = Math.max(BANNER_WIDTH / img.width, BANNER_HEIGHT / img.height);
            const w = img.width * scale;
            const h = img.height * scale;
            ctx.fillStyle = '#0d1117';
            ctx.fillRect(0, 0, BANNER_WIDTH, BANNER_HEIGHT);
            ctx.drawImage(img, (BANNER_WIDTH - w) / 2, (BANNER_HEIGHT - h) / 2, w, h);

            const attempt = (quality: number): void => {
                canvas.toBlob(
                    (blob) => {
                        if (!blob) {
                            reject(new Error('Could not process the image.'));
                        } else if (blob.size > MAX_BYTES && quality > 0.4) {
                            attempt(quality - 0.15);
                        } else {
                            resolve(blob);
                        }
                    },
                    'image/jpeg',
                    quality
                );
            };
            attempt(0.88);
        };
        img.src = url;
    });
