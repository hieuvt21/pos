<?php

use App\Modules\Packages\Support\PackageAlerts;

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
];
