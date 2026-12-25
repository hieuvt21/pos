# Module Tasks (Giao việc)

Giao nhân viên đi lắp đặt, giao hàng, bảo hành... từ hóa đơn hoặc nhập tay. Nhân viên nhận thông báo, bấm Nhận việc, làm xong bấm Hoàn thành; nhật ký công việc tự ghi theo ngày. Quyết định #145 – #155.

## Thư mục
```
app/Modules/Tasks/
  module.php                # quyền, menu (nhóm Nhân viên), thông báo, việc theo giờ, công tắc `tasks`, xóa dữ liệu
  routes.php
  TasksServiceProvider.php  # Gate `tasks.access` = có một trong ba quyền; bind `Sales\Contracts\AssignsTasks`
  Http/Controllers/{TaskController,TaskJournalController}.php
  Models/{Task,TaskStaff,TaskEvent,TaskPhoto}.php
  Services/TaskService.php  # mọi thao tác ghi (create, update, accept, decline, complete, cancel, reopen)
  Services/TaskQuery.php    # danh sách, chi tiết, việc của một hóa đơn; dạng mảng gửi cho giao diện
  Services/TaskJournal.php  # nhật ký: people() danh sách nhân viên, person() trang một người, sold() hóa đơn một ngày
  Support/{TaskAccess,TaskNotices,TaskCounter,TaskWipe,TaskPhotos}.php   # TaskPhotos: dọn ảnh cũ
  Support/JournalAccess.php     # ai xem được nhật ký của ai, nút "xem của nhau"
  Support/{SaleTaskAssigner,TaskRules}.php   # giao việc lúc thanh toán ở Bán hàng; luật kiểm tra form dùng chung
  Database/migrations/2026_12_25_100001_create_tasks_tables.php
  Resources/js/Pages/Tasks/{Index,Show,Journal,JournalPerson}.vue, journal.js, tasks.css
  Resources/js/Pages/Tasks/Partials/{TaskCard,TaskButtons,TaskStaffList,TaskDialogs,JournalSales}.vue
tests/Feature/Tasks/{TaskTest,TaskJournalTest,TaskPhotoCleanTest,SaleAssignTest}.php
```
Dùng chung (ngoài module): `Components/TaskAssignDialog.vue` (hộp Giao việc / Sửa việc), `Components/SaleTasks.vue` (việc của một hóa đơn), `utils/tasks.js`, `utils/shrinkImage.js` (thu nhỏ ảnh trên máy trước khi gửi).

## Bảng dữ liệu
| Bảng | Cột chính | Ghi chú |
|---|---|---|
| `tasks` | `code` (CV), `title`, `items` (json), `sale_id` + `sale_code`, `customer_id` + `customer_name/phone`, `address`, `date`, `time` (null = chưa hẹn giờ), `note`, `status`, `revision`, `created_by`, `completed_at/by`, `result_note`, `cancelled_at/by`, `cancel_reason`, `idempotency_key` | Khách, hàng, mã hóa đơn là bản chụp: xóa hóa đơn hoặc khách thì việc vẫn đọc được |
| `task_staff` | `user_id` + `user_name`, `status` (pending / accepted / declined), `assigned_at`, `accepted_at`, `declined_at`, `reason`, `worked` | `declined` có cả `accepted_at` = đã nhận rồi trả lại. `worked` chọn lúc Hoàn thành, null = chưa xong |
| `task_events` | `type`, `note`, `changes` ([{label, from, to}]), `user_name` | Lịch sử: ai, lúc nào, đổi gì |
| `task_photos` | `path`, `uploaded_by` | Ảnh ở `storage/app/private/private-uploads/tasks`, xem qua route `tasks.photo` |

## Quy tắc nghiệp vụ
- **Trạng thái** của việc tính từ trả lời của mọi người: có người nhận → Đã nhận; còn người chưa trả lời → Chờ nhận; ai cũng từ chối → Cần chọn người khác. Ngoài ra Đã xong, Đã hủy.
- **Giao cho chính mình** thì coi như đã nhận, không thông báo.
- **Hoàn thành:** một người đã nhận (hoặc người giao) bấm là xong cả nhóm. Lúc bấm chọn lại ai thật sự đã làm, đánh dấu sẵn người đã nhận, ít nhất 1 người. Kèm ghi chú và tối đa 5 ảnh.
- **Từ chối / Trả lại / Hủy** bắt buộc lý do. Đã từ chối thì việc rời danh sách của người đó; vẫn mở được từ thông báo hoặc nhật ký và bấm Nhận lại khi việc còn mở.
- **Sửa việc** (chỉ việc chưa xong): đổi giờ, địa chỉ, nội dung thì người đã nhận vẫn giữ "đã nhận". Người đã từ chối mà được chọn lại thì hỏi lại từ đầu; không chọn lại thì giữ dòng cũ làm bằng chứng. `revision` chặn hai người sửa đè nhau.
- **Mở lại** việc đã xong / đã hủy: ghi chú và ảnh lần trước còn đó, bấm Hoàn thành lần nữa thì chọn giữ ảnh nào.
- Ngày làm từ hôm nay tới 730 ngày; việc đã qua ngày vẫn sửa được phần khác mà giữ ngày cũ. Tối đa 20 người một việc.
- Hóa đơn đã trả hàng một phần thì chỉ lấy số lượng còn lại. Hóa đơn đã giao việc rồi thì hộp Giao việc nhắc, không chặn.
- Mọi thao tác khóa dòng `tasks` trước (`lockForUpdate`) nên hai người bấm cùng lúc không lệch.

## Quyền
| Quyền | Được làm | Vai trò mặc định |
|---|---|---|
| `tasks.work` | Nhận, từ chối, hoàn thành việc được giao; chỉ người có quyền này mới chọn được làm người làm | Quản lý, Thu ngân, Kho, Kỹ thuật |
| `tasks.assign` | Giao việc; sửa, hủy, mở lại, hoàn thành **việc mình giao** | Quản lý, Thu ngân |
| `tasks.view` | Xem mọi việc và nhật ký của mọi người, bật / tắt "Cho nhân viên xem nhật ký của nhau"; có thêm `tasks.assign` thì sửa được mọi việc | Quản lý |

`TaskAccess` là chỗ duy nhất quyết định ai thấy, ai sửa; danh sách, chi tiết, ảnh, việc của hóa đơn đều đi qua đó. Nhật ký của ai thì `JournalAccess` quyết định, từng việc trong nhật ký có mở được không vẫn hỏi `TaskAccess`. Việc của hóa đơn do người khác giao chỉ hiện số lượng ("Còn 1 việc do người khác giao").

## Route & màn hình
| Route name | URL | Quyền | Trả về |
|---|---|---|---|
| `tasks.index` | GET `/tasks?state=&scope=&staff=&q=` | `tasks.access` | `Tasks/Index` |
| `tasks.show` | GET `/tasks/{id}` | `tasks.access` | `Tasks/Show` |
| `tasks.photo` | GET `/tasks/{id}/photos/{photo}` | `tasks.access` | ảnh |
| `task_journal.index` | GET `/task-journal?period=` | `tasks.access` | `Tasks/Journal` (danh sách nhân viên); chỉ được xem của mình thì chuyển tới `task_journal.show` |
| `task_journal.show` | GET `/task-journal/{person}?period=&page=` | `tasks.access` + `JournalAccess::sees` | `Tasks/JournalPerson` |
| `task_journal.sales` | GET `/task-journal/{person}/sales?date=` | như trên | JSON hóa đơn tự bán trong ngày |
| `task_journal.share` | PUT `/task-journal/share` | `tasks.view` | quay lại trang |
| `tasks.form` | GET `/tasks/form?sale=` hoặc `?task=` | `tasks.assign` | JSON cho hộp Giao việc |
| `tasks.customers` | GET `/tasks/customers?q=` | `tasks.assign` | JSON gợi ý khách |
| `tasks.for_sale` | GET `/tasks/sales/{sale}` | `tasks.access` + `sales.view` | JSON {tasks, others} |
| `tasks.store`, `tasks.update` | POST, PUT | `tasks.assign` | JSON |
| `tasks.accept`, `tasks.decline` | POST `/tasks/{id}/...` | `tasks.work` | quay lại trang |
| `tasks.complete` | POST | `tasks.access` (người đã nhận hoặc người giao) | quay lại trang |
| `tasks.cancel`, `tasks.reopen` | POST | `tasks.assign` | quay lại trang |

Ngoài quyền ở route, service kiểm tra lại từng việc (`TaskAccess`).

- **Trang Công việc:** thẻ theo ngày, việc quá hẹn lên đầu; lọc trạng thái, Giao cho tôi / Tôi giao, nhân viên, tìm theo khách, địa chỉ, SĐT, mã. Lọc theo nhân viên ở "Đã xong" chỉ tính việc người đó thật sự đã làm. Số trên menu = việc đang chờ mình nhận.
- **Nhật ký công việc:** xem mục riêng bên dưới.
- **Bán hàng:** nút Giao việc trong hộp "Đã lập hóa đơn"; ô Nhân viên thực hiện ở phần thanh toán khi bật ở Cài đặt bán hàng (xem `sales.md`). **Hóa đơn:** khung Công việc ở trang chi tiết và panel xem nhanh (`SaleDetail.vue`).
- Chỉ đường mở Google Maps theo địa chỉ, Gọi khách là `tel:`. Ảnh được thu nhỏ ngay trên máy còn tối đa 1280px, dưới 250 KB và mất vị trí GPS trước khi gửi (`utils/shrinkImage.js`: giảm chất lượng 0,8 → 0,5 trước, còn nặng mới giảm kích thước); máy chủ chặn trên 400 KB (`TaskService::MAX_PHOTO_KB`). Đo trên Chromium với ảnh 4000x3000 nhiều chi tiết: 120 – 237 KB một ảnh, dưới 0,5 giây trên máy tính.

## Nhật ký công việc (quyết định #153, #154)
- **Danh sách nhân viên** (người xem được của mọi người): số xong / đang làm / hủy trong kỳ. Có cả người chưa có việc (đứng sau) và tài khoản đã xóa mà có dữ liệu trong kỳ. Bấm một người mở **trang riêng**: tổng số và việc từng ngày, 7 ngày một trang.
- **Ai xem được:** `tasks.view` xem tất cả. Người khác theo nút "Cho nhân viên xem nhật ký của nhau" (setting `tasks_settings.share_journal`, mặc định tắt). Tắt: vào thẳng trang của mình, mở của người khác bị 403; thu ngân cũng vậy, việc mình giao thì theo dõi ở trang Công việc. Bật: xem của mọi người nhưng việc không mở được (`TaskAccess`) thì chỉ là dòng chữ, server không gửi địa chỉ và SĐT khách.
- **Mốc:** được giao, nhận, từ chối, trả lại, xong, bị hủy, hẹn làm. Một việc hiện ở mọi ngày có hoạt động. "Xong" chỉ tính người thật sự làm.
- **Hóa đơn tự bán:** hóa đơn không có việc nào còn hiệu lực (việc đã hủy không tính) là việc đã xong của `sold_by`, ở giờ bán. Tính lúc đọc qua `Sales\Services\SellerJournal`, không tạo dòng trong `tasks`. Hóa đơn đã trả hết hàng thì không tính. Không hiện số tiền; link hóa đơn khi người xem có `sales.view`. Ngày có tới 3 hóa đơn thì hiện luôn, nhiều hơn thì gom một nhóm, bấm mới tải (tối đa 200).
- `{person}` là id tài khoản; tài khoản đã xóa thì `x` + mã băm của tên (việc có chụp tên), `x0` là nhóm hóa đơn của các tài khoản đã xóa (hóa đơn không chụp tên người bán).

## Thông báo
| Loại | Gửi cho | Khi nào |
|---|---|---|
| `task.assigned` | Người được giao | Việc mới, đổi lịch / nội dung, bị bỏ khỏi việc, hủy, mở lại |
| `task.response` | Người giao | Có người nhận, từ chối, trả lại, hoàn thành; hết người nhận |
| `task.reminder` | Người đã nhận hoặc chưa trả lời | Trước giờ hẹn 60 phút (việc có giờ) |
| `task.unaccepted` | Người giao | Giao 30 phút mà chưa ai nhận |

Luôn gửi đích danh qua `Notifier::send`, không gửi cho người vừa bấm. Hai loại nhắc theo giờ chạy qua `pos:notify`, chống trùng bằng `NotifyScheduler::once`; đổi giờ hẹn thì nhắc lại theo giờ mới.

## Tính năng bật / tắt
Công tắc **Giao việc** (`tasks`) ở Loại cửa hàng: Bán lẻ bật, Spa tắt. Tắt khi còn việc chưa xong thì hỏi lại. Tắt chỉ ẩn, không xóa dữ liệu.

## API công khai (module khác được gọi)
`Support\SaleTaskAssigner` cài đặt `Sales\Contracts\AssignsTasks` (Sales gọi qua `Sales\Support\SaleAssignment`, không gọi thẳng Tasks). Màn hình của Sales dùng component chung `SaleTasks`, `TaskAssignDialog`, tự gọi route JSON và tự ẩn khi không có quyền.

## Phụ thuộc
`Sales\Services\SaleService::brief()` (thông tin gọn của hóa đơn), `Sales\Services\SellerJournal` (hóa đơn của người bán), `Customers` (tìm khách), Core (`Notifier`, `NotifyScheduler`, `StaffDirectory`, `DocumentNumber` loại `task`, `PrivateUpload`, `Period`).

## Dọn ảnh cũ và sao lưu (quyết định #150, #151)
- Khai ở `module.php` khóa `uploads` (kho `tasks`), xử lý ở `Support\TaskPhotos`; giao diện và phần chung nằm ở Core (`UploadStores`, xem `core.md`). App không tự xóa ảnh.
- Chỉ ảnh của việc Đã xong / Đã hủy có ngày xong / hủy **trước** ngày mốc. Việc mở lại thì ảnh được giữ. Mỗi việc bị xóa ảnh có một dòng lịch sử `photos_deleted` ("Xóa ảnh cũ"), không tính vào nhật ký công việc.
- Chi tiết việc: `photos_deleted_at` (ảnh lần làm xong gần nhất đã bị dọn lúc nào), `photos_missing` (còn dòng ghi mà mất file, vd khôi phục từ bản sao lưu không kèm ảnh).
- Bản sao lưu mặc định không kèm ảnh công việc; xóa mục Công việc thì bản tự tạo trước đó luôn kèm.

## Xóa dữ liệu
Mục **Công việc** xóa việc, lịch sử, ảnh. Xóa riêng Khách hàng hoặc Bán hàng thì việc còn nguyên, chỉ gỡ liên kết.

## Lịch sử
- 25/12/2026: nhật ký từng nhân viên, nút xem của nhau, hóa đơn tự bán vào nhật ký, giao việc ngay lúc thanh toán (`TaskJournalTest`, `SaleAssignTest`).
- 25/12/2026: nén ảnh mạnh hơn, tự dọn ảnh cũ, bản sao lưu mặc định không kèm ảnh (`TaskPhotoCleanTest`, 11 test).
- 25/12/2026: làm module. 26 test. Thử trên trình duyệt ở 390, 820, 1280px bằng 2 tài khoản với dữ liệu riêng; truy vấn thử thêm trên MySQL 8.4.
