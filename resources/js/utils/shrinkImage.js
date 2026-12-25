/**
 * Thu nhỏ ảnh ngay trên máy trước khi gửi lên (ảnh điện thoại chụp 4–10 MB: 4G gửi rất lâu và nặng hosting).
 * Trả về File JPEG cạnh dài tối đa `max` px, không quá `limit` byte. Giảm chất lượng trước để giữ chi tiết, hết mức mới giảm kích thước.
 * Dùng JPEG vì Safari không xuất được WebP từ canvas. Vẽ lại qua canvas nên vị trí GPS trong ảnh cũng bị bỏ.
 * Ảnh trình duyệt không đọc được (vd HEIC trên máy tính) thì ném lỗi tiếng Việt.
 */
const QUALITIES = [0.8, 0.7, 0.6, 0.5]; // thấp hơn 0.5 thì chữ trong ảnh nhòe, thu nhỏ kích thước lại rõ hơn
const LOWEST = QUALITIES[QUALITIES.length - 1];
const MIN_EDGE = 320; // tới cỡ này thì ảnh nào cũng đủ nhẹ: vòng lặp luôn dừng và luôn có ảnh

export async function shrinkImage(file, { max = 1280, limit = 250_000 } = {}) {
    const image = await load(file);
    const canvas = document.createElement('canvas');
    try {
        let edge = Math.min(max, Math.max(image.width, image.height));
        for (;;) {
            draw(image, canvas, edge);
            for (const quality of QUALITIES) {
                const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
                if (!blob) throw new Error(`Không thu nhỏ được ảnh «${file.name}». Hãy đóng bớt ứng dụng rồi thử lại.`);
                if (blob.size <= limit || (edge <= MIN_EDGE && quality === LOWEST)) {
                    return new File([blob], `${file.name.replace(/\.[^.]*$/, '') || 'anh'}.jpg`, { type: 'image/jpeg' });
                }
            }
            edge = Math.max(MIN_EDGE, Math.round(edge * 0.85));
        }
    } finally {
        canvas.width = canvas.height = 0; // iPhone giới hạn bộ nhớ canvas: trả lại ngay, không đợi dọn rác
        image.close();
    }
}

function draw(image, canvas, edge) {
    const scale = edge / Math.max(image.width, image.height);
    canvas.width = Math.max(1, Math.round(image.width * scale));
    canvas.height = Math.max(1, Math.round(image.height * scale));
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff'; // ảnh PNG trong suốt: nền trắng thay vì đen
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.imageSmoothingQuality = 'high'; // mặc định "low" làm chữ nhỏ bị răng cưa khi thu nhiều lần
    ctx.drawImage(image.source, 0, 0, canvas.width, canvas.height);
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
