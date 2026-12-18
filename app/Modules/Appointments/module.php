<?php

use App\Modules\Appointments\Support\AppointmentCounter;
use App\Modules\Appointments\Support\AppointmentNotices;
use App\Modules\Appointments\Support\AppointmentWipe;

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

    'notifications' => [
        'appointment' => ['label' => 'Lịch hẹn mới / đổi / hủy', 'can' => 'appointments.view', 'defaults' => ['telegram' => true]],
        'appointment.reminder' => ['label' => 'Nhắc lịch hẹn', 'can' => 'appointments.view', 'schedule' => true, 'hint' => 'Danh sách lịch hẹn hôm nay vào buổi sáng và nhắc trước giờ hẹn. Chỉ gửi cho nhân viên, không nhắn khách.', 'defaults' => ['telegram' => true]],
    ],

    'schedules' => [
        ['feature' => 'appointments', 'task' => [AppointmentNotices::class, 'run']],
    ],

    // Bật / tắt ở Thiết lập cửa hàng > Loại cửa hàng (xem Core\Support\Features)
    'features' => [
        'appointments' => [
            'label' => 'Lịch hẹn', 'order' => 20,
            'help' => 'Đặt lịch cho khách, đánh dấu khách đã đến và tin nhắc lịch hẹn cho nhân viên.',
            'permissions' => ['appointments'],
            'routes' => ['appointments.*'],
            'in_use' => [AppointmentCounter::class, 'inUse'],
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

    // Hệ thống → Cài đặt app → Xóa dữ liệu (xem Core\Support\DataWiper)
    'wipe' => [
        'appointments' => [
            'label' => 'Lịch hẹn', 'icon' => 'pi pi-calendar', 'order' => 60, 'with' => ['customers'], 'handler' => AppointmentWipe::class,
            'deletes' => 'Toàn bộ lịch hẹn.',
            'keeps' => 'Khách hàng, gói của khách.',
        ],
    ],
];
