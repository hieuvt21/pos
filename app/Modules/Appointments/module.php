<?php

use App\Modules\Appointments\Support\AppointmentCounter;

return [
    'label' => 'Lịch hẹn',
    'depends_on' => ['Core', 'Customers', 'ServiceCatalog', 'Packages'],

    'permissions' => [
        'appointments' => [
            'label' => 'Lịch hẹn',
            'actions' => [
                'view' => 'Xem',
                'manage' => 'Đặt, sửa, hủy lịch và đánh dấu khách đã đến',
            ],
        ],
    ],

    'default_roles' => [
        'manager' => ['appointments.view', 'appointments.manage'],
        'cashier' => ['appointments.view', 'appointments.manage'],
    ],

    'navigation' => [
        [
            'group' => 'Dịch vụ',
            'items' => [
                ['label' => 'Lịch hẹn', 'icon' => 'pi pi-calendar', 'route' => 'appointments.index', 'match' => 'appointments.*', 'can' => 'appointments.view', 'order' => 6],
            ],
        ],
    ],

    // Nút tắt trên thanh trên, kèm số lịch hẹn hôm nay
    'shortcuts' => [
        ['label' => 'Lịch hẹn', 'icon' => 'pi pi-calendar', 'route' => 'appointments.index', 'match' => 'appointments.*', 'can' => 'appointments.view', 'order' => 30, 'badge' => [AppointmentCounter::class, 'today'], 'badge_label' => 'lịch hẹn hôm nay'],
    ],
];
