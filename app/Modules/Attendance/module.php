<?php

use App\Modules\Attendance\Services\AttendanceLocks;
use App\Modules\Attendance\Support\AttendanceWipe;
use App\Modules\Attendance\Support\PetNotices;
use App\Modules\Attendance\Support\PunchReminder;

return [
    'label' => 'Chấm công',
    'depends_on' => ['Core'],

    'permissions' => [
        'attendance' => [
            'label' => 'Chấm công',
            'actions' => [
                'checkin' => 'Chấm công cho bản thân',
                'view' => 'Xem chấm công của mọi người',
                'manage' => 'Từ chối, sửa giờ, thêm công',
                'settings' => 'Cài đặt chấm công',
            ],
        ],
    ],

    'default_roles' => [
        'manager' => ['attendance.checkin', 'attendance.view', 'attendance.manage', 'attendance.settings'],
        'cashier' => ['attendance.checkin'],
        'warehouse' => ['attendance.checkin'],
    ],

    // Loại thông báo gửi qua Notifier (chọn kênh ở Cài đặt > Thông báo)
    'notifications' => [
        'attendance' => ['label' => 'Nhân viên chấm công (vào / ra ca)', 'can' => 'attendance.view', 'hint' => 'Người nhận theo Cài đặt chấm công.'],
        'attendance.request' => ['label' => 'Nhân viên xin sửa giờ chấm công', 'can' => 'attendance.manage', 'hint' => 'Báo cho người duyệt khi nhân viên gửi yêu cầu sửa giờ / thêm công.'],
        'attendance.request_result' => ['label' => 'Kết quả duyệt yêu cầu sửa giờ', 'can' => 'attendance.checkin', 'hint' => 'Chỉ gửi cho người đã gửi yêu cầu.'],
        'attendance.punch_reminder' => ['label' => 'Nhắc chấm công trước giờ vào', 'can' => 'attendance.checkin', 'hint' => 'Chỉ gửi cho người chưa chấm công hôm nay (kiểu 1 lần/ngày). Số phút nhắc trước đặt ở Cài đặt chấm công.'],
        'attendance.lock_reminder' => ['label' => 'Nhắc chốt công cuối tháng', 'can' => 'attendance.checkin', 'hint' => 'Chỉ gửi cho người chưa chốt công: 16:00 ngày làm việc cuối tháng, rồi mỗi ngày khi chấm công tới hết ngày 5.'],
        'attendance.pet' => ['label' => 'Thú nuôi chấm công: nở, tiến hóa, ốm, chết', 'can' => 'attendance.checkin', 'hint' => 'Chỉ gửi cho chủ thú (game nuôi thú trong Chấm công).'],
    ],

    // Mỗi sáng xem thú của mọi người: báo ốm / chết do vắng (game nuôi thú); từ ngày 6 tự chốt công tháng trước (quyết định #95);
    // 16:00 ngày làm việc cuối tháng nhắc chốt công (quyết định #96); trước giờ vào nhắc người chưa chấm công (quyết định #102)
    'schedules' => [
        [PetNotices::class, 'run'],
        [AttendanceLocks::class, 'run'],
        [AttendanceLocks::class, 'remind'],
        [PunchReminder::class, 'run'],
    ],

    // "Theo ngày" không còn là trang riêng: nằm cuối trang Chấm công (quyết định #89), hiện theo cổng `attendance.board`
    'navigation' => [
        [
            'group' => 'Nhân viên',
            'order' => 28,
            'items' => [
                ['label' => 'Chấm công', 'icon' => 'pi pi-map-marker', 'route' => 'attendance.index', 'can' => 'attendance.checkin', 'order' => 10],
                ['label' => 'Vườn thú', 'icon' => 'pi pi-heart', 'route' => 'attendance.garden', 'match' => 'attendance.garden*', 'can' => 'attendance.garden', 'order' => 15],
                ['label' => 'Bảng công', 'icon' => 'pi pi-table', 'route' => 'attendance.timesheet', 'match' => 'attendance.timesheet*', 'can' => 'attendance.checkin', 'order' => 30],
                ['label' => 'Cài đặt chấm công', 'icon' => 'pi pi-cog', 'route' => 'attendance.settings', 'match' => 'attendance.settings*', 'can' => 'attendance.settings', 'order' => 40],
            ],
        ],
    ],

    'shortcuts' => [
        ['label' => 'Chấm công', 'icon' => 'pi pi-map-marker', 'route' => 'attendance.index', 'can' => 'attendance.checkin', 'order' => 40],
    ],

    // App riêng cài lên màn hình chính: mở là vào thẳng trang Chấm công (Core lo manifest, biểu tượng).
    // Cài, đổi tên, ảnh ở Hệ thống → Cài đặt app. Các trang khớp 'match' gắn manifest của app này.
    'apps' => [
        'attendance' => [
            'name' => 'Chấm công',
            'description' => 'Mở là vào thẳng trang chấm công, cho nhân viên chấm nhanh.',
            // Mở từ biểu tượng app này: menu chỉ còn các trang khớp 'match', chuông chỉ hiện các loại thông báo này
            'notify' => ['attendance', 'attendance.*'],
            'icon' => 'pi-map-marker',
            'route' => 'attendance.index',
            'match' => 'attendance.*',
            'can' => 'attendance.checkin',
            'manage' => 'attendance.settings',
        ],
    ],

    // Hệ thống → Cài đặt app → Xóa dữ liệu (xem Core\Support\DataWiper)
    'wipe' => [
        'attendance' => [
            'label' => 'Chấm công', 'icon' => 'pi pi-map-marker', 'order' => 70, 'handler' => AttendanceWipe::class,
            'deletes' => 'Lượt chấm công, yêu cầu sửa, chốt công, thú nuôi và cây may mắn.',
            'keeps' => 'Ca làm, ngày lễ, cài đặt chấm công của cửa hàng và từng người.',
        ],
    ],
];
