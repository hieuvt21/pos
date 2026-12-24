/**
 * Thu nhỏ ảnh ngay trên máy trước khi gửi lên (ảnh điện thoại chụp 4–10 MB, 4G gửi rất lâu và vượt giới hạn của máy chủ).
 * Trả về File JPEG cạnh dài tối đa `max` px, không quá `limit` byte. Vẽ lại qua canvas nên vị trí GPS trong ảnh cũng bị bỏ.
 * Ảnh trình duyệt không đọc được (vd HEIC trên máy tính) thì ném lỗi tiếng Việt.
 */
export async function shrinkImage(file, { max = 1600, limit = 1_300_000 } = {}) {
    const image = await load(file);
    let scale = Math.min(1, max / Math.max(image.width, image.height));

    for (let i = 0; i < 6; i++) {
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.width * scale));
        canvas.height = Math.max(1, Math.round(image.height * scale));
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff'; // ảnh PNG trong suốt: nền trắng thay vì đen
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(image.source, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.82));
        if (blob && blob.size <= limit) {
            image.close();
            return new File([blob], `${file.name.replace(/\.[^.]*$/, '') || 'anh'}.jpg`, { type: 'image/jpeg' });
        }
        scale *= 0.8;
    }
    image.close();
    throw new Error(`Không thu nhỏ được ảnh «${file.name}».`);
}

async function load(file) {
    // Ưu tiên createImageBitmap (nhanh, tự xoay theo hướng chụp); trình duyệt cũ thì dùng thẻ img
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        return { source: bitmap, width: bitmap.width, height: bitmap.height, close: () => bitmap.close?.() };
    } catch {
        const url = URL.createObjectURL(file);
        const img = new Image();
        const ok = await new Promise((resolve) => {
            img.onload = () => resolve(true);
            img.onerror = () => resolve(false);
            img.src = url;
        });
        URL.revokeObjectURL(url);
        if (!ok || !img.naturalWidth) throw new Error(`Không đọc được ảnh «${file.name}». Hãy chọn ảnh JPG hoặc PNG.`);
        return { source: img, width: img.naturalWidth, height: img.naturalHeight, close: () => {} };
    }
}
