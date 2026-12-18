# Module <Tên>

<Một đoạn: module làm gì, không làm gì.>

## Thư mục
```
app/Modules/<Ten>/
  module.php                # quyền, vai trò mặc định, menu, depends_on, features (nếu tắt được)
  routes.php                # không dùng closure; middleware auth + can:<quyền>
  <Ten>ServiceProvider.php  # tùy chọn: chỉ khi cần đăng ký riêng
  Http/{Controllers,Requests}/  Models/  Services/  Policies/
  Database/migrations/      # chỉ thêm mới, không sửa migration đã chạy
  Resources/js/Pages/<Tên trang duy nhất>/...
tests/Feature/<Ten>/
```

## Bảng dữ liệu
| Bảng | Cột chính | Ghi chú |
|---|---|---|

## Quy tắc nghiệp vụ
-

## Route & màn hình
| Route name | URL | Quyền | Trang Vue |
|---|---|---|---|

## Tính năng bật / tắt (chỉ khi module có phần tắt được theo Loại cửa hàng)
Khai ở `module.php`, nhiều module cùng góp vào một khóa được:
```php
'features' => [
    'packages' => [
        'label' => 'Combo & liệu trình',          // chỉ một module khai label, help, order
        'help' => 'Gồm những gì, hiện ở dấu ?',
        'order' => 10,
        'permissions' => ['customer_packages'],   // nhóm quyền bị ẩn khi tắt
        'routes' => ['customer_packages.*'],      // đường dẫn bị chặn khi tắt
        'in_use' => [[PackageAlerts::class, 'inUse']],  // ['tên thứ đang dùng' => số lượng], hỏi lại trước khi tắt
    ],
],
```
Việc theo giờ của tính năng: `'schedules' => [['feature' => 'packages', 'task' => [Class, 'method']]]`. Tính năng mới phải thêm hằng số và mẫu bật / tắt ở `Core\Support\Features`.

## API công khai (module khác được gọi)
- `Services\XxxService::method()`: mô tả

## Phụ thuộc
- Dùng: ...
- Được dùng bởi: ...

## Lịch sử
- <ngày>: ...
