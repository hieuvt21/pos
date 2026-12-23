# Module Customers (Khách hàng)

Phụ thuộc: Core. Port từ Almira, thêm xóa mềm, giới tính và đăng nhập cho khách (trang của khách ở module Portal, xem `portal.md`).

## Bảng
`customers`: code (KH-00001), name, sort_name, gender (male|female), avatar, phone (duy nhất, 10 số, có thể trống), address, occupation, note, birth_date / birth_year, total_spent, password, can_login, must_change_password, temp_password_expires_at, login_stamp, remember_token, last_login_at, soft delete. Model là tài khoản đăng nhập của guard `customer`.
Xóa khách (chỉ khi chưa có chi tiêu) sẽ đặt `phone = null` rồi xóa mềm để giải phóng số.

## API công khai (module khác chỉ gọi qua đây)
- `CustomerService::find($id)`, `search($term, $limit)`
- `CustomerService::addSpent($id, $amount)` / `subtractSpent($id, $amount)` (trong transaction hóa đơn / trả hàng)
- `CustomerForm` (form thêm / sửa đầy đủ, dùng ở trang Khách hàng và trang Bán hàng): `options()` {avatarPresets, occupations, defaultGender}, `create(Request)`, `update(Request, Customer)` (kiểm tra dữ liệu, cấp mã, ảnh đại diện), `defaultGender()`, `setDefaultGender()`. Lịch hẹn vẫn dùng `CustomerService::quickCreate` (họ tên + SĐT bắt buộc).
- Hạng và % giảm: `Core\Support\CustomerTiers::for($total_spent)`, `discountFor()`
- Công nợ: `debtBalance($id)`, `addDebt($id,$amount,$refType,$refId,$userId,$note)`, `receiveDebt($id,$amount,$method,$userId,$note)` (không thu quá số nợ), `debtEntries($id,$limit)`. Sổ `customer_debt_entries` chỉ thêm, có `balance_after`; số dư ở `customers.debt_balance`.
- `Customer::purchaseHistory()` hiện trả rỗng; module Sales thay phần thân.
- Báo cáo (trang Cửa hàng): `newCount($from, $to)` (khách tạo mới trong kỳ), `debtOverview($limit)` (tổng nợ, số khách nợ, khách nợ nhiều nhất).

## Quyền
`customers.view|create|update|delete|import|debt`. Mặc định: manager đủ, cashier xem/thêm/sửa/thu nợ (`debt`). Khách còn nợ hoặc đã mua thì không xóa được.

## Giao diện
- Danh sách bảng (máy tính) / thẻ (tablet, điện thoại), tìm theo tên-SĐT-mã / địa chỉ-ghi chú / năm sinh, lọc hạng, sắp xếp (kể cả sinh nhật sắp tới).
- Chọn giới tính: Nam gán ảnh `nam`, Nữ gán ảnh `nu` (`public/avatars/nam.svg`, `nu.svg`); chọn ảnh/tải ảnh khác thì không bị ghi đè. Bấm lại để bỏ chọn.
- **Giới tính chọn sẵn khi thêm khách** (24/12/2026, quyết định #136): đặt ở Bán hàng → Cài đặt bán hàng (setting `customer_form`), mặc định không chọn sẵn; chỉ áp dụng khi thêm mới, sửa khách thì giữ nguyên.
- Form thêm / sửa: `resources/js/Components/CustomerFormDialog.vue` (props `customer`, `prefill` {name, phone}, `options`, `save` trả Promise, `submitLabel`). Nút Lưu cố định ở đáy hộp.
- Nhập/xuất Excel (.xlsx, .csv) cần quyền `customers.import`.
- Khung chi tiết khách (`Partials/CustomerDetail.vue`) có liên kết "Xem các hóa đơn và mặt hàng đã mua" mở trang Hóa đơn lọc theo khách, mọi ngày (khi có `sales.view`; thêm 12/12/2026).

## Cho phép đăng nhập (23/12/2026, quyết định #131, #132)
- Công tắc **Cho phép đăng nhập** ở khung chi tiết khách, cần quyền `customers.login` (không vai trò nào có sẵn, chỉ quản trị viên; giao thêm ở Vai trò & quyền) và khách phải có số điện thoại. Bật hoặc đặt lại mật khẩu thì hỏi mật khẩu người bấm (#124), tắt thì không.
- Bật lần đầu: cấp mật khẩu `123456` dùng 24 giờ, hiện hộp **Thông tin đăng nhập** (trang đăng nhập, số điện thoại, mật khẩu, hạn dùng, nút Chép nội dung) để gửi khách. Tắt rồi bật lại mà khách đã tự đặt mật khẩu thì giữ mật khẩu đó.
- Tắt, đặt lại mật khẩu, bỏ số điện thoại hoặc xóa khách: mọi máy của khách bị thoát.
- `Services\CustomerLogin`: `enable`, `disable`, `reset`, `allowed`, `touch`, `state` (→ `{enabled, last_login, temp}`). Route `customers.login.update` (PUT `/customers/{id}/login`), `customers.login.reset` (POST `/customers/{id}/login/reset`). Prop `login` của từng khách là null khi người xem không có quyền.
- `CustomerService::lock($id)`: khóa dòng khách trong transaction (đếm yêu cầu đặt lịch).
- Test `tests/Feature/Customers/CustomerLoginTest.php`.

## Xóa dữ liệu (18/12/2026, đợt 16)
`Customers\Support\CustomerWipe`: mục **Khách hàng** (xóa khách + công nợ, kéo theo lịch hẹn và gói) và mục ẩn `customer_debts` (chạy kèm khi xóa Bán hàng: xóa sổ nợ, chi tiêu và số nợ về 0). Khai ở khóa `wipe` trong `module.php`, xem `docs/modules/core.md`.
