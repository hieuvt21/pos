import { computed, ref } from 'vue';
import { useMedia } from '@/composables/useMedia';

const shared = {}; // các danh sách cùng tên (vd. 3 tab của Danh mục & đơn vị) đổi cùng lúc

/**
 * Kiểu hiển thị của trang danh sách: 'table' (danh sách) hoặc 'card' (thẻ), nhớ riêng từng trang trên máy đang dùng.
 * - Điện thoại (< 768px): luôn là thẻ, không có nút chọn.
 * - Máy tính bảng dọc (768–1023px): chưa chọn thì là thẻ. Từ 1024px: chưa chọn thì là danh sách.
 *   const { view, canSwitch, showTable } = useListView('customers');
 *   <ViewSwitch v-if="canSwitch" v-model="view" />  ...  <DataTable v-if="showTable" />
 */
export function useListView(name) {
    const key = `pos.${name}.view`;
    const load = () => {
        try {
            const v = localStorage.getItem(key);
            return v === 'card' || v === 'table' ? v : null;
        } catch {
            return null;
        }
    };

    const canSwitch = useMedia('(min-width: 768px)');
    const wide = useMedia('(min-width: 1024px)');
    const chosen = (shared[name] ??= ref(load()));

    const view = computed({
        get: () => chosen.value ?? (wide.value ? 'table' : 'card'),
        set: (v) => {
            chosen.value = v;
            try {
                localStorage.setItem(key, v);
            } catch {
                // trình duyệt chặn lưu trữ: bỏ qua
            }
        },
    });
    const showTable = computed(() => canSwitch.value && view.value === 'table');

    return { view, canSwitch, showTable };
}
