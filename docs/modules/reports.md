# Module Reports (trang Cửa hàng)

Trang chủ sau khi đăng nhập (`/dashboard`, menu Tổng quan > **Cửa hàng**): báo cáo tổng quát cửa hàng theo kỳ, kèm khối "Cần chú ý". Module **chỉ đọc**: không có bảng, không có migration; mọi số liệu lấy qua service công khai của module khác (không đọc Model của module khác).

## Thư mục
```
app/Modules/Reports/
  module.php                         # quyền reports.view, menu Tổng quan > Cửa hàng
  routes.php                         # GET /dashboard -> StoreController (route name 'dashboard')
  Http/Controllers/StoreController.php
  Services/StoreOverview.php         # gom số liệu, cache
  Resources/js/Pages/Reports/Store.vue, store.css (tiền tố ch-)
tests/Feature/Reports/StoreReportTest.php
```

## Hai chế độ
- **Đầy đủ** (quyền `reports.view`, mặc định quản lý; admin có mọi quyền): thanh chọn kỳ, 5 thẻ số liệu, biểu đồ, cơ cấu doanh thu, thanh toán, Cần chú ý, sản phẩm / dịch vụ / danh mục bán chạy, nhân viên, khách hàng, 8 hóa đơn gần đây.
- **Rút gọn** (không có `reports.view`, vd thu ngân): lời chào + số hóa đơn và tiền mình bán hôm nay (`SalesReport::sellerTotals`), nút mở POS, Cần chú ý, 5 hóa đơn gần đây của mình (nếu có `sales.view`).
- Khối Cần chú ý theo quyền từng module: Lịch hẹn hôm nay (`appointments.view`), Hàng cần nhập (`inventory.view`), Gói sắp hết (`customer_packages.view`), Công nợ khách (`reports.view` hoặc `customers.debt`). Không có quyền nào thì ẩn cả khối.

## Kỳ báo cáo (`Core\Support\Period`, thanh chọn kỳ `Components/PeriodBar.vue`)
| Kỳ | Khoảng | So với |
|---|---|---|
| `today` (mặc định) | hôm nay | hôm qua |
| `yesterday` | hôm qua | hôm kia |
| `7d` | 7 ngày tới hôm nay | 7 ngày trước đó |
| `month` | đầu tháng tới hôm nay | cùng số ngày đầu tháng trước (cắt theo độ dài tháng) |
| `last_month` | cả tháng trước | tháng trước nữa |
| `custom` (`from`, `to`) | tự chọn, đảo ngược thì đổi chỗ, không quá hôm nay, tối đa 366 ngày | cùng số ngày ngay trước |

Tham số sai thì về `today`. Biểu đồ nhóm theo giờ (1 ngày, hiện 7h-21h và mở rộng nếu có phát sinh ngoài giờ), theo ngày (≤ 62 ngày), theo tháng (dài hơn). Nhóm thời gian bằng `Core\Support\SqlDate::bucket` (MySQL `DATE_FORMAT`, sqlite `strftime`).

## Cách tính
- **Doanh thu thuần** = tổng hóa đơn POS (`sales.total`, theo `sold_at`) + gói bán trực tiếp ở trang Gói của khách (`customer_packages.price`, `sale_id` null, theo `purchased_at`) − tiền hàng trả (theo `returned_at`, kể cả hóa đơn kỳ trước) − tiền hoàn khi hủy gói (theo `cancelled_at`).
- **Số đơn** = số hóa đơn + số gói bán trực tiếp. **TB mỗi đơn** = (hóa đơn + gói trực tiếp) / số đơn (chưa trừ hàng trả).
- **Lãi gộp** = doanh thu thuần − thuế (thuần) − giá vốn (thuần, theo `sale_lines.cost_price` lúc bán). Chưa trừ hoa hồng và chi phí khác. **Chỉ gửi xuống khi có quyền `inventory.cost`** (thẻ, đường lãi trên biểu đồ, lãi từng sản phẩm).
- **Cơ cấu**: theo dòng hóa đơn (`line_total`, cộng thuế nếu giá chưa gồm thuế) trừ phần trả; nhóm Combo / liệu trình cộng gói bán trực tiếp và trừ tiền hoàn hủy gói. Có thể lệch vài đồng với doanh thu thuần do làm tròn hóa đơn.
- **Thanh toán**: `sale_payments` + `payment_method` của gói trực tiếp; dòng "Ghi nợ" = công nợ phát sinh trong kỳ; ghi riêng tiền đã hoàn lại khách.
- **Nhân viên**: doanh số theo `sale_lines.staff_id` (thiếu thì người bán), cộng gói bán trực tiếp (`sold_by`); hoa hồng bán trừ theo tỷ lệ hàng trả; buổi làm gói và hoa hồng làm gói theo `customer_package_uses` (đã trừ lượt hoàn). Top 10.
- **Khách hàng**: khách mới (theo `customers.created_at`); khách mua = khách trên hóa đơn hoặc mua gói trực tiếp; quay lại = trong số đó, đã mua (hóa đơn hoặc gói) trước kỳ; tỷ lệ đơn khách lẻ; top 5 chi tiêu (hóa đơn + gói trực tiếp − hàng trả).
- Ngày giờ so sánh bằng chuỗi `toDateTimeString()` (sqlite trong test). Mọi giờ là giờ Việt Nam (múi giờ app, quyết định #50) nên nhóm theo giờ / ngày làm thẳng trong SQL.

## Cache
Khóa `reports.store.{from}.{to}.{kỳ}.{có giá vốn}`; 2 phút nếu kỳ có hôm nay, 1 giờ nếu kỳ đã qua. Nút làm mới gửi header `X-Report-Fresh: 1` (hoặc `?fresh=1`) để tính lại; dùng header để địa chỉ trang không giữ cờ làm mới. Trang để mở tự tải lại phần hôm nay mỗi 5 phút khi tab đang hiện.

## Route & màn hình
| Route name | URL | Quyền | Trang Vue |
|---|---|---|---|
| `dashboard` | `/dashboard?period=&from=&to=` | đăng nhập (bản đầy đủ cần `reports.view`) | `Reports/Store` |

Tên route giữ `dashboard` vì Core chuyển hướng về đây sau đăng nhập / đổi mật khẩu (`User::homeRoute`, `PasswordController`).

## Giao diện
- Biểu đồ: `primevue/chart` (tự tải chart.js thành file riêng, chỉ tải ở trang này; `vite.config.js` trỏ `chart.js/auto` về `resources/js/utils/chart.js` để chỉ gói phần đang dùng). Cột = doanh thu thuần, đường = lãi gộp; chú thích viết bằng HTML ở đầu thẻ; nhiều mốc thì biểu đồ rộng hơn màn hình, cuộn ngang và cuộn sẵn về mốc gần nhất.
- Lưới 3 cột (biểu đồ chiếm 2 cột × 2 hàng), 2 cột ở ≤ 1023px, 1 cột ở ≤ 767px; thẻ số liệu 2 cột trên điện thoại (thẻ lẻ cuối chiếm cả hàng); nút chọn kỳ cuộn ngang và tự đưa nút đang chọn vào tầm nhìn; bảng nhân viên cuộn ngang.
- Mọi cách tính giải thích bằng `HelpTip`.

## API dùng từ module khác
- Sales: `SalesReport` (`totals`, `returnTotals`, `series`, `byType`, `payments`, `items`, `staff`, `buyerIds`, `customersBoughtBefore`, `walkinOrders`, `customerSpending`, `sellerTotals`, `recent`).
- Packages: `PackageReport` (`totals`, `series`, `payments`, `staff`, `buyerIds`, `customersBoughtBefore`, `customerSpending`, `usesCount`), `PackageAlerts::badge|list`.
- Customers: `CustomerService::newCount|debtOverview|briefs`. Catalog / ServiceCatalog: `categoriesOf`. Inventory: `StockAlerts::counts|items`. Appointments: `AppointmentService::forDate`. Core: `StaffDirectory::names`, `PaymentMethods`, `SqlDate`.

## Phụ thuộc
- Dùng: Core, Catalog, Inventory, Customers, ServiceCatalog, Packages, Sales, Appointments.
- Được dùng bởi: không.

## Lịch sử
- 2026-12-11: tạo module, thay trang "Bảng điều khiển" cũ của Core (bỏ phần Lối tắt). Đổi tên menu Hệ thống "Cửa hàng" thành "Thiết lập cửa hàng". Quyền mới `reports.view`. Test `StoreReportTest` (6 ca). Đã chạy thử trên trình duyệt (máy tính, máy tính bảng, điện thoại); sửa sau khi thử: thẻ Thanh toán tách riêng, biểu đồ chiếm 2 hàng, đếm khách mua gói trực tiếp, nút làm mới dùng header, chú thích biểu đồ, cuộn ngang trên điện thoại, lịch chọn kỳ tự đóng và điền sẵn kỳ đang xem.
- 2026-12-12: `Period` chuyển sang `Core\Support` (Sales cũng dùng), thêm kỳ Hôm qua; thanh chọn kỳ tách thành `Components/PeriodBar.vue` dùng chung. Tên nhân viên / khách / sản phẩm / dịch vụ bán chạy bấm được, mở trang Hóa đơn đã lọc theo kỳ đang xem (khi có `sales.view`).
- 16/12/2026 (đợt 5): **Tổng kết cuối ngày** (`daily.summary`, quyền `reports.view`, theo giờ, mặc định 21:00, nhóm Telegram + email chung): `Reports\Support\DailySummary` (doanh thu, số đơn, trả hàng, gói bán riêng, số lịch hẹn ngày mai), qua `schedules`.

## Loại cửa hàng (18/12/2026, đợt 18)
- Tắt **Combo & liệu trình**: bỏ nhóm "Combo / liệu trình" ở Doanh thu theo nhóm (kỳ nào có doanh thu gói thì vẫn hiện để cộng đủ tổng), bỏ Buổi làm, gói cần chú ý và dòng gói trong tổng kết ngày. Tắt **Lịch hẹn**: bỏ Lịch hẹn hôm nay và dòng lịch ngày mai. Tắt **Hoa hồng**: bỏ các cột hoa hồng.
- Khóa cache có kèm công tắc nên đổi loại cửa hàng là thấy ngay.
