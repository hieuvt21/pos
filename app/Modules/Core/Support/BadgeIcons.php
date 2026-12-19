<?php

namespace App\Modules\Core\Support;

/** Hình có sẵn cho biểu tượng nhỏ trên thông báo (font PrimeIcons), chọn ở Hệ thống → Cài đặt app. */
final class BadgeIcons
{
    /** Nhóm => [tên biểu tượng => [mã ký tự trong primeicons.css, tên tiếng Việt]]. */
    private const GROUPS = [
        'Cửa hàng' => [
            'pi-shop' => [0xEA02, 'Cửa hàng'],
            'pi-shopping-bag' => [0xEA03, 'Túi mua hàng'],
            'pi-shopping-cart' => [0xEA04, 'Giỏ hàng'],
            'pi-cart-plus' => [0xE947, 'Thêm vào giỏ'],
            'pi-box' => [0xE934, 'Hộp hàng'],
            'pi-tag' => [0xEA38, 'Thẻ giá'],
            'pi-tags' => [0xEA39, 'Nhiều thẻ giá'],
            'pi-gift' => [0xE99C, 'Quà'],
            'pi-percentage' => [0xE9E5, 'Phần trăm'],
            'pi-receipt' => [0xE9F3, 'Hóa đơn'],
            'pi-barcode' => [0xE928, 'Mã vạch'],
            'pi-wallet' => [0xEA5D, 'Ví tiền'],
            'pi-credit-card' => [0xE969, 'Thẻ thanh toán'],
            'pi-money-bill' => [0xE9D6, 'Tiền mặt'],
            'pi-truck' => [0xEA49, 'Xe giao hàng'],
            'pi-warehouse' => [0xEA5E, 'Kho hàng'],
        ],
        'Làm đẹp, yêu thích' => [
            'pi-heart' => [0xE9B0, 'Trái tim'],
            'pi-heart-fill' => [0xE9AF, 'Trái tim đặc'],
            'pi-star' => [0xEA29, 'Ngôi sao'],
            'pi-star-fill' => [0xEA26, 'Ngôi sao đặc'],
            'pi-sparkles' => [0xEA21, 'Lấp lánh'],
            'pi-crown' => [0xE96A, 'Vương miện'],
            'pi-palette' => [0xE9DB, 'Bảng màu'],
            'pi-eye' => [0xE982, 'Con mắt'],
            'pi-face-smile' => [0xE983, 'Mặt cười'],
            'pi-sun' => [0xEA33, 'Mặt trời'],
            'pi-moon' => [0xE9D7, 'Mặt trăng'],
            'pi-bolt' => [0xE930, 'Tia chớp'],
            'pi-trophy' => [0xEA48, 'Cúp'],
            'pi-thumbs-up' => [0xEA41, 'Ngón tay cái'],
        ],
        'Thông báo, liên lạc' => [
            'pi-bell' => [0xE92B, 'Chuông'],
            'pi-megaphone' => [0xE9CE, 'Loa'],
            'pi-comment' => [0xE964, 'Tin nhắn'],
            'pi-comments' => [0xE965, 'Trò chuyện'],
            'pi-envelope' => [0xE977, 'Thư'],
            'pi-send' => [0xE9FE, 'Gửi đi'],
            'pi-phone' => [0xE9E6, 'Điện thoại bàn'],
            'pi-mobile' => [0xE9D5, 'Điện thoại'],
            'pi-headphones' => [0xE9AE, 'Tai nghe'],
            'pi-info-circle' => [0xE9BC, 'Thông tin'],
            'pi-exclamation-circle' => [0xE97C, 'Chú ý'],
            'pi-check-circle' => [0xE94D, 'Dấu tích'],
            'pi-verified' => [0xEA57, 'Đã xác nhận'],
            'pi-flag' => [0xE996, 'Lá cờ'],
            'pi-bookmark' => [0xE933, 'Dấu trang'],
        ],
        'Thời gian, công việc' => [
            'pi-clock' => [0xE95B, 'Đồng hồ'],
            'pi-stopwatch' => [0xEA30, 'Bấm giờ'],
            'pi-hourglass' => [0xE9B5, 'Đồng hồ cát'],
            'pi-history' => [0xE9B2, 'Lịch sử'],
            'pi-calendar' => [0xE93E, 'Lịch'],
            'pi-calendar-clock' => [0xE93A, 'Lịch hẹn'],
            'pi-map-marker' => [0xE9CB, 'Vị trí'],
            'pi-user' => [0xEA54, 'Một người'],
            'pi-users' => [0xEA55, 'Nhiều người'],
            'pi-user-plus' => [0xEA53, 'Thêm người'],
            'pi-id-card' => [0xE9B6, 'Thẻ nhân viên'],
            'pi-briefcase' => [0xE935, 'Cặp tài liệu'],
            'pi-list-check' => [0xE9C5, 'Danh sách việc'],
            'pi-clipboard' => [0xE95A, 'Bảng kẹp'],
            'pi-chart-bar' => [0xE949, 'Biểu đồ cột'],
            'pi-chart-line' => [0xE94A, 'Biểu đồ đường'],
        ],
        'Khác' => [
            'pi-building' => [0xE937, 'Tòa nhà'],
            'pi-building-columns' => [0xE936, 'Ngân hàng'],
            'pi-home' => [0xE9B3, 'Ngôi nhà'],
            'pi-key' => [0xE9C0, 'Chìa khóa'],
            'pi-lock' => [0xE9CA, 'Ổ khóa'],
            'pi-shield' => [0xEA01, 'Khiên'],
            'pi-cog' => [0xE962, 'Bánh răng'],
            'pi-wrench' => [0xEA64, 'Cờ lê'],
            'pi-book' => [0xE931, 'Quyển sách'],
            'pi-graduation-cap' => [0xE9A0, 'Mũ tốt nghiệp'],
            'pi-camera' => [0xE93F, 'Máy ảnh'],
            'pi-image' => [0xE9B7, 'Bức ảnh'],
            'pi-globe' => [0xE99E, 'Địa cầu'],
            'pi-compass' => [0xE966, 'La bàn'],
            'pi-car' => [0xE940, 'Ô tô'],
        ],
    ];

    /** Mã ký tự trong font; null = không có hình này. */
    public static function code(string $icon): ?int
    {
        foreach (self::GROUPS as $icons) {
            if (isset($icons[$icon])) {
                return $icons[$icon][0];
            }
        }

        return null;
    }

    /** @return list<string> tên hình chọn được, 'letter' = chữ cái đầu của tên app */
    public static function keys(): array
    {
        return ['letter', ...array_merge(...array_map(array_keys(...), array_values(self::GROUPS)))];
    }

    /** @return list<array{label: string, icons: list<array{key: string, label: string}>}> */
    public static function options(): array
    {
        $groups = [];
        foreach (self::GROUPS as $label => $icons) {
            $groups[] = ['label' => $label, 'icons' => array_map(fn ($key, $i) => ['key' => $key, 'label' => $i[1]], array_keys($icons), array_values($icons))];
        }

        return $groups;
    }
}
