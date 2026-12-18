<?php

use App\Modules\Packages\Support\PackageAlerts;
use App\Modules\Packages\Support\PackageNotices;
use App\Modules\Packages\Support\PackageWipe;

return [
    'label' => 'Gói của khách',
    'depends_on' => ['Core', 'Customers', 'ServiceCatalog'],

    'permissions' => [
        'customer_packages' => [
            'label' => 'Gói của khách (combo, liệu trình đã bán)',
            'actions' => [
                'view' => 'Xem',
                'sell' => 'Bán gói',
                'discount' => 'Giảm giá khi bán gói',
                'use' => 'Trừ buổi',
                'adjust' => 'Hoàn buổi sau 10 phút, gia hạn, tặng buổi, hủy và hoàn tiền gói',
            ],
        ],
    ],

    'notifications' => [
        'package.sold' => ['label' => 'Khách mua combo / liệu trình', 'can' => 'customer_packages.view', 'defaults' => ['telegram' => true]],
        'package.used' => ['label' => 'Khách dùng buổi', 'can' => 'customer_packages.view', 'defaults' => ['app' => false, 'telegram' => true]],
        'package.cancelled' => ['label' => 'Hủy gói / hoàn tiền gói', 'can' => 'customer_packages.view', 'defaults' => ['telegram' => true]],
        'package.expiring' => ['label' => 'Gói sắp hết hạn', 'can' => 'customer_packages.view', 'schedule' => true, 'hint' => 'Mỗi ngày một tin: các gói còn buổi sắp hết hạn.', 'defaults' => ['telegram' => true]],
    ],

    // Việc theo giờ (Core\Support\NotifyScheduler gọi với thời điểm hiện tại)
    'schedules' => [
        ['feature' => 'packages', 'task' => [PackageNotices::class, 'run']],
    ],

    // Bật / tắt ở Thiết lập cửa hàng > Loại cửa hàng (xem Core\Support\Features)
    'features' => [
        'packages' => [
            'label' => 'Combo & liệu trình', 'order' => 10,
            'help' => 'Mẫu combo và liệu trình, bán gói ở màn Bán hàng, trang Gói của khách (trừ buổi, gia hạn, bảo hành) và thông báo về gói.',
            'permissions' => ['customer_packages'],
            'routes' => ['customer_packages.*'],
            'in_use' => [PackageAlerts::class, 'inUse'],
        ],
    ],

    'default_roles' => [
        'manager' => ['customer_packages.view', 'customer_packages.sell', 'customer_packages.discount', 'customer_packages.use', 'customer_packages.adjust'],
        'cashier' => ['customer_packages.view', 'customer_packages.sell', 'customer_packages.use'],
    ],

    'navigation' => [
        [
            'group' => 'Dịch vụ',
            'items' => [
                ['label' => 'Gói của khách', 'icon' => 'pi pi-ticket', 'route' => 'customer_packages.index', 'match' => 'customer_packages.*', 'can' => 'customer_packages.view', 'order' => 5, 'badge' => [PackageAlerts::class, 'badge']],
            ],
        ],
    ],

    // Nút tắt trên thanh trên
    'shortcuts' => [
        ['label' => 'Gói của khách', 'icon' => 'pi pi-ticket', 'route' => 'customer_packages.index', 'match' => 'customer_packages.*', 'can' => 'customer_packages.view', 'order' => 20],
    ],

    // Hệ thống → Cài đặt app → Xóa dữ liệu (xem Core\Support\DataWiper)
    'wipe' => [
        'customer_packages' => ['label' => 'Gói của khách', 'hidden' => true, 'with' => ['customers', 'services', 'sales'], 'handler' => PackageWipe::class],
    ],
];
