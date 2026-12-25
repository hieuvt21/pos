<?php

use App\Modules\Core\Support\NotificationWipe;
use App\Modules\Core\Support\StaffDirectory;

/**
 * Khai báo module Core. Mỗi module có một file module.php cùng thư mục (xem docs/modules/_template.md).
 *
 * - permissions: nhóm => ['label' => ..., 'actions' => [hành động => nhãn]]. Tên quyền = "nhóm.hành động".
 * - default_roles: vai trò => danh sách quyền mặc định. Chỉ gán cho vai trò MỚI tạo hoặc quyền MỚI thêm.
 * - navigation: các mục menu, gom theo nhóm; chỉ hiện khi người dùng có quyền `can` và route tồn tại.
 * - features: tính năng bật / tắt được ở Loại cửa hàng => ['label', 'help', 'permissions' => [nhóm quyền], 'routes' => [mẫu tên route]].
 */
return [
    'label' => 'Hệ thống',
    'depends_on' => [],

    // Vai trò mặc định của cả hệ thống (không xóa/đổi tên được). Chỉ Core khai báo.
    'roles' => ['admin', 'manager', 'cashier', 'warehouse', StaffDirectory::TECHNICIAN],

    'permissions' => [
        'users' => [
            'label' => 'Người dùng',
            'actions' => ['view' => 'Xem', 'create' => 'Thêm', 'update' => 'Sửa', 'delete' => 'Xóa'],
        ],
        'roles' => [
            'label' => 'Vai trò',
            'actions' => ['manage' => 'Quản lý'],
        ],
        'settings' => [
            'label' => 'Cài đặt',
            'actions' => ['manage' => 'Quản lý'],
        ],
    ],

    'default_roles' => [],

    // Hoa hồng nằm trong nhiều module (sản phẩm, dịch vụ, bán hàng, báo cáo) nên khai ở Core; chỉ ẩn trên giao diện
    'features' => [
        'commission' => [
            'label' => 'Hoa hồng nhân viên', 'order' => 30,
            'help' => 'Định mức hoa hồng ở sản phẩm, dịch vụ; ô Nhân viên bán ở màn Bán hàng; cột hoa hồng trong báo cáo. Tắt thì người lập hóa đơn là người bán (trừ khi bật Chỉ định nhân viên thực hiện ở Cài đặt bán hàng).',
        ],
    ],

    'navigation' => [
        [
            'group' => 'Hệ thống',
            'items' => [
                ['label' => 'Thông báo', 'icon' => 'pi pi-bell', 'route' => 'notify-settings.edit', 'match' => 'notify-settings.*', 'can' => 'settings.manage', 'order' => 5],
                ['label' => 'Giao diện', 'icon' => 'pi pi-palette', 'route' => 'appearance.edit', 'match' => 'appearance.*', 'order' => 10],
                ['label' => 'Thiết lập cửa hàng', 'icon' => 'pi pi-building', 'route' => 'store.edit', 'match' => 'store.*', 'can' => 'settings.manage', 'order' => 20],
                ['label' => 'Người dùng', 'icon' => 'pi pi-users', 'route' => 'users.index', 'match' => 'users.*', 'can' => 'users.view', 'order' => 30],
                ['label' => 'Vai trò & quyền', 'icon' => 'pi pi-shield', 'route' => 'roles.index', 'match' => 'roles.*', 'can' => 'roles.manage', 'order' => 40],
                ['label' => 'Hạng thành viên', 'icon' => 'pi pi-star', 'route' => 'member-tiers.edit', 'match' => 'member-tiers.*', 'can' => 'settings.manage', 'order' => 45],
                ['label' => 'Cài đặt app', 'icon' => 'pi pi-mobile', 'route' => 'apps.index', 'match' => 'apps.index', 'order' => 50],
                // Sao lưu, Dữ liệu mẫu, Xóa dữ liệu: chỉ quản trị viên (cổng data.manage, quyết định #126)
                ['label' => 'Dữ liệu', 'icon' => 'pi pi-database', 'route' => 'app-data.index', 'match' => 'app-data.*', 'can' => 'data.manage', 'order' => 55],
            ],
        ],
    ],

    // Hệ thống → Dữ liệu → Xóa dữ liệu (xem Core\Support\DataWiper)
    'wipe' => [
        'notifications' => [
            'label' => 'Thông báo', 'icon' => 'pi pi-bell', 'order' => 80, 'handler' => NotificationWipe::class,
            'deletes' => 'Thông báo trong chuông của mọi người và nhật ký gửi Telegram, email.',
            'keeps' => 'Cài đặt thông báo.',
        ],
    ],
];
