<?php

use App\Modules\Portal\Support\BookingRequestCounter;
use App\Modules\Portal\Support\BookingRequestWipe;

return [
    'label' => 'Trang khách hàng',
    'depends_on' => ['Core', 'Customers', 'ServiceCatalog', 'Packages', 'Sales', 'Appointments'],

    // Không vai trò nào có mặc định: chỉ quản trị viên duyệt, muốn giao thêm thì tick ở Vai trò & quyền
    'permissions' => [
        'booking_requests' => [
            'label' => 'Yêu cầu đặt lịch của khách',
            'actions' => ['manage' => 'Xem, duyệt, từ chối'],
        ],
    ],

    'notifications' => [
        'booking_request' => ['label' => 'Khách yêu cầu đặt lịch', 'can' => 'booking_requests.manage', 'hint' => 'Khách gửi từ trang khách hàng, chờ duyệt để vào Lịch hẹn.', 'defaults' => ['telegram' => true]],
    ],

    // Góp vào tính năng của module khác (Thiết lập cửa hàng > Loại cửa hàng): tắt thì trang tương ứng của khách cũng ẩn
    'features' => [
        'appointments' => [
            'permissions' => ['booking_requests'],
            'routes' => ['booking_requests.*', 'portal.bookings*'],
            'in_use' => [BookingRequestCounter::class, 'inUse'],
        ],
        'packages' => ['routes' => ['portal.packages*']],
    ],

    'navigation' => [
        [
            'group' => 'Dịch vụ',
            'items' => [
                ['label' => 'Yêu cầu đặt lịch', 'icon' => 'pi pi-inbox', 'route' => 'booking_requests.index', 'match' => 'booking_requests.*', 'can' => 'booking_requests.manage', 'order' => 7, 'badge' => [BookingRequestCounter::class, 'pending']],
            ],
        ],
    ],

    // Khách "Thêm vào màn hình chính" từ trang của mình: mở lên vào thẳng /portal, tên và logo theo app chính
    'apps' => [
        'portal' => ['name' => 'Khách hàng', 'route' => 'portal.home', 'match' => 'portal.*', 'like_main' => true],
    ],

    // Hệ thống → Dữ liệu → Xóa dữ liệu (xem Core\Support\DataWiper)
    'wipe' => [
        'booking_requests' => ['label' => 'Yêu cầu đặt lịch của khách', 'hidden' => true, 'with' => ['customers', 'appointments'], 'handler' => BookingRequestWipe::class],
    ],
];
