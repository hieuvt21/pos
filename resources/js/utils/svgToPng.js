/*
 * Đổi logo SVG thành ảnh PNG vuông ngay trên trình duyệt, trước khi tải lên.
 * Máy chủ không bao giờ nhận SVG (SVG có thể chứa mã độc) và biểu tượng trên iPhone cũng phải là PNG.
 * An toàn: DOMParser chỉ đọc chữ, còn thẻ <img> không chạy script và không tải gì từ bên ngoài trong SVG.
 */
const NS = 'http://www.w3.org/2000/svg';
const MAX_BYTES = 2 * 1024 * 1024; // khớp giới hạn ảnh ở máy chủ
const UNITS = { px: 1, pt: 96 / 72, pc: 16, mm: 96 / 25.4, cm: 96 / 2.54, in: 96 };

export const isSvg = (file) => file?.type === 'image/svg+xml' || /\.svg$/i.test(file?.name ?? '');

/** Độ dài tính ra px; '100%', 'auto', em... trả về 0 (không biết). */
function toPx(value) {
    const m = /^\s*([\d.]+(?:e[+-]?\d+)?)\s*(px|pt|pc|mm|cm|in)?\s*$/i.exec(value ?? '');
    return m ? parseFloat(m[1]) * UNITS[(m[2] ?? 'px').toLowerCase()] : 0;
}

function parse(text) {
    const read = (xml) => new DOMParser().parseFromString(xml, 'image/svg+xml');
    let doc = read(text);
    // SVG chép từ trang web thường thiếu xmlns: thêm vào, không thì trình duyệt không vẽ
    if (doc.documentElement.localName === 'svg' && doc.documentElement.namespaceURI !== NS) {
        doc = read(text.replace(/<svg(?=[\s>])/i, `<svg xmlns="${NS}"`));
    }
    const svg = doc.documentElement;
    if (svg.localName !== 'svg' || svg.namespaceURI !== NS || doc.querySelector('parsererror')) {
        throw new Error('Không đọc được file SVG này. Hãy xuất lại file hoặc dùng ảnh PNG.');
    }
    return svg;
}

function load(src) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => reject(new Error('Không vẽ được file SVG này. Hãy xuất lại file hoặc dùng ảnh PNG.'));
        img.src = src;
    });
}

/** Vẽ SVG vào giữa khung vuông, không cắt. Logo không vuông chừa lề 8% cho khỏi sát mép. `background` null = nền trong suốt. */
async function draw(svg, ratio, size, background) {
    const square = Math.abs(ratio - 1) < 0.01;
    const box = square ? size : size * 0.84;
    const w = Math.max(1, Math.round(ratio >= 1 ? box : box * ratio));
    const h = Math.max(1, Math.round(ratio >= 1 ? box / ratio : box));

    svg.setAttribute('width', w);
    svg.setAttribute('height', h);
    const xml = new XMLSerializer().serializeToString(svg);
    const img = await load(`data:image/svg+xml;charset=utf-8,${encodeURIComponent(xml)}`);

    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const ctx = canvas.getContext('2d');
    if (background) {
        ctx.fillStyle = background;
        ctx.fillRect(0, 0, size, size);
    }
    ctx.drawImage(img, Math.round((size - w) / 2), Math.round((size - h) / 2), w, h);

    return new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
}

/**
 * @param {File} file file .svg người dùng chọn
 * @param {number} size cạnh ảnh PNG (px)
 * @param {?string} background màu nền; null = trong suốt (biểu tượng nhỏ trên thông báo)
 * @returns {Promise<File>} ảnh PNG vuông; lỗi thì ném Error có lời nhắn tiếng Việt
 */
export async function svgToPng(file, size = 1024, background = '#ffffff') {
    if (file.size > MAX_BYTES) throw new Error('File SVG tối đa 2 MB.');

    const svg = parse(await file.text());
    const viewBox = (svg.getAttribute('viewBox') ?? '').trim().split(/[\s,]+/).map(Number);
    let [, , w, h] = viewBox;
    if (!(viewBox.length === 4 && w > 0 && h > 0)) {
        w = toPx(svg.getAttribute('width'));
        h = toPx(svg.getAttribute('height'));
        if (!(w > 0 && h > 0)) throw new Error('File SVG không ghi kích thước. Hãy xuất lại file hoặc dùng ảnh PNG.');
        svg.setAttribute('viewBox', `0 0 ${w} ${h}`);
    }
    // width / height trong style đè lên thuộc tính, làm sai cỡ vẽ
    svg.style.removeProperty('width');
    svg.style.removeProperty('height');

    let blob = await draw(svg, w / h, size, background);
    if (blob && blob.size > MAX_BYTES) blob = await draw(svg, w / h, 512, background); // SVG nhiều chi tiết: 512px là đủ cho biểu tượng
    if (!blob) throw new Error('Không đổi được SVG sang ảnh. Hãy dùng ảnh PNG.');

    return new File([blob], `${file.name.replace(/\.svg$/i, '') || 'logo'}.png`, { type: 'image/png' });
}
