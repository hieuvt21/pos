<?php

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
