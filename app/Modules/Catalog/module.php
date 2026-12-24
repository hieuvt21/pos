<?php

use App\Modules\Catalog\Services\AssemblyForm;
use App\Modules\Catalog\Support\CatalogWipe;

return [
    'label' => 'Sản phẩm',
    'depends_on' => ['Core'],

    'permissions' => [
        'products' => [
            'label' => 'Sản phẩm',
            'actions' => ['view' => 'Xem', 'create' => 'Thêm', 'update' => 'Sửa', 'delete' => 'Xóa'],
        ],
        'assembled_products' => [
            'label' => 'Sản phẩm ghép',
            'actions' => ['view' => 'Xem', 'create' => 'Thêm', 'update' => 'Sửa', 'delete' => 'Xóa'],
        ],
        'catalog' => [
            'label' => 'Danh mục, đơn vị, bảng giá',
            'actions' => ['manage' => 'Quản lý'],
        ],
    ],

    'default_roles' => [
        'manager' => [
            'products.view', 'products.create', 'products.update', 'products.delete', 'catalog.manage',
            'assembled_products.view', 'assembled_products.create', 'assembled_products.update', 'assembled_products.delete',
        ],
        'warehouse' => ['products.view', 'products.create', 'products.update', 'assembled_products.view', 'assembled_products.create', 'assembled_products.update'],
        'cashier' => ['products.view', 'assembled_products.view'],
    ],

    // Bật / tắt ở Thiết lập cửa hàng > Loại cửa hàng (xem Core\Support\Features)
    'features' => [
        'assembled' => [
            'label' => 'Sản phẩm ghép', 'order' => 40,
            'help' => 'Sản phẩm dựng từ linh kiện (vd. hệ thống lọc nước gồm cột, van, vật liệu lọc): menu riêng để khai cấu tạo, chọn cấu hình khi bán, trừ kho theo linh kiện.',
            'permissions' => ['assembled_products'],
            'routes' => ['assembled_products.*'],
            'in_use' => [AssemblyForm::class, 'inUse'],
        ],
    ],

    'navigation' => [
        [
            'group' => 'Sản phẩm',
            'items' => [
                ['label' => 'Sản phẩm', 'icon' => 'pi pi-box', 'route' => 'products.index', 'match' => 'products.*', 'can' => 'products.view', 'order' => 10],
                ['label' => 'Sản phẩm ghép', 'icon' => 'pi pi-objects-column', 'route' => 'assembled_products.index', 'match' => 'assembled_products.*', 'can' => 'assembled_products.view', 'order' => 15],
                ['label' => 'Danh mục & đơn vị', 'icon' => 'pi pi-tags', 'route' => 'catalog.index', 'match' => 'catalog.*', 'can' => 'products.view', 'order' => 20],
            ],
        ],
    ],

    // Hệ thống → Dữ liệu → Xóa dữ liệu (xem Core\Support\DataWiper)
    'wipe' => [
        'products' => [
            'label' => 'Sản phẩm', 'icon' => 'pi pi-box', 'order' => 20, 'handler' => CatalogWipe::class,
            'deletes' => 'Sản phẩm (cả sản phẩm ghép), giá bán, danh mục, phiếu kho, thẻ kho, số tồn.',
            'keeps' => 'Hóa đơn cũ, đơn vị tính, các loại bảng giá, nhà cung cấp.',
        ],
    ],
    'reset_defaults' => [CatalogWipe::class, 'defaults'],
];
