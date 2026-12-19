/**
 * Các số trang hiện trên thanh phân trang, luôn có trang đầu và trang cuối; '…' là chỗ bỏ bớt.
 * `slots` = số ô tối đa (kể cả '…'): 7 cho máy tính, 5 cho điện thoại.
 *   pageList(1, 20) -> [1, 2, 3, 4, 5, '…', 20]     pageList(1, 20, 5) -> [1, 2, 3, '…', 20]
 *   pageList(9, 20) -> [1, '…', 8, 9, 10, '…', 20]  pageList(9, 20, 5) -> [1, '…', 9, '…', 20]
 */
export function pageList(current, last, slots = 7) {
    const range = (from, to) => Array.from({ length: to - from + 1 }, (_, i) => from + i);
    if (last <= slots) return range(1, last);

    const edge = slots - 2; // số trang liền nhau khi đang ở gần đầu / gần cuối
    if (current < edge) return [...range(1, edge), '…', last];
    if (current > last - edge + 1) return [1, '…', ...range(last - edge + 1, last)];

    const side = (slots - 5) / 2;
    return [1, '…', ...range(current - side, current + side), '…', last];
}
