/**
 * Sản phẩm ghép ở phía trình duyệt: tính nhanh giá, linh kiện và số bộ ghép được theo lựa chọn đang chọn.
 * Dùng ở trang Sản phẩm ghép và màn Bán hàng; khi chốt, server tính lại theo cùng quy tắc (Catalog\Support\Assembly).
 * Công thức: { components: [linh kiện], groups: [{ id, name, multiple, required, options: [{ id, name, price, is_default, components }] }] }
 * Linh kiện: { product_id, name, unit, qty, on_hand (null = không quản lý tồn), cost_price? }. `picks` = danh sách id lựa chọn.
 */
const round = (n, digits) => Math.round((n + Number.EPSILON) * 10 ** digits) / 10 ** digits;

/** Nhóm nào cũng có dữ liệu, kèm các lựa chọn đang chọn. */
const picked = (assembly, picks) => assembly.groups.map((g) => ({ group: g, options: g.options.filter((o) => picks.includes(o.id)) }));

export const defaultPicks = (assembly) =>
    assembly.groups.flatMap((g) => {
        const on = g.options.filter((o) => o.is_default);
        return (g.multiple ? on : on.slice(0, 1)).map((o) => o.id);
    });

/** Bấm một lựa chọn: nhóm chọn một thì thay lựa chọn cũ (không bắt buộc: bấm lại để bỏ), nhóm chọn nhiều thì thêm / bớt. */
export function togglePick(picks, group, option) {
    const on = picks.includes(option.id);
    if (group.multiple) return on ? picks.filter((id) => id !== option.id) : [...picks, option.id];
    const others = picks.filter((id) => !group.options.some((o) => o.id === id));
    return on && !group.required ? others : [...others, option.id];
}

/** Nhóm bắt buộc đầu tiên chưa chọn, undefined = đủ. */
export const missingGroup = (assembly, picks) => picked(assembly, picks).find(({ group, options }) => group.required && !options.length)?.group;

/** Tiền cộng thêm của các lựa chọn. */
export const extraPrice = (assembly, picks) => round(picked(assembly, picks).reduce((s, { options }) => s + options.reduce((t, o) => t + (Number(o.price) || 0), 0), 0), 2);

/** Linh kiện của một bộ, trùng nhau thì cộng số lượng. */
export function partsOf(assembly, picks) {
    const map = new Map();
    [...assembly.components, ...picked(assembly, picks).flatMap(({ options }) => options.flatMap((o) => o.components ?? []))].forEach((c) => {
        const same = map.get(c.product_id);
        map.set(c.product_id, same ? { ...same, qty: round(same.qty + (Number(c.qty) || 0), 3) } : { ...c, qty: Number(c.qty) || 0 });
    });
    return [...map.values()];
}

/** Còn ghép được bao nhiêu bộ từ các linh kiện này; null = không linh kiện nào quản lý tồn. */
export function setsLeft(parts) {
    const limits = parts.filter((c) => c.on_hand !== null && c.on_hand !== undefined && c.qty > 0).map((c) => Math.floor(Math.max(0, c.on_hand) / c.qty + 1e-9));
    return limits.length ? Math.min(...limits) : null;
}

/** Giá vốn một bộ. */
export const partsCost = (parts) => round(parts.reduce((s, c) => s + (Number(c.cost_price) || 0) * c.qty, 0), 2);

/** "Loại cột: Inox · Phụ kiện: Khung đỡ, Mái che" */
export const picksText = (assembly, picks) =>
    picked(assembly, picks)
        .filter(({ options }) => options.length)
        .map(({ group, options }) => `${group.name}: ${options.map((o) => o.name).join(', ')}`)
        .join(' · ');

/** Cấu tạo gọn cho danh sách: "3 linh kiện · Loại cột (2) · Phụ kiện (3)", số trong ngoặc là số lựa chọn. */
export const recipeText = (assembly) =>
    [assembly.components.length ? `${assembly.components.length} linh kiện` : '', ...assembly.groups.map((g) => `${g.name} (${g.options.length})`)].filter(Boolean).join(' · ');

/** Giá có thay đổi theo lựa chọn không (hiện "Từ ..."). */
export const hasPriceRange = (assembly) => assembly.groups.some((g) => new Set([...(g.required ? [] : [0]), ...g.options.map((o) => Number(o.price) || 0)]).size > 1);

/** Mọi cấu hình ghép từ các nhóm chọn một (nhóm chọn nhiều không tính vì cộng thêm riêng). @returns {{ picks: number[], label: string }[]} */
export function configurations(assembly, limit = 200) {
    let rows = [{ picks: [], label: '' }];
    assembly.groups
        .filter((g) => !g.multiple && g.options.length)
        .forEach((g) => {
            const choices = [...g.options.map((o) => ({ id: o.id, name: o.name || '…' })), ...(g.required ? [] : [{ id: null, name: `Không ${g.name.toLowerCase()}` }])];
            rows = rows
                .flatMap((r) => choices.map((c) => ({ picks: c.id === null ? r.picks : [...r.picks, c.id], label: r.label ? `${r.label} · ${c.name}` : c.name })))
                .slice(0, limit);
        });
    return rows;
}
