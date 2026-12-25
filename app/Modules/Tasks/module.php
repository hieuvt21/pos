<?php

use App\Modules\Tasks\Support\TaskCounter;
use App\Modules\Tasks\Support\TaskNotices;
use App\Modules\Tasks\Support\TaskPhotos;
use App\Modules\Tasks\Support\TaskWipe;

return [
    'label' => 'Giao việc',
    'depends_on' => ['Core', 'Customers', 'Sales'],

    'permissions' => [
        'tasks' => [
            'label' => 'Công việc',
            'actions' => [
                'assign' => 'Giao việc, sửa và hủy việc mình giao',
                'work' => 'Nhận và làm việc được giao',
                'view' => 'Xem việc và nhật ký của mọi người',
            ],
        ],
    ],

    'default_roles' => [
        'manager' => ['tasks.assign', 'tasks.work', 'tasks.view'],
        'cashier' => ['tasks.assign', 'tasks.work'],
        'warehouse' => ['tasks.work'],
        'technician' => ['tasks.work'],
    ],

    // Luôn gửi đích danh (Notifier::send); `can` để ẩn với người không liên quan và chặn khi tắt tính năng
    'notifications' => [
        TaskNotices::STAFF => ['label' => 'Việc được giao: mới, đổi, hủy', 'can' => 'tasks.work', 'hint' => 'Chỉ gửi cho người được giao việc đó.', 'defaults' => ['telegram' => true]],
        TaskNotices::ASSIGNER => ['label' => 'Nhân viên nhận, từ chối, làm xong việc', 'can' => 'tasks.assign', 'hint' => 'Chỉ gửi cho người giao việc đó.', 'defaults' => ['telegram' => true]],
        TaskNotices::REMINDER => ['label' => 'Nhắc trước giờ làm việc được giao', 'can' => 'tasks.work', 'schedule' => true, 'hint' => 'Trước giờ hẹn '.TaskNotices::BEFORE.' phút, gửi cho người được giao. Việc chưa hẹn giờ thì không nhắc.'],
        TaskNotices::UNACCEPTED => ['label' => 'Việc giao rồi mà chưa ai nhận', 'can' => 'tasks.assign', 'schedule' => true, 'hint' => 'Sau '.TaskNotices::UNACCEPTED_AFTER.' phút chưa ai bấm Nhận việc thì báo người giao.'],
    ],

    'schedules' => [
        ['feature' => 'tasks', 'task' => [TaskNotices::class, 'run']],
    ],

    // Bật / tắt ở Thiết lập cửa hàng > Loại cửa hàng (xem Core\Support\Features)
    'features' => [
        'tasks' => [
            'label' => 'Giao việc', 'order' => 50,
            'help' => 'Giao nhân viên đi lắp đặt, giao hàng, bảo hành từ hóa đơn; nhân viên nhận việc, bấm hoàn thành và có nhật ký công việc hằng ngày.',
            'permissions' => ['tasks'],
            'routes' => ['tasks.*', 'task_journal.*'],
            'in_use' => [TaskCounter::class, 'inUse'],
        ],
    ],

    // `tasks.access` là cổng (TasksServiceProvider): có một trong ba quyền
    'navigation' => [
        [
            'group' => 'Nhân viên',
            'order' => 28,
            'items' => [
                ['label' => 'Công việc', 'icon' => 'pi pi-wrench', 'route' => 'tasks.index', 'match' => 'tasks.*', 'can' => 'tasks.access', 'order' => 5, 'badge' => [TaskCounter::class, 'waiting']],
                ['label' => 'Nhật ký công việc', 'icon' => 'pi pi-book', 'route' => 'task_journal.index', 'match' => 'task_journal.*', 'can' => 'tasks.access', 'order' => 6],
            ],
        ],
    ],

    // Hệ thống → Dữ liệu → Xóa dữ liệu (xem Core\Support\DataWiper). Không khai `with`: xóa Khách hàng / Bán hàng thì việc vẫn còn, chỉ gỡ liên kết
    'wipe' => [
        'tasks' => [
            'label' => 'Công việc', 'icon' => 'pi pi-wrench', 'order' => 65, 'handler' => TaskWipe::class,
            'deletes' => 'Mọi việc đã giao, nhật ký công việc và ảnh chụp.',
            'keeps' => 'Hóa đơn, khách hàng, tài khoản nhân viên.',
        ],
    ],

    // Hệ thống → Dữ liệu → Ảnh công việc: xem dung lượng, tự dọn ảnh cũ; mặc định không kèm trong bản sao lưu (xem Core\Support\UploadStores)
    'uploads' => [
        'tasks' => [
            'label' => 'Ảnh công việc', 'folder' => 'tasks', /* TaskService::PHOTO_FOLDER */ 'feature' => 'tasks', 'handler' => TaskPhotos::class,
            'scope' => 'của việc xong hoặc hủy',
            'keeps' => 'Việc, ghi chú và nhật ký vẫn còn.',
            'help' => 'Ảnh nhân viên chụp lúc bấm Hoàn thành. App không tự xóa. Chỉ xóa ảnh của việc đã xong hoặc đã hủy, tính theo ngày xong hoặc hủy; ảnh của việc đang mở luôn được giữ.',
        ],
    ],
];
