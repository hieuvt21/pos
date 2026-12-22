<?php

use App\Modules\ServiceCatalog\Support\ServiceWipe;

return [
    'label' => 'Dịch vụ',
    'depends_on' => ['Core'],

    'permissions' => [
        'services' => [
            'label' => 'Dịch vụ',
            'actions' => ['view' => 'Xem', 'create' => 'Thêm', 'update' => 'Sửa', 'delete' => 'Xóa'],
        ],
        'service_categories' => [
            'label' => 'Danh mục dịch vụ',
            'actions' => ['manage' => 'Quản lý'],
        ],
        'service_packages' => [
            'label' => 'Combo và liệu trình',
            'actions' => ['view' => 'Xem', 'create' => 'Thêm', 'update' => 'Sửa', 'delete' => 'Xóa'],
        ],
    ],

    'default_roles' => [
        'manager' => [
            'services.view', 'services.create', 'services.update', 'services.delete', 'service_categories.manage',
            'service_packages.view', 'service_packages.create', 'service_packages.update', 'service_packages.delete',
        ],
        'cashier' => ['services.view', 'service_packages.view'],
    ],

    // Mẫu combo / liệu trình (nhãn và phần còn lại của tính năng khai ở module Packages)
    'features' => [
        'packages' => [
            'permissions' => ['service_packages'],
            'routes' => ['service_combos.*', 'service_courses.*', 'service_packages.*'],
        ],
    ],

    'navigation' => [
        [
            'group' => 'Dịch vụ',
            'items' => [
                ['label' => 'Dịch vụ', 'icon' => 'pi pi-briefcase', 'route' => 'services.index', 'match' => 'services.*', 'can' => 'services.view', 'order' => 10],
                ['label' => 'Combo', 'icon' => 'pi pi-clone', 'route' => 'service_combos.index', 'match' => 'service_combos.*', 'can' => 'service_packages.view', 'order' => 30],
                ['label' => 'Liệu trình', 'icon' => 'pi pi-list-check', 'route' => 'service_courses.index', 'match' => 'service_courses.*', 'can' => 'service_packages.view', 'order' => 40],
                ['label' => 'Danh mục dịch vụ', 'icon' => 'pi pi-tags', 'route' => 'service_categories.index', 'match' => 'service_categories.*', 'can' => 'service_categories.manage', 'order' => 90], // luôn cuối nhóm
            ],
        ],
    ],

    // Hệ thống → Dữ liệu → Xóa dữ liệu (xem Core\Support\DataWiper)
    'wipe' => [
        'services' => [
            'label' => 'Dịch vụ', 'icon' => 'pi pi-briefcase', 'order' => 30, 'handler' => ServiceWipe::class,
            'deletes' => 'Dịch vụ, combo, liệu trình, danh mục dịch vụ và gói của khách. Doanh thu gói bán trực tiếp cũng mất khỏi báo cáo.',
            'keeps' => 'Hóa đơn cũ, khách hàng, lịch hẹn (vẫn còn tên dịch vụ).',
        ],
    ],
];
