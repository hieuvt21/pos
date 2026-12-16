<?php

use App\Modules\Reports\Support\DailySummary;

return [
    'label' => 'Báo cáo',
    'depends_on' => ['Core', 'Catalog', 'Inventory', 'Customers', 'ServiceCatalog', 'Packages', 'Sales', 'Appointments'],

    'permissions' => [
        'reports' => [
            'label' => 'Báo cáo',
            'actions' => [
                'view' => 'Xem báo cáo cửa hàng (doanh thu, khách, nhân viên). Lãi gộp cần thêm quyền Xem giá vốn',
            ],
        ],
    ],

    'notifications' => [
        'daily.summary' => ['label' => 'Tổng kết cuối ngày', 'can' => 'reports.view', 'schedule' => true, 'hint' => 'Doanh thu, số đơn, gói bán trong ngày và lịch hẹn ngày mai.', 'defaults' => ['telegram' => true, 'email' => true]],
    ],

    'schedules' => [
        [DailySummary::class, 'run'],
    ],

    'default_roles' => [
        'manager' => ['reports.view'],
    ],

    // Trang Cửa hàng là trang chủ sau đăng nhập (route `dashboard`), ai cũng vào được; không có quyền thì xem bản rút gọn
    'navigation' => [
        [
            'group' => 'Tổng quan',
            'items' => [
                ['label' => 'Cửa hàng', 'icon' => 'pi pi-chart-bar', 'route' => 'dashboard', 'order' => 10],
            ],
        ],
    ],
];
