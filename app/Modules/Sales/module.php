<?php

return [
    'label' => 'Bán hàng',
    'depends_on' => ['Core', 'Catalog', 'Inventory', 'Customers', 'ServiceCatalog', 'Packages'],

    'permissions' => [
        'sales' => [
            'label' => 'Bán hàng',
            'actions' => [
                'pos' => 'Bán hàng tại quầy (POS)',
                'view' => 'Xem hóa đơn',
                'discount' => 'Giảm giá khi bán',
                'debt' => 'Bán nợ (ghi công nợ khách)',
                'return' => 'Trả hàng',
                'backdate' => 'Đổi ngày giờ hóa đơn khi bán',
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
        'manager' => ['sales.pos', 'sales.view', 'sales.discount', 'sales.debt', 'sales.return', 'sales.backdate'],
        'cashier' => ['sales.pos', 'sales.view', 'sales.discount', 'sales.debt'],
    ],

    'navigation' => [
        [
            'group' => 'Bán hàng',
            'items' => [
                ['label' => 'Bán hàng (POS)', 'icon' => 'pi pi-shopping-cart', 'route' => 'pos.index', 'match' => 'pos.*', 'can' => 'sales.pos', 'order' => 1],
                ['label' => 'Hóa đơn', 'icon' => 'pi pi-receipt', 'route' => 'sales.index', 'match' => 'sales.*', 'can' => 'sales.view', 'order' => 2],
            ],
        ],
    ],

    // Nút tắt trên thanh trên
    'shortcuts' => [
        ['label' => 'POS', 'icon' => 'pi pi-desktop', 'route' => 'pos.index', 'match' => 'pos.*', 'can' => 'sales.pos', 'order' => 10, 'dark' => true],
    ],
];
