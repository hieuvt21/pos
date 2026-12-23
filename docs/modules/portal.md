# Module Portal (Trang khách hàng)

Khách được cửa hàng cho phép thì đăng nhập bằng số điện thoại ở `/portal/login` để xem hóa đơn, combo / liệu trình, công nợ, hạng, lịch hẹn **của chính mình** và gửi yêu cầu đặt lịch. Nhân viên duyệt yêu cầu ở Dịch vụ → Yêu cầu đặt lịch, duyệt xong tự thành lịch hẹn. App **không** nhắn tin cho khách (#41): khách xem kết quả ngay trên trang của mình. Bật đăng nhập cho khách, đặt lại mật khẩu nằm ở module Customers (`CustomerLogin`).

## Thư mục
```
app/Modules/Portal/
  module.php                # quyền booking_requests.manage, thông báo, menu có số, app `portal`, features, wipe
  routes.php                # /portal/* (guard customer) và /booking-requests/* (nhân viên)
  Http/Middleware/PortalAccess.php   # còn được phép, mật khẩu tạm còn hạn, đã đổi mật khẩu; chia sẻ prop `portal`
  Http/Controllers/{PortalLogin,PortalPassword,Portal,PortalBooking,BookingRequest}Controller.php
  Models/{BookingRequest,BookingRequestItem}.php
  Services/CustomerPortal.php        # dữ liệu cho trang khách, chỉ chép khóa khách được xem
  Services/BookingRequestService.php # gửi, rút, duyệt, từ chối
  Support/{BookingRequestCounter,BookingRequestNotices,BookingRequestWipe}.php
  Resources/js/Pages/Portal/{Login,Password,Home,Packages,Purchases,Bookings}.vue, portal.css (tiền tố pt-)
  Resources/js/Pages/BookingRequests/Index.vue, requests.css (tiền tố br-)
resources/js/Layouts/PortalShell.vue        # khung trang khách; điện thoại có thanh mục dưới cùng
resources/js/Components/PackagePicker.vue   # chọn dịch vụ còn buổi trong gói (khách gửi và nhân viên duyệt)
tests/Feature/Portal/{PortalTest,BookingRequestTest}.php
```

## Bảng dữ liệu
| Bảng | Cột chính | Ghi chú |
|---|---|---|
| `booking_requests` | `customer_id`, `date`, `time` (null = giờ nào cũng được), `note`, `status` (pending / approved / rejected / cancelled), `reject_reason`, `handled_by`, `handled_at`, `appointment_id` | cancelled = khách tự rút |
| `booking_request_items` | `booking_request_id`, `service_id`, `service_name` (chụp), `customer_package_id`, `package_name` (chụp) | Không có timestamps |

## Quy tắc nghiệp vụ
- **Tách hẳn nhân viên:** guard `customer`, không dùng quyền `can:`. Mọi truy vấn lấy theo `$request->user('customer')->id`; hóa đơn, yêu cầu của khách khác trả 404. Trang khách không nhận menu, quyền hay tài khoản nhân viên trong prop chung.
- **Không lộ thông tin nội bộ:** `CustomerPortal` và `Sales\Services\CustomerPurchases` liệt kê từng khóa trả ra; không có ghi chú nội bộ, hoa hồng, nhân viên, giá vốn. Thêm khóa mới phải ghi rõ ở đó, không trả nguyên mảng của module khác. Ghi chú nhân viên sửa lúc duyệt không hiện cho khách.
- **Mật khẩu:** cấp hoặc đặt lại là `123456`, hết hạn sau 24 giờ, đăng nhập xong phải đổi (#131, xem `core.md`). Mật khẩu mới tối thiểu 6 ký tự, không được là `123456` hay chính số điện thoại.
- **Sai mật khẩu:** 5 lần / phút cho một số, 30 lần / 10 phút cho một địa chỉ mạng (`LoginThrottle`).
- **Tắt đăng nhập, đặt lại mật khẩu, bỏ số điện thoại hoặc xóa khách:** mọi máy của khách bị thoát ngay lần mở trang kế tiếp.
- **Gửi yêu cầu:** chọn dịch vụ còn buổi trong gói của mình và / hoặc viết ghi chú (phải có ít nhất một trong hai), ngày mong muốn (hôm nay đến 180 ngày tới, không sau ngày gói hết hạn), giờ tùy chọn. Tối đa 5 yêu cầu chờ duyệt mỗi khách. Còn chờ thì rút lại được.
- **Duyệt:** hộp duyệt điền sẵn ngày giờ, dịch vụ, ghi chú khách gửi; sửa được, thêm được dịch vụ lẻ; báo nếu khách đã có lịch sắp tới. Bấm Duyệt tạo lịch hẹn `source = portal` trong cùng transaction. Yêu cầu chỉ có ghi chú thì phải chọn dịch vụ. **Từ chối** phải có lý do, khách đọc được. Hai người bấm cùng lúc thì chỉ người đầu được.
- Khách thấy "Cửa hàng hẹn: ..." khi ngày giờ được duyệt khác lúc xin.

## Route & màn hình
| Route name | URL | Quyền | Trang Vue |
|---|---|---|---|
| `portal.login` / `portal.login.store` | GET, POST `/portal/login` | khách chưa đăng nhập | `Portal/Login` |
| `portal.logout` | POST `/portal/logout` | khách | |
| `portal.password.edit` / `update` | GET, PUT `/portal/password` | khách | `Portal/Password` |
| `portal.home` | GET `/portal` | khách | `Portal/Home` |
| `portal.packages` | GET `/portal/packages` | khách | `Portal/Packages` |
| `portal.purchases` / `.show` | GET `/portal/purchases`, `/portal/purchases/{sale}` | khách | `Portal/Purchases`, JSON chi tiết |
| `portal.bookings` / `.store` / `.cancel` | GET, POST `/portal/bookings`, POST `/portal/bookings/{id}/cancel` | khách | `Portal/Bookings` (`?new=1` mở sẵn form) |
| `booking_requests.index` | GET `/booking-requests` | `booking_requests.manage` | `BookingRequests/Index` |
| `booking_requests.options` / `approve` / `reject` | GET, POST, POST `/booking-requests/{id}/...` | `booking_requests.manage` | |

Quyền `booking_requests.manage` **không vai trò nào có sẵn**: chỉ quản trị viên, giao thêm ở Vai trò & quyền. Thông báo `booking_request` (chuông, đẩy, Telegram mặc định bật) gửi người có quyền này.

Cài app: khách "Thêm vào màn hình chính" từ trang của mình thì app mở thẳng `/portal`, tên và logo theo app chính (`like_main` ở khóa `apps`, xem `core.md`).

## Tính năng bật / tắt
Tắt **Lịch hẹn**: ẩn trang Lịch hẹn của khách và trang duyệt. Tắt **Combo & liệu trình**: ẩn trang Gói. Khách vào đường dẫn cũ thì về trang chủ của khách kèm lời nhắn.

## API công khai (module khác được gọi)
Chưa có module nào dùng.

## Phụ thuộc
- Dùng: Customers (`CustomerLogin`, `CustomerService`), Packages (`PackageService`, `PackageActivity`), Sales (`CustomerPurchases`), Appointments (`AppointmentService`), ServiceCatalog, Core.
- Được dùng bởi: trang Khách hàng chỉ dùng địa chỉ `portal.login` để ghi trong hộp Thông tin đăng nhập.

## Lịch sử
- 23/12/2026: tạo module (quyết định #131, #132, #133). Chạy thử cả vòng trên trình duyệt với dữ liệu giả ở 375, 768 và 1440px: bật đăng nhập → đổi mật khẩu → gửi yêu cầu → duyệt → có trong Lịch hẹn và trang của khách.
