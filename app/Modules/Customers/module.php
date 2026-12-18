<?php

use App\Modules\Customers\Support\CustomerWipe;

return [
    'label' => 'Khách hàng',
    'depends_on' => ['Core'],

    'permissions' => [
        'customers' => [
            'label' => 'Khách hàng',
            'actions' => ['view' => 'Xem', 'create' => 'Thêm', 'update' => 'Sửa', 'delete' => 'Xóa', 'import' => 'Nhập/xuất Excel', 'debt' => 'Thu công nợ'],
        ],
    ],

    'default_roles' => [
        'manager' => ['customers.view', 'customers.create', 'customers.update', 'customers.delete', 'customers.import', 'customers.debt'],
        'cashier' => ['customers.view', 'customers.create', 'customers.update', 'customers.debt'],
    ],

    'navigation' => [
        [
            'group' => 'Khách hàng',
            'items' => [
                ['label' => 'Khách hàng', 'icon' => 'pi pi-users', 'route' => 'customers.index', 'match' => 'customers.*', 'can' => 'customers.view', 'order' => 30],
            ],
        ],
    ],

    // Hệ thống → Cài đặt app → Xóa dữ liệu (xem Core\Support\DataWiper)
    'wipe' => [
        'customer_debts' => ['label' => 'Công nợ và chi tiêu của khách', 'hidden' => true, 'with' => ['customers', 'sales'], 'handler' => CustomerWipe::class],
        'customers' => [
            'label' => 'Khách hàng', 'icon' => 'pi pi-users', 'order' => 10, 'handler' => CustomerWipe::class,
            'deletes' => 'Khách hàng, công nợ, lịch hẹn, gói của khách. Doanh thu gói bán trực tiếp cũng mất khỏi báo cáo.',
            'keeps' => 'Hóa đơn cũ (vẫn còn tên khách).',
        ],
    ],
];
