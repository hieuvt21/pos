import { usePage } from '@inertiajs/vue3';

/**
 * Công tắc tính năng theo loại cửa hàng (Thiết lập cửa hàng > Loại cửa hàng), khóa khai ở `features` của module.php:
 * packages (Combo & liệu trình), appointments (Lịch hẹn), commission (Hoa hồng nhân viên), assembled (Sản phẩm ghép), tasks (Giao việc).
 *   const { on } = useFeatures();  ->  v-if="on('commission')"
 * Phần đã có quyền riêng thì cứ dùng `can()` (quyền của tính năng đang tắt tự thành false); `on()` dùng cho phần còn lại.
 * Khóa lạ coi như bật, giống `Features::on()` ở server.
 */
export function useFeatures() {
    const page = usePage();
    const on = (key) => page.props.features?.[key] !== false;

    return { on };
}
