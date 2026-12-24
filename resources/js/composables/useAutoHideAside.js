import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useUiSettings } from '@/composables/useUiSettings';

/**
 * Thanh bên ở chế độ tự ẩn: `open` = đang mở rộng.
 * - Chuột: rê vào thì mở, rời ra thì thu lại (kể cả vừa bấm một mục và mục đó còn giữ focus).
 * - Cảm ứng: chạm biểu tượng thì vào thẳng trang, thanh vẫn thu gọn; chạm logo (hoặc khoảng trống trên thanh) thì mở
 *   để xem tên mục và nút ghim; chạm ra ngoài hoặc đổi trang thì thu lại.
 * - Bàn phím: Tab vào thì mở, Tab ra thì thu lại.
 * Không dùng :hover / :focus-within trong CSS: focus còn lại sau khi bấm làm thanh không thu,
 * và máy cảm ứng giữ :hover cho tới khi chạm chỗ khác.
 */
export function useAutoHideAside(aside) {
    const page = usePage();
    const { settings } = useUiSettings();
    const open = ref(false);
    let hovering = false;
    let touch = false; // lần chạm / bấm gần nhất là cảm ứng

    const inside = (el) => !!el && !!aside.value?.contains(el);

    const on = {
        pointerenter: (e) => {
            if (e.pointerType === 'touch') return;
            hovering = true;
            open.value = true;
        },
        pointerleave: (e) => {
            if (e.pointerType === 'touch') return;
            hovering = false;
            open.value = false;
        },
        focusin: (e) => {
            if (e.target.matches(':focus-visible')) open.value = true;
        },
        focusout: (e) => {
            if (!hovering && !touch && !inside(e.relatedTarget)) open.value = false;
        },
        // Capture: chặn trước khi thẻ Link của logo chuyển trang
        clickCapture: (e) => {
            if (!touch || open.value || settings.sidebarMode !== 'hover' || e.target.closest('.app-link')) return;
            e.preventDefault();
            e.stopPropagation();
            open.value = true;
        },
    };

    const onPointerDown = (e) => {
        touch = e.pointerType === 'touch';
        if (touch && !inside(e.target)) open.value = false;
    };
    onMounted(() => document.addEventListener('pointerdown', onPointerDown, true));
    onBeforeUnmount(() => document.removeEventListener('pointerdown', onPointerDown, true));

    watch(
        () => page.url,
        () => {
            if (!hovering) open.value = false;
        },
    );

    return { open, on };
}
