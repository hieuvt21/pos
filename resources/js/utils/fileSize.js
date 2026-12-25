/** Dung lượng dễ đọc: 25481216 → "24,3 MB", 840000 → "820 KB" (server: UploadStores::sizeText). */
export function fileSize(bytes) {
    const mb = bytes / 1024 / 1024;
    if (mb >= 1) return `${mb.toLocaleString('vi-VN', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} MB`;
    return `${bytes > 0 ? Math.max(1, Math.round(bytes / 1024)) : 0} KB`;
}
