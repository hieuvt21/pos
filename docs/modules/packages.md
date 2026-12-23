# Module Packages (Gói của khách)

Gói combo / liệu trình khách đã mua. Mẫu gói nằm ở `ServiceCatalog`; module này giữ gói đã bán, buổi đã dùng. Phụ thuộc: Core, Customers, ServiceCatalog (chỉ qua Service công khai).

## Trang `/customer-packages`
Tìm khách (tên, SĐT, mã) → thấy mọi gói: Đang dùng / Đã kết thúc. Mỗi dịch vụ có nút **Dùng** → chọn nhân viên thực hiện (bắt buộc) → xác nhận là trừ buổi. Sau khi trừ có thanh **Hoàn tác** nhanh. Có Lịch sử, **Bán gói**, **Thu nợ**.

## Quy tắc
- **Bán gói ở trang này lập hóa đơn HD thật** (từ 22/12/2026, qua `Contracts\SellsPackages` do Sales cài đặt, xem `sales.md`). Gói bán trước đó (`sale_id` rỗng) giữ nguyên, hiện trong trang Hóa đơn theo mã GK.
- Giá bán = giá gói − giảm giá (số tiền hoặc %, cần quyền `customer_packages.discount`). Thu thiếu thì phần còn lại thành công nợ. Một phương thức thanh toán mỗi lần bán.
- `total_spent` của khách cộng giá sau giảm. Hoa hồng bán tính trên giá sau giảm, hoa hồng dùng tính trên giá lẻ dịch vụ; cả hai được chụp lại lúc bán/dùng.
- Hạn dùng tính từ ngày mua theo tháng hoặc ngày của mẫu gói (chụp vào `customer_packages.validity_months` / `validity_days`), dùng được đến hết ngày cuối: mua 16/12 hạn 1 tháng dùng đến hết 16/01; mua 31/01 hạn 1 tháng đến hết 28/02 (`Core\Support\Validity`, cộng tháng không tràn). Trạng thái tính khi đọc (không cron): `active`, `warranty`, `closed`, `expired`, `cancelled`. Dùng hết buổi trước thì "Đã dùng hết" (kể cả sau đó qua hạn); quá hạn mà còn buổi thì "Hết hạn", không trừ buổi được.
- Dùng hết mọi dịch vụ (đều có số lần) thì gói kết thúc, mở bảo hành nếu mẫu có. Hoàn tác thì mở lại.
- Sổ dùng `customer_package_uses` chỉ thêm; hoàn tác là dòng đảo. Người bấm hoàn tác được trong 10 phút; sau đó cần `customer_packages.adjust` (quản lý).
- Bán và trừ buổi có `idempotency_key` (bấm đúp không trừ hai lần), khóa dòng trong transaction.

## API công khai
`PackageService::issue(array)`, `consume(...)`, `undo(...)`, `forCustomer($id)`, `history(...)`. POS gọi `issue` với `sale_id`, kèm `list_price` khi bán cao hơn giá mẫu (sửa giá trong giỏ).

`Services\PackageReport` (chỉ đọc, cho trang Cửa hàng): chỉ tính gói bán **trực tiếp** ở trang này (`sale_id` null, theo `purchased_at`; gói bán qua POS đã nằm trong hóa đơn) và tiền hoàn khi hủy (theo `cancelled_at`): `totals`, `series`, `payments`, `staff` (doanh số + hoa hồng bán theo `sold_by`, buổi làm + hoa hồng làm theo `customer_package_uses`, dòng hoàn trừ lại), `buyerIds`, `customersBoughtBefore`, `customerSpending`, `usesCount`.

## Quyền
`customer_packages.view|sell|discount|use|adjust`. Manager đủ; cashier xem/bán/dùng. Thu nợ dùng `customers.debt`.

## Bước B2
- **Bảo hành**: gói đã dùng hết còn hạn bảo hành thì nút Dùng thành **Bảo hành** (`useWarranty`). Chỉ ghi lịch sử (loại `warranty`), không trừ buổi, không hoa hồng, hoàn tác được như lượt dùng.
- **Gia hạn** (`extend($id, $quantity, $reason, $actorId, $unit = 'day')`, route nhận `quantity` + `unit` = `month` | `day`, quyền `customer_packages.adjust`): cộng tháng (tối đa 120) hoặc ngày (tối đa 3650) từ hạn cũ, hoặc từ hôm nay nếu đã quá hạn; gói quá hạn dùng lại được. Chỉ gói có hạn, chưa dùng hết, chưa hủy. Hộp thoại mặc định 1 tháng, hiện trước "Hạn mới"; sổ điều chỉnh ghi đơn vị (`customer_package_adjustments.unit`, dữ liệu cũ null = ngày), Lịch sử hiện "Gia hạn thêm N tháng/ngày".
- **Tặng buổi** (`grant`, `adjust`): cộng `total_qty` cho dịch vụ có số lần; gói đã dùng hết được mở lại. Gói đã quá ngày hết hạn vẫn tặng được (không chặn, vì gói đã dùng hết thì không Gia hạn được), hộp thoại cảnh báo phải bấm Gia hạn sau thì khách mới dùng được.
- **Hủy và hoàn tiền** (`cancel`, `adjust`: admin và quản lý): số tiền hoàn tự nhập từ 0 đến giá bán, có phương thức nếu hoàn > 0. Chi tiêu khách giảm đúng giá bán. Từ 16/12/2026 gói bán qua hóa đơn POS (`sale_id`) cũng hủy ở đây: hóa đơn giữ nguyên, giá gói là số khách trả cho dòng gói (đã cộng vào chi tiêu lúc thanh toán), tiền hoàn trừ doanh thu theo ngày hủy (`PackageReport::refunds` không lọc nguồn bán). Công nợ lúc mua không tự xóa; hoa hồng đã chốt giữ nguyên để báo cáo xử lý. Trạng thái `cancelled`, không dùng, không hoàn buổi được nữa.
- Gia hạn, tặng, hủy đều bắt buộc có lý do và ghi vào sổ `customer_package_adjustments` (chỉ thêm), hiện chung trong Lịch sử.
- Hết hạn: không hoàn tiền (quyết định đã chốt); quản lý gia hạn nếu muốn cho dùng tiếp.

## Bước B3
- **Huy hiệu menu** (`Support/PackageAlerts`): số gói còn dùng được mà hết hạn trong 7 ngày hoặc có dịch vụ còn 1 đến 2 buổi. Cache 5 phút, tự xóa khi gói thay đổi. Khi chưa chọn khách, trang hiện danh sách "Cần chú ý" (bấm Mở để vào khách).
- **Tab Gói trong chi tiết khách**: khung xem nhanh khách (module Khách hàng) hiện "Gói đang có" khi người xem có quyền `customer_packages.view`, lấy qua JSON `customer_packages.for_customer` (Khách hàng không phụ thuộc Packages, chỉ gọi URL ở giao diện).
- **Portal** (đã làm 23/12/2026, xem `portal.md`): dùng `PackageService::forCustomer($customerId)` để khách xem gói của chính mình; ngưỡng cần chú ý dùng chung `PackageAlerts`.

## Để sau
Xử lý công nợ khi hủy gói nếu cần; báo cáo hoa hồng bán và dùng gói (module Báo cáo); màn Bán hàng (POS) gọi `PackageService::issue`.

## Lịch hẹn (2026-12-11)
- **Đặt lịch nhắc sau khi dùng gói**: trừ buổi xong (không áp dụng bảo hành, gói còn buổi), trang hiện hộp thoại "Đặt lịch nhắc khách?" (cần quyền `appointments.manage` và có module Lịch hẹn). Ngày điền sẵn = hôm nay + "Nhắc lại sau" của mẫu gói (ngày hoặc tháng). Gửi tới route `appointments.store` từ giao diện, Packages không phụ thuộc Appointments ở server.
- `PackageService::forCustomer` trả thêm `remind` = `{qty, unit}` hoặc null (lấy từ mẫu qua `ServiceCatalogService::reminders`; trước 16/12/2026 là `remind_after_days`). Trang nhận thêm prop `today`.
- Nút tắt "Gói của khách" trên thanh trên (khóa `shortcuts` trong `module.php`).

## Hạn theo tháng và các cải tiến (16/12/2026)
- Migration `2026_12_16_400001`: `customer_packages.validity_months` (bản chụp lúc bán, chỉ để hiện), `customer_package_adjustments.unit`.
- `packageArray` / `forCustomer` trả thêm `validity_months`, `validity_label`, `expires_on` (ngày hết hạn 'Y-m-d', dùng thay `expires_at` khi hiện ngày để không lệch múi giờ máy), `sale_id`. Mẫu để bán (`templates`) có `validity_label` thay `validity_days`.
- Trang Gói của khách: thẻ gói có hóa đơn có nút **Hóa đơn** (cần `sales.view`); hộp thoại Hủy gói ghi chú hóa đơn giữ nguyên. Hộp thoại Gia hạn dùng `DurationInput` (Tháng | Ngày) + dòng "Hạn mới". Thông báo sau gia hạn ghi ngày hạn mới.
- Popup "Đặt lịch nhắc": ô ngày chỉ chọn được đến ngày hết hạn của gói (ngày gợi ý tự lùi về ngày hết hạn nếu vượt), gói hết hạn hôm nay thì không hỏi; câu hỏi ghi "Gói dùng được đến hết dd/mm/yyyy". Server Lịch hẹn cũng chặn (xem `appointments.md`).
- Chữ số ngày còn lại dùng chung `utils/validity.js` (`daysLeftLabel`: 0 = "hết hạn hôm nay").
- Chạy thử trên trình duyệt (máy tính, 768px, 375px): Gia hạn mặc định 1 tháng, "Hạn mới" đổi theo Tháng / Ngày; hộp Hủy gói bán qua POS; nút Hóa đơn mở đúng hóa đơn. Sửa: chân thẻ gói (`.gk-card-foot`) cho nút xuống dòng dưới giá khi không đủ chỗ (trước đó giá bị ép hẹp, "₫" rơi xuống dòng riêng).

## Bảo hành và nhắc lại theo tháng (16/12/2026, đợt 2)
- Migration `2026_12_16_400002`: `customer_packages.warranty_months`. Lúc bán chụp bảo hành của mẫu: theo tháng thì `warranty_months`, `warranty_days` = null (và ngược lại).
- Dùng hết gói: `warranty_until = Validity::until(lúc dùng hết, warranty_days, warranty_months)` (dùng hết 31/01, bảo hành 1 tháng → hết 23:59:59 ngày 28/02). Gói cũ theo ngày vẫn chạy như trước.
- `packageArray` trả thêm `warranty_months`, `warranty_label` ("3 tháng" / "10 ngày" / null); hộp thoại Bán gói và thẻ gói hiện `warranty_label`. Prop `templates` của trang có `warranty_label` thay `warranty_days`.
- Popup "Đặt lịch nhắc": gợi ý đầu là "{N tháng / N ngày} (theo gói)" (đổi ra số ngày từ hôm nay bằng `daysAfter` ở `utils/validity.js`), rồi 7 / 14 / 30 ngày (bỏ trùng).
- Test trong `CustomerPackageTest` (bảo hành theo tháng, gói cũ theo ngày, không nhận cả hai đơn vị, quá 120 tháng, `warranty_label` của mẫu).

## Thông báo (16/12/2026 (đợt 5))
`Packages\Support\PackageNotices`: **Khách mua combo / liệu trình** (`package.sold`, khi `issue`), **Khách dùng buổi** (`package.used`, khi `consume`, mặc định chỉ nhóm Telegram), **Hủy gói / hoàn tiền** (`package.cancelled`), quyền `customer_packages.view`. **Gói sắp hết hạn** (`package.expiring`, theo giờ, mặc định 08:00, gói còn buổi hết hạn trong 7 ngày, mỗi ngày một tin) qua `schedules` => `PackageNotices::run`.

## Xóa dữ liệu (18/12/2026, đợt 16)
`Packages\Support\PackageWipe`: mục ẩn **Gói của khách**, xóa kèm khi xóa Khách hàng, Dịch vụ hoặc Bán hàng. Khai ở khóa `wipe` trong `module.php`, xem `docs/modules/core.md`.

## Loại cửa hàng (18/12/2026, đợt 18)
Cả module thuộc công tắc **Combo & liệu trình** (khóa `packages`): tắt thì ẩn trang, chặn đường dẫn, ngừng thông báo và nhắc hạn; gói của khách vẫn còn trong dữ liệu. `PackageAlerts::inUse()` đếm gói còn hiệu lực hoặc còn bảo hành để hỏi trước khi tắt.

## Hóa đơn, tìm khách, lịch sử (22/12/2026)
- `Services\PackageActivity` (chỉ đọc, cho trang Hóa đơn): `timeline($f)` (Query Builder kind, id, happened_at, amount để ghép UNION), `counts($f)`, `rows($ids)`, `forPackages($ids)`, `detail($id)`. "Lần thứ mấy" đếm theo từng dịch vụ của gói, riêng dùng và bảo hành, theo `used_at`; dùng 2 buổi một lúc ghi "lần 2-3"; hoàn tác thì đánh số lại.
- `PackageService::countsFor($customerIds)` = {combo, course, ended}: ô tìm khách ghi "Đang dùng 2 combo, 1 liệu trình · đã kết thúc 3 gói" / "Đã kết thúc 1 gói" / "Chưa có gói" ("đang dùng" gồm cả gói còn bảo hành).
- Lịch sử gói chỉ ghi **Thực hiện** (dòng gia hạn, tặng, hủy, hoàn tác là người bấm), không còn "ghi: ...". Server vẫn lưu `recorded_by` để tính quyền hoàn tác 10 phút.
- Bỏ chữ "qua hóa đơn" ở thẻ gói và thông báo. Nút dưới thẻ gói xếp lưới đều, cao 44px. Ô "Sau N ngày" (`DateAfterPicker`) không còn tràn đè chữ "ngày".
- `PackageReport::direct` chỉ còn tính các gói bán trước 22/12/2026; gói mới nằm trong hóa đơn nên doanh thu không bị tính hai lần.
