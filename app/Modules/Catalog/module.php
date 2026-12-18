<?php

use App\Modules\Catalog\Support\CatalogWipe;

return [
    'label' => 'Sản phẩm',
    'depends_on' => ['Core'],

    'permissions' => [
        'products' => [
            'label' => 'Sản phẩm',
            'actions' => ['view' => 'Xem', 'create' => 'Thêm', 'update' => 'Sửa', 'delete' => 'Xóa'],
        ],
        'catalog' => [
            'label' => 'Danh mục, đơn vị, bảng giá',
            'actions' => ['manage' => 'Quản lý'],
        ],
    ],

    'default_roles' => [
        'manager' => ['products.view', 'products.create', 'products.update', 'products.delete', 'catalog.manage'],
        'warehouse' => ['products.view', 'products.create', 'products.update'],
        'cashier' => ['products.view'],
    ],

    'navigation' => [
        [
            'group' => 'Sản phẩm',
            'items' => [
                ['label' => 'Sản phẩm', 'icon' => 'pi pi-box', 'route' => 'products.index', 'match' => 'products.*', 'can' => 'products.view', 'order' => 10],
                ['label' => 'Danh mục & đơn vị', 'icon' => 'pi pi-tags', 'route' => 'catalog.index', 'match' => 'catalog.*', 'can' => 'products.view', 'order' => 20],
            ],
        ],
    ],

    // Hệ thống → Cài đặt app → Xóa dữ liệu (xem Core\Support\DataWiper)
    'wipe' => [
        'products' => [
            'label' => 'Sản phẩm', 'icon' => 'pi pi-box', 'order' => 20, 'handler' => CatalogWipe::class,
            'deletes' => 'Sản phẩm, giá bán, danh mục, phiếu kho, thẻ kho, số tồn.',
            'keeps' => 'Hóa đơn cũ, đơn vị tính, các loại bảng giá, nhà cung cấp.',
        ],
    ],
    'reset_defaults' => [CatalogWipe::class, 'defaults'],
];
