# Module Chấm công (Attendance)

Nhân viên tự chấm công bằng điện thoại riêng (đã đăng nhập). Mỗi lần bấm ghi **giờ server** và **vị trí GPS** lúc bấm; app **không chặn**, chỉ phân loại:
- trong bán kính cửa hàng → **Tại cửa hàng**;
- ngoài bán kính (kể cả trừ sai số GPS) → **Công tác** (vẫn tính công);
- không có vị trí / GPS kém / cửa hàng chưa cài vị trí → **Chưa rõ vị trí**.

Quản lý xem lại và sửa được: từ chối lượt bấm nhầm (bắt buộc lý do, vẫn giữ bản ghi), chuyển tại cửa hàng ↔ công tác, sửa giờ, thêm công bằng tay. Mọi lần sửa ghi vào lịch sử của lượt. Không làm: tính lương, nghỉ phép (làm sau).

## Thư mục
```
app/Modules/Attendance/
  module.php, routes.php, AttendanceServiceProvider.php   # Gate `attendance.board`
  Models/{AttendanceRecord,Shift,StaffSetting}.php
  Services/AttendanceService.php     # chấm vào/ra, thao tác quản lý, present(), gửi thông báo
  Services/AttendanceReport.php      # theo ngày, cần xem, bảng công tháng, dòng Excel
  Support/{AttendanceSettings,Geo}.php
  Http/Controllers/{Attendance,Board,Timesheet,Record,AttendanceSettings}Controller.php
  Database/migrations/2026_12_15_200001_create_attendance_tables.php
  Resources/js/Pages/Attendance/{Index,Board,Timesheet,Settings}.vue
  Resources/js/Pages/Attendance/Partials/{RecordLine,RecordActions,ManualDialog}.vue
  Resources/js/Pages/Attendance/{attendance.js,attendance.css}   # tiện ích GPS/khoảng cách, CSS tiền tố cc-
tests/Feature/Attendance/AttendanceTest.php
```

## Bảng dữ liệu
| Bảng | Cột chính | Ghi chú |
|---|---|---|
| `attendance_shifts` | name, start_time, end_time, workday (số công), position, is_active | Ca làm việc (kiểu theo ca). Ca qua đêm: end < start |
| `attendance_staff` | user_id (PK), mode, start_time, tracked | Cài đặt riêng; null = theo cài đặt chung. `tracked=false`: không hiện ở bảng công |
| `attendance_records` | user_id (null khi xóa người), user_name, work_date, mode, shift_* (chụp lại tên/giờ ca), workday, expected_start, check_in_at, in_lat/lng/accuracy/distance/place/note, check_out_at, out_*, place, late_minutes, early_minutes, worked_minutes, status (valid/rejected), source (self/manual), created_by, reviewed_by/at, review_note, history (json), ip, user_agent | Một lượt = một lần vào (và ra) |

Cài đặt chung lưu ở `Setting` khóa `attendance`: lat, lng, radius (m, mặc định 100), mode (daily/shift/hours), start_time, grace_minutes, allow_view_others, notify.

## Quy tắc nghiệp vụ
- **Ba kiểu chấm** (mặc định của cửa hàng, ghi đè theo nhân viên; đổi kiểu chỉ áp dụng cho lượt mới vì mỗi lượt lưu `mode`):
  - `daily`: một lần mỗi ngày = 1 công; trễ tính theo giờ vào.
  - `shift`: Vào ca / Ra ca theo ca đã khai báo; app tự gợi ý ca (trong khoảng 60 phút trước giờ bắt đầu đến giờ kết thúc, gần giờ bắt đầu nhất; không có thì ca sắp tới). Mỗi ca một lượt/ngày. Tính trễ, về sớm; công = số công của ca.
  - `hours`: Vào / Ra nhiều lượt mỗi ngày, cộng giờ làm. Trễ chỉ xét lượt đầu ngày.
- Trễ chỉ tính khi quá số phút cho phép (`grace_minutes`), và tính từ giờ vào chuẩn (trễ 15 phút, cho phép 10 → ghi 15).
- Vị trí đọc lúc bấm (cả lúc ra). Nơi làm việc của lượt = gộp vào + ra: công tác > chưa rõ > tại cửa hàng; nếu quản lý đã xác nhận tại cửa hàng thì giữ.
- **Quên chấm ra**: lượt chưa có giờ ra mà đã qua ngày → hiện "Quên chấm ra", giờ của lượt chưa được tính cho tới khi quản lý sửa giờ ra. Tính lúc đọc (không cần cron).
- "Cần xem" (31 ngày): lượt công tác, chưa rõ vị trí, quên chấm ra mà quản lý chưa xem. Xác nhận / đổi nơi / sửa giờ / từ chối đều đánh dấu đã xem.
- Từ chối: lượt không tính công nhưng vẫn giữ để đối chiếu; bỏ từ chối được.
- Chống bấm đúp: `Cache::lock('attendance.punch.<user>')` + transaction.
- Thông báo mỗi lần chấm (nếu bật `notify`): người có `attendance.view` (+ mọi người có `attendance.checkin` khi bật `allow_view_others`), trừ chính người chấm. Nội dung: tên, giờ, nơi + khoảng cách; dữ liệu kèm tọa độ để mở Google Maps. **Không đổi tọa độ thành địa chỉ** (không gửi vị trí nhân viên ra dịch vụ ngoài).
- GPS chỉ chạy trên trang https (hoặc localhost). Trình duyệt theo dõi vị trí tối đa 30 giây, giữ kết quả chính xác nhất, dừng sớm khi sai số ≤ 25 m.

## Route & màn hình
| Route name | URL | Quyền | Trang Vue |
|---|---|---|---|
| `attendance.index` | GET /attendance | `attendance.checkin` | `Attendance/Index` (nút lớn, khoảng cách tới cửa hàng, ca hôm nay, lịch sử tháng `?month=`) |
| `attendance.punch` | POST /attendance/punch | `attendance.checkin` (throttle 20/phút) | |
| `attendance.board` | GET /attendance/board?date= | Gate `attendance.board` | `Attendance/Board` (theo ngày, lọc, Cần xem, Thêm công) |
| `attendance.timesheet` | GET /attendance/timesheet?month= | Gate `attendance.board` | `Attendance/Timesheet` (Tổng hợp / Theo ngày 1..31, khung chi tiết) |
| `attendance.timesheet.user` | GET /attendance/timesheet/{user}?month= | Gate `attendance.board` | JSON các lượt của một người |
| `attendance.timesheet.export` | GET /attendance/timesheet/export?month= | Gate `attendance.board` | Excel `bang-cong-YYYY-MM.xlsx` |
| `attendance.records.store` / `.update` / `.review` | POST /attendance/records, PUT /attendance/records/{id}, POST /attendance/records/{id}/review | `attendance.manage` | Thêm công, sửa giờ, xác nhận/đổi nơi/từ chối/bỏ từ chối |
| `attendance.settings` (+ `.update`, `.shifts.*`, `.staff.update`) | /attendance/settings | `attendance.settings` | `Attendance/Settings` |

Gate `attendance.board` = có `attendance.view`, hoặc (bật `allow_view_others` và có `attendance.checkin`). Quyền mặc định: quản lý có cả 4; thu ngân, kho có `attendance.checkin`. Nút tắt "Chấm công" trên thanh trên.

## API công khai (module khác được gọi)
- Chưa có. Khi làm Lương: dùng `AttendanceReport::month($ym, $userIds)` (summary: days, workdays, minutes, late_count, late_minutes, away_days...).

## Phụ thuộc
- Dùng: Core (`Setting`, `StaffDirectory::idsCan|profiles`, `Notifier`, `Xlsx`).
- Được dùng bởi: chưa có.

## Lịch sử
- 15/12/2026: tạo module (chấm công GPS 3 kiểu, quản lý xử lý, thông báo trong app + đẩy, bảng công tháng + Excel, cài đặt). Chạy thử trên trình duyệt máy dev (GPS giả lập, 3 khổ màn hình): trễ/về sớm hiện dạng "13 giờ 32 phút"; trang Chấm công không lặp lượt hôm nay ở danh sách tháng; lưới Theo ngày tự cuộn tới hôm nay; Cài đặt riêng từng nhân viên chuyển thành thẻ ở khổ ≤1023px.
- 16/12/2026: app Chấm công cài riêng lên màn hình chính (`module.php` → `apps.attendance`; tên/ảnh ở Cài đặt chấm công, Setting `app_attendance`); gợi ý cài ở trang Chấm công.
- 16/12/2026 (đợt 4): khai loại thông báo `attendance` ở `module.php` (`notifications`) để chọn kênh ở Cài đặt > Thông báo (Telegram / email). `AttendanceService::notify` không còn thoát sớm khi không ai nhận trong app (Telegram / email vẫn gửi).
- 16/12/2026 (đợt 5): loại thông báo `attendance` khai thêm `can` = `attendance.view` (để Hồ sơ > Thông báo biết ai thấy loại này); người nhận vẫn theo Cài đặt chấm công.
