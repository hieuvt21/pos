<?php

namespace App\Modules\Sales\Support;

use App\Models\User;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\PaymentMethods;

/**
 * Cài đặt trang Bán hàng (Bán hàng → Cài đặt bán hàng), dùng chung cho cả cửa hàng, lưu JSON ở khóa `sales_settings`.
 * Mẫu giao diện và tự in hóa đơn: từng máy đổi riêng được (nhớ ở trình duyệt), giá trị ở đây là mặc định.
 */
final class SalesSettings
{
    private const KEY = 'sales_settings';

    /** Danh mục đang mở khi vào trang (khớp tham số `type` của pos.lookup). */
    public const TABS = ['all' => 'Tất cả', 'product' => 'Sản phẩm', 'service' => 'Dịch vụ', 'combo' => 'Combo', 'course' => 'Liệu trình'];

    /** Thứ tự hàng ở mục Tất cả khi chưa gõ tìm kiếm. */
    public const SORTS = ['recent' => 'Vừa bán gần đây', 'best' => 'Bán chạy 30 ngày qua', 'name' => 'Tên A-Z'];

    /** Mẫu giao diện: thẻ ảnh, danh sách gọn, ba cột, quét mã (hình và mô tả ở Partials/LayoutPicker.vue). */
    public const LAYOUTS = ['cards', 'list', 'columns', 'scan'];

    /** Danh mục chọn được: bỏ Combo, Liệu trình khi cửa hàng tắt tính năng đó. @return array<string, string> */
    public static function tabs(): array
    {
        return Features::on('packages') ? self::TABS : array_diff_key(self::TABS, ['combo' => 1, 'course' => 1]);
    }

    /**
     * Cài đặt đã chuẩn hóa: giá trị lạ (hoặc danh mục của tính năng đang tắt) về mặc định.
     *
     * @return array{default_tab: string, show_out_of_stock: bool, layout: string, sort: string, payment_method: string, auto_print: bool, beep: bool, edit_price: bool, assign_staff: bool}
     */
    public static function get(): array
    {
        $s = Setting::json(self::KEY, []);
        $pick = fn (string $key, array $allowed, string $default) => in_array($s[$key] ?? null, $allowed, true) ? $s[$key] : $default;

        return [
            'default_tab' => $pick('default_tab', array_keys(self::tabs()), 'all'),
            'show_out_of_stock' => (bool) ($s['show_out_of_stock'] ?? true),
            'layout' => $pick('layout', self::LAYOUTS, 'cards'),
            'sort' => $pick('sort', array_keys(self::SORTS), 'recent'),
            'payment_method' => $pick('payment_method', PaymentMethods::keys(), PaymentMethods::CASH),
            'auto_print' => (bool) ($s['auto_print'] ?? false),
            'beep' => (bool) ($s['beep'] ?? true),
            'edit_price' => (bool) ($s['edit_price'] ?? false),
            // Chỉ định nhân viên thực hiện: chỉ có tác dụng khi cửa hàng bật Giao việc (xem SaleAssignment)
            'assign_staff' => ($s['assign_staff'] ?? false) && SaleAssignment::available(),
        ];
    }

    /** Người này được sửa giá trong giỏ hàng: cửa hàng bật "Cho phép sửa giá khi bán" và có quyền giảm giá. */
    public static function canEditPrice(User $user): bool
    {
        return self::get()['edit_price'] && $user->can('sales.discount');
    }

    /** @param  array<string, mixed>  $data */
    public static function put(array $data): void
    {
        // Đang tắt Giao việc thì `get` trả assign_staff = false: giữ lựa chọn đã lưu để bật lại Giao việc là dùng tiếp
        $keep = ['assign_staff' => (bool) (Setting::json(self::KEY, [])['assign_staff'] ?? false)];
        Setting::putJson(self::KEY, array_replace(self::get(), $keep, $data));
    }
}
