# Module Appointments (Lịch hẹn)

Đặt lịch hẹn cho khách: khách + ngày (bắt buộc) + giờ (tùy chọn) + một hoặc nhiều dịch vụ. Dịch vụ có thể là dịch vụ lẻ hoặc dịch vụ còn buổi trong combo / liệu trình của khách. **Không** có nhân viên, **không** có thời lượng, **không** gửi tin nhắn nhắc lịch (cPanel không có SMS / cron). Không trừ buổi gói: trừ buổi vẫn làm ở trang Gói của khách.

## Thư mục
```
app/Modules/Appointments/
  module.php                # quyền, vai trò mặc định, menu (nhóm Dịch vụ, sau Gói của khách), nút tắt trên thanh trên
  routes.php
  Http/Controllers/AppointmentController.php
  Models/{Appointment,AppointmentItem}.php
  Services/AppointmentService.php
  Support/AppointmentCounter.php   # số lịch hôm nay cho nút "Lịch hẹn" trên thanh trên
  Database/migrations/2026_12_11_200002_create_appointments_tables.php
  Resources/js/Pages/Appointments/{Index.vue, appointments.css}
tests/Feature/Appointments/AppointmentTest.php
```
Dùng chung (ngoài module): `resources/js/Components/DateAfterPicker.vue` (chọn ngày trên lịch hoặc "sau N ngày"), `resources/js/utils/date.js`, `resources/js/utils/primevueLocale.js` (lịch PrimeVue tiếng Việt).

## Bảng dữ liệu
| Bảng | Cột chính | Ghi chú |
|---|---|---|
| `appointments` | `code` (LH), `customer_id`, `date`, `time` (null = chưa hẹn giờ), `status` (booked / arrived / cancelled), `source` (staff / package_use / portal), `note`, `created_by`, `arrived_at/by`, `cancelled_at/by`, `cancel_reason` | "Lỡ hẹn" (`missed`) không lưu, tính khi đọc |
| `appointment_items` | `appointment_id`, `service_id`, `service_name` (chụp), `customer_package_id`, `package_name` (chụp), `position` | Không có timestamps |

Cột mới ở module khác: `service_packages.remind_after_days` (ServiceCatalog, migration `2026_12_11_200001`; từ 16/12/2026 có thêm `remind_after_months`): thời gian gợi ý hẹn khách quay lại sau mỗi lần dùng gói.

## Quy tắc nghiệp vụ
- Ngày hẹn từ hôm nay đến tối đa 730 ngày tới (`MAX_DAYS_AHEAD`). Sửa lịch đã qua ngày thì được giữ nguyên ngày cũ, không đổi sang ngày quá khứ khác.
- Ít nhất 1 dịch vụ, tối đa 20. Dịch vụ lẻ phải đang bán (khi sửa thì giữ được dịch vụ đã ngừng bán có sẵn trong lịch). Dịch vụ từ gói phải thuộc gói còn dùng được của đúng khách đó, còn buổi, và **ngày hẹn không sau ngày gói hết hạn** (lỗi ở ô Ngày hẹn: "Gói ... hết hạn ngày dd/mm/yyyy ..."; áp dụng cả khi sửa). Form báo ngay khi chọn ngày quá hạn gói; ô chọn nhanh từ gói hiện "còn N ngày" / "hết hạn hôm nay".
- Trạng thái: Chờ đến → Đã đến; Chờ đến → Đã hủy (bắt buộc lý do); Đã đến / Đã hủy → "Mở lại" về Chờ đến. Chỉ lịch chờ đến (kể cả lỡ hẹn) mới sửa được.
- Lịch chờ đến mà ngày đã qua hiện "Lỡ hẹn" (không cron, giống cách tính hạn gói).
- Trang mặc định là hôm nay; lịch có giờ xếp theo giờ, chưa hẹn giờ xếp cuối, lịch đã hủy xếp cuối cùng. Lịch tháng có chấm ở ngày có lịch (không tính lịch hủy).
- Form đặt lịch: tìm khách (gõ 4 số cuối SĐT được), nút "Khách mới" (họ tên + SĐT, cần quyền `customers.create`), chọn nhanh dịch vụ còn buổi trong gói, dịch vụ lẻ, ngày (chọn trên lịch hoặc "sau N ngày", có nút nhanh theo gói / 7 / 14 / 30), giờ, ghi chú. Khách đã có lịch sắp tới thì hiện cảnh báo (không chặn).
- **Sau khi trừ buổi** ở trang Gói của khách (không áp dụng lượt bảo hành, gói còn buổi): hiện hộp thoại "Đặt lịch nhắc khách?", điền sẵn ngày = hôm nay + "Nhắc lại sau" của mẫu gói (theo ngày hoặc tháng, nếu có). Chọn Có thì tạo lịch `source = package_use` cho đúng dịch vụ của gói. Hộp thoại chỉ hiện khi người dùng có quyền `appointments.manage` và module có route `appointments.store` (Packages không phụ thuộc Appointments ở phía server).
- Nút "Lịch hẹn" trên thanh trên có số lịch hôm nay (không tính lịch hủy), cache 5 phút theo ngày, xóa khi có thay đổi.

## Route & màn hình
| Route name | URL | Quyền | Trang Vue |
|---|---|---|---|
| `appointments.index` | GET `/appointments?date=` | `appointments.view` | `Appointments/Index` |
| `appointments.month` | GET `/appointments/month?month=YYYY-MM` | `appointments.view` | JSON số lịch theo ngày |
| `appointments.customers` | GET `/appointments/customers?q=` | `appointments.view` | JSON gợi ý khách |
| `appointments.customers.store` | POST `/appointments/customers` | `appointments.manage` + `customers.create` | JSON khách mới |
| `appointments.customer_options` | GET `/appointments/customers/{id}?except=` | `appointments.view` | JSON gói còn buổi + lịch sắp tới |
| `appointments.store` | POST `/appointments` (`redirect=index` để về ngày vừa hẹn, không thì quay lại trang trước) | `appointments.manage` | |
| `appointments.update` | PUT `/appointments/{id}` | `appointments.manage` | |
| `appointments.arrive` / `cancel` / `reopen` | POST `/appointments/{id}/...` | `appointments.manage` | |

Quyền: `appointments.view`, `appointments.manage`. Quản lý và thu ngân mặc định có cả hai.

Giao diện: tiêu đề ngày là "Hôm nay / Ngày mai / Hôm qua" (dòng dưới là ngày đầy đủ), ngày khác thì ngày đầy đủ kèm "Sau N ngày nữa" / "N ngày trước". Máy tính bảng / điện thoại: lịch tháng ẩn sau nút "Chọn ngày", chọn ngày xong tự đóng. Giờ hẹn dùng `Components/TimeSelect.vue` (danh sách 24 giờ, 06:00–22:00 mỗi 15 phút, gõ "930" / "9:30" để lọc), không dùng `<input type="time">` vì trình duyệt hiện SA/CH theo máy và khó gõ trên máy tính bảng.

## Nút tắt trên thanh trên (Core)
Khóa `shortcuts` trong `module.php` của module bất kỳ: `['label', 'icon', 'route', 'match', 'can', 'order', 'dark' => bool, 'badge' => [Class::class, 'method'], 'badge_label']`. `ModuleRegistry::shortcuts($user)` lọc theo quyền, chia sẻ qua prop `shortcuts`, `AppShell` vẽ. Hiện có: POS (Sales, order 10, nền màu chủ đề), Gói của khách (Packages, 20), Lịch hẹn (Appointments, 30, có số). Điện thoại chỉ hiện biểu tượng + số.

## API công khai (module khác được gọi)
- `AppointmentService::create(array $data, ?int $actorId)`: đặt lịch (Portal dùng `source = portal` khi duyệt yêu cầu của khách).
- `update`, `arrive`, `cancel`, `reopen`, `forDate`, `monthCounts`, `upcomingForCustomer`, `packageOptions($customerId)` (mỗi gói có `expires_on` 'Y-m-d', null = không hạn), `toArray`.
- Cho Portal: `forCustomer($customerId, $limit)` (lịch của khách, dòng gọn không có ghi chú), `times($ids)` (`[id => {date, time}]`), `checkRequest($customerId, $date, $time, $items, $maxDaysAhead)` (kiểm tra ngày giờ, dịch vụ trong gói của yêu cầu khách gửi, trả các dòng đã chụp tên).
- `Support\AppointmentCounter::today()` / `forget()`.

## Phụ thuộc
- Dùng: Core (`DocumentNumber` loại `appointment`, `StaffDirectory`), Customers (`CustomerService::find|search|briefs|quickCreate`), ServiceCatalog (`ServiceCatalogService::find|findSellable|search`), Packages (`PackageService::forCustomer`, có thêm `remind` = `{qty, unit}`).
- Được dùng bởi: trang Gói của khách (chỉ gọi route `appointments.store` từ giao diện); Portal (duyệt yêu cầu của khách, xem `portal.md`).

## Lịch sử
- 2026-12-11: tạo module (đặt / sửa / hủy / đã đến / mở lại, chọn nhanh từ gói, khách mới, lịch tháng có chấm), popup đặt lịch nhắc sau khi dùng gói, ô "Nhắc lại sau (ngày)" ở mẫu Combo / Liệu trình, nút tắt trên thanh trên có số lịch hôm nay, lịch PrimeVue tiếng Việt.
- 2026-12-11 (chạy thử trên trình duyệt, máy dev): đặt lịch (chọn khách theo 4 số cuối SĐT, dịch vụ lẻ, "sau 7 ngày"), sửa giờ, hủy có lý do, mở lại, đã đến, số đếm trên thanh trên, popup nhắc sau khi trừ buổi (gợi ý 21 ngày theo gói → lịch nguồn `package_use` gắn gói), chọn nhanh từ gói, khung điện thoại 375px: đều chạy đúng. Sửa sau khi thử: ô giờ đổi sang `TimeSelect`; tiêu đề ngày không lặp "Thứ sáu" hai lần; lịch tháng tự đóng sau khi chọn ngày (máy tính bảng / điện thoại); nút "Đổi khách" không gãy dòng; dòng đếm dịch vụ ghi rõ "từ gói" / "lẻ"; nhãn "Chọn dịch vụ" thừa được ẩn khi khách không có gói; chữ "ghi:" ở dòng đã đến đổi thành "… ghi nhận".
- 2026-12-16: lịch dùng gói phải hẹn trong hạn gói (`resolveItems` nhận ngày hẹn, kiểm tra với `expires_on` của gói); `packageOptions` trả thêm `expires_on`; form báo lỗi ngay ở ô Ngày hẹn; sửa chữ "còn 0 ngày" thành "hết hạn hôm nay" (`utils/validity.js`). Popup nhắc ở trang Gói của khách giới hạn ngày đến hạn gói.
- 2026-12-16 (chạy thử trên trình duyệt): chọn ngày sau hạn gói thì form báo ngay, bấm Đặt lịch thì server chặn (không tạo lịch). Sửa: lỗi ngày của server còn treo dù đã chọn ngày hợp lệ → `form.clearErrors('date')` khi đổi ngày (watch `form.date`) và khi chọn / bỏ dịch vụ từ gói.
- 2026-12-16 (đợt 2): "Nhắc lại sau" của mẫu gói có thể theo tháng. `packageOptions` trả `remind` = `{qty, unit}` hoặc null (thay `remind_after_days`); gợi ý ngày trong form hiện "1 tháng (theo gói)" rồi 7 / 14 / 30 ngày (bỏ trùng), đổi ra ngày bằng `daysAfter` (cộng tháng không tràn). Chạy thử: khách có gói nhắc 1 tháng, hôm nay 16/12/2026 → gợi ý ra 16/01/2027 (sau 31 ngày). Test trong `AppointmentTest`.
- 16/12/2026 (đợt 5): **thông báo.** `Appointments\Support\AppointmentNotices`: lịch hẹn mới / đổi / hủy (`appointment`, quyền `appointments.view` + người tạo lịch, trừ người thao tác; `AppointmentService::update` nhận thêm `$actorId`). **Nhắc lịch hẹn** (`appointment.reminder`, theo giờ): danh sách lịch hôm nay lúc 07:00 (lịch còn lại trong ngày) + nhắc trước giờ hẹn 60 phút (lịch có giờ), chỉ gửi nhân viên, không gửi khách (#41).
- 23/12/2026: lịch từ yêu cầu của khách (`source = portal`) ghi "Khách yêu cầu" và "Duyệt bởi ..." thay cho "Đặt bởi ...".

## Xóa dữ liệu (18/12/2026, đợt 16)
`Appointments\Support\AppointmentWipe`: mục **Lịch hẹn**, cũng bị xóa kèm khi xóa Khách hàng. Khai ở khóa `wipe` trong `module.php`, xem `docs/modules/core.md`.

## Loại cửa hàng (18/12/2026, đợt 18)
- Tắt được ở Loại cửa hàng (khóa `appointments`); mẫu Bán lẻ vẫn bật. `AppointmentCounter::inUse()` đếm lịch sắp tới để hỏi trước khi tắt.
- Khi tắt **Combo & liệu trình**: vẫn phải chọn ít nhất một dịch vụ, chỉ mất phần chọn nhanh từ gói (`packageOptions()` trả rỗng). Lịch cũ đã gắn gói vẫn sửa được và giữ gói; không gắn gói mới.
