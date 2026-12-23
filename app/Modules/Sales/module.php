<?php

use App\Modules\Sales\Support\SalesWipe;

return [
    'label' => 'Bán hàng',
    'depends_on' => ['Core', 'Catalog', 'Inventory', 'Customers', 'ServiceCatalog', 'Packages'],

    'permissions' => [
        'sales' => [
            'label' => 'Bán hàng',
            'actions' => [
                'pos' => 'Bán hàng tại quầy',
                'view' => 'Xem hóa đơn',
                'discount' => 'Giảm giá khi bán',
                'debt' => 'Bán nợ (ghi công nợ khách)',
                'return' => 'Trả hàng',
                'backdate' => 'Đổi ngày giờ hóa đơn khi bán',
                'settings' => 'Cài đặt bán hàng',
            ],
        ],
    ],

    // Loại thông báo (chọn kênh ở Cài đặt > Thông báo, mỗi người tự chọn ở Hồ sơ > Thông báo)
    'notifications' => [
        'sale.created' => ['label' => 'Đơn hàng mới', 'can' => 'sales.view', 'hint' => 'Có thể chỉ báo đơn từ một số tiền (thẻ Giờ gửi & tùy chọn).', 'defaults' => ['app' => false, 'telegram' => true]],
        'sale.debt' => ['label' => 'Bán ghi nợ', 'can' => 'sales.view', 'defaults' => ['telegram' => true]],
        'sale.return' => ['label' => 'Trả hàng / hoàn tiền', 'can' => 'sales.view', 'defaults' => ['telegram' => true]],
    ],

    'default_roles' => [
        'manager' => ['sales.pos', 'sales.view', 'sales.discount', 'sales.debt', 'sales.return', 'sales.backdate', 'sales.settings'],
        'cashier' => ['sales.pos', 'sales.view', 'sales.discount', 'sales.debt'],
    ],

    'navigation' => [
        [
            'group' => 'Bán hàng',
            'items' => [
                ['label' => 'Bán hàng', 'icon' => 'pi pi-shopping-cart', 'route' => 'pos.index', 'match' => 'pos.*', 'can' => 'sales.pos', 'order' => 1],
                ['label' => 'Hóa đơn', 'icon' => 'pi pi-receipt', 'route' => 'sales.index', 'match' => 'sales.*', 'can' => 'sales.view', 'order' => 2],
                ['label' => 'Cài đặt bán hàng', 'icon' => 'pi pi-cog', 'route' => 'sales-settings.edit', 'match' => 'sales-settings.*', 'can' => 'sales.settings', 'order' => 90],
            ],
        ],
    ],

    // Phần của tính năng "Combo & liệu trình" (khai chính ở module Packages)
    'features' => [
        'packages' => ['routes' => ['pos.customer_packages']],
    ],

    // Nút tắt trên thanh trên
    'shortcuts' => [
        ['label' => 'Bán hàng', 'icon' => 'pi pi-shopping-cart', 'route' => 'pos.index', 'match' => 'pos.*', 'can' => 'sales.pos', 'order' => 10, 'dark' => true],
    ],

    // Hệ thống → Dữ liệu → Xóa dữ liệu (xem Core\Support\DataWiper)
    'wipe' => [
        'sale_links' => ['label' => 'Liên kết gói trên hóa đơn', 'hidden' => true, 'with' => ['customer_packages'], 'handler' => SalesWipe::class],
        'sale_customers' => ['label' => 'Liên kết khách trên phiếu trả', 'hidden' => true, 'with' => ['customers'], 'handler' => SalesWipe::class],
        'sales' => [
            'label' => 'Bán hàng', 'icon' => 'pi pi-receipt', 'order' => 40, 'handler' => SalesWipe::class,
            'deletes' => 'Hóa đơn, phiếu trả hàng, gói của khách, công nợ. Chi tiêu của khách về 0.',
            'keeps' => 'Khách hàng, sản phẩm, dịch vụ, số tồn kho hiện tại.',
        ],
    ],
];
