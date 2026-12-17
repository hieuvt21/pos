# Module Chấm công (Attendance)

Nhân viên tự chấm công bằng điện thoại riêng (đã đăng nhập). Mỗi lần bấm ghi **giờ server** và **vị trí GPS** lúc bấm, phân loại:
- trong bán kính cửa hàng → **Tại cửa hàng**;
- ngoài bán kính (kể cả trừ sai số GPS) → **Công tác** (vẫn tính công), chỉ cho người được bật **"Được đi công tác"**; người khác bị từ chối;
- cửa hàng chưa cài vị trí → **Chưa rõ vị trí** (vẫn cho chấm).

Từ đợt 9 (17/12/2026) **chỉ chấm được khi có GPS** đủ chính xác và trong **giờ cho chấm công** (nếu có cài), xem "Chặn khi chấm" bên dưới.

Quản lý xem lại và sửa được: từ chối lượt bấm nhầm (bắt buộc lý do, vẫn giữ bản ghi), chuyển tại cửa hàng ↔ công tác, sửa giờ, thêm công bằng tay. Nhân viên gửi **yêu cầu sửa giờ** (quên chấm, quên điện thoại...) để quản lý duyệt. Mọi lần sửa ghi vào lịch sử của lượt và hiện **chấm vàng** trên Bảng công. Bảng công đếm **ngày vắng** (trừ ngày cửa hàng nghỉ). Mỗi lần chấm (cả tại cửa hàng) ghi **địa chỉ** (OpenStreetMap miễn phí mặc định, Google Maps tùy chọn). Không làm: tính lương, nghỉ phép (làm sau).

## Thư mục
```
app/Modules/Attendance/
  module.php, routes.php, AttendanceServiceProvider.php   # Gate `attendance.board`
  Models/{AttendanceRecord,Shift,StaffSetting,CorrectionRequest,Holiday}.php
  Services/AttendanceService.php     # chấm vào/ra, thao tác quản lý, yêu cầu sửa (gửi/duyệt/từ chối/hủy), present(), thông báo
  Services/AttendanceReport.php      # theo ngày, cần xem, bảng công tháng (vắng, chấm vàng, chờ duyệt), yêu cầu, dòng Excel
  Support/{AttendanceSettings,Geo}.php
  Support/ClosedDays.php             # ngày cửa hàng nghỉ = thứ đóng cửa hằng tuần + ngày lễ
  Support/VietnamHolidays.php        # ngày lễ VN của một năm (đổi âm lịch, thuật toán Hồ Ngọc Đức, múi giờ +7)
  Support/Geocoder.php               # tọa độ -> địa chỉ: OpenStreetMap (Nominatim, dự phòng Photon) / Google Geocoding (mã lưu mã hóa) / tắt
  Http/Controllers/{Attendance,Board,Timesheet,Record,Request,Holiday,AttendanceSettings}Controller.php
  Database/migrations/2026_12_15_200001_create_attendance_tables.php
  Database/migrations/2026_12_16_200001_upgrade_attendance.php   # địa chỉ, giờ trừ công riêng, yêu cầu sửa, ngày lễ
  Database/migrations/2026_12_17_300001_attendance_staff_away_start.php   # attendance_staff: allow_away, start_date
  Resources/js/Pages/Attendance/{Index,Board,Timesheet,Settings}.vue
  Resources/js/Pages/Attendance/Partials/{RecordLine,RecordActions,ManualDialog,DayEditDialog,RequestItem}.vue
  Resources/js/Pages/Attendance/{attendance.js,attendance.css}   # tiện ích GPS/khoảng cách, inWindow (giờ cho chấm), CSS tiền tố cc-
  # Game nuôi thú + cây Tết (đợt 11)
  Support/PetCatalog.php             # danh mục: 12 loài, 4 giai đoạn, độ khó, 6 cây Tết, khung tên (thêm loài / cây chỉ cần thêm dòng + hình)
  Support/PetSettings.php            # Setting `attendance_pet`
  Support/PetNotices.php             # việc 07:00 mỗi sáng (cron giả): báo ốm / chết, dọn mốc cũ
  Services/PetGame.php               # tính thú từ lượt chấm công (lúc đọc), loài của tháng, lộc cây, thẻ, Vườn thú, thông báo, trang cài đặt
  Models/{PetMonth,PetTree,PetMark}.php
  Http/Controllers/PetController.php
  Database/migrations/2026_12_17_500001_attendance_pet_game.php
  Resources/js/Pages/Attendance/{Garden,PetSettings}.vue, Partials/PetCard.vue
  Resources/js/Pages/Attendance/pet/{petArt.js,treeArt.js,PetArt.vue,TreeArt.vue,pet.css}   # hình SVG vẽ bằng code, CSS tiền tố pa- ct- pc- vt- ps-
tests/Feature/Attendance/{AttendanceTest,AttendanceUpgradeTest,PetGameTest}.php
```

## Bảng dữ liệu
| Bảng | Cột chính | Ghi chú |
|---|---|---|
| `attendance_shifts` | name, start_time, end_time, workday (số công), position, is_active | Ca làm việc (kiểu theo ca). Ca qua đêm: end < start |
| `attendance_staff` | user_id (PK), mode, start_time, half_after, allow_away, start_date, tracked | Cài đặt riêng; null = theo cài đặt chung. `allow_away` (mặc định false, kể cả quản lý): được chấm ngoài cửa hàng. `start_date`: ngày bắt đầu làm, tính vắng từ ngày này (trống = từ ngày 1). `tracked=false` ("Cần chấm công" tắt, vd giám đốc): không hiện ở bảng công, không tính vắng |
| `attendance_records` | user_id (null khi xóa người), user_name, work_date, mode, shift_* (chụp lại tên/giờ ca), workday, expected_start, check_in_at, in_lat/lng/accuracy/distance/place/note/address, check_out_at, out_*, place, late_minutes, early_minutes, worked_minutes, status (valid/rejected), source (self/manual/request), created_by, reviewed_by/at, review_note, history (json), ip, user_agent | Một lượt = một lần vào (và ra). `*_address` có khi đang bật tra địa chỉ (OpenStreetMap, hoặc Google đã có mã) và tra được, cả tại cửa hàng (từ đợt 9). `*_note` không còn nhập từ giao diện |
| `attendance_requests` | user_id, user_name, record_id (null = xin thêm công), work_date, check_in, check_out, shift_id, reason, status (pending/approved/rejected/cancelled), reviewed_by, reviewer_name, reviewed_at, review_note | Yêu cầu sửa giờ của nhân viên |
| `attendance_holidays` | name, start_date, end_date | Ngày lễ / ngày nghỉ của cửa hàng (một hoặc nhiều ngày liền, tối đa 31) |
| `attendance_pet_months` | month (PK `YYYY-MM`), species | Loài của tháng, chốt lần đầu đọc tháng đó (không đổi nữa); giữ lịch sử để bốc ngẫu nhiên không trùng |
| `attendance_pet_trees` | user_id, year, tree (unique user_id + year) | Cây Tết nhân viên tự chọn cho năm (chế độ "mỗi người tự chọn") |
| `attendance_pet_marks` | user_id + month (PK), stage, mood, deaths | Mốc đã báo (giai đoạn, sức khỏe, số lần chết) để thông báo nở / lớn / ốm / chết chỉ một lần; xóa sau 2 tháng |

Cài đặt chung lưu ở `Setting` khóa `attendance`: lat, lng, radius (m, mặc định 100), mode (daily/shift/hours), start_time, grace_minutes, half_after (null = không trừ), punch_from / punch_to (giờ cho chấm công `H:i`, null = không giới hạn; from > to = qua đêm), closed_weekdays (mặc định `[7]` = Chủ nhật), allow_view_others, notify, address_source (`osm` mặc định / `google` / `off`). Mã Google Maps lưu riêng ở khóa `attendance_geocode` (mã hóa bằng `Crypt`, không gửi ra trình duyệt).

## Quy tắc nghiệp vụ
- **Ba kiểu chấm** (mặc định của cửa hàng, ghi đè theo nhân viên; đổi kiểu chỉ áp dụng cho lượt mới vì mỗi lượt lưu `mode`):
  - `daily`: một lần mỗi ngày = 1 công; trễ tính theo giờ vào. Có **giờ trừ công** (`half_after`, chung hoặc riêng từng người, phải sau giờ vào): chấm sau giờ này (so `H:i`, đúng giờ vẫn đủ công) chỉ được 0,5 công. Áp dụng cả khi quản lý sửa giờ / thêm công và khi duyệt yêu cầu (tính lại công, lịch sử ghi `workday`).
  - `shift`: Vào ca / Ra ca theo ca đã khai báo; app tự gợi ý ca (trong khoảng 60 phút trước giờ bắt đầu đến giờ kết thúc, gần giờ bắt đầu nhất; không có thì ca sắp tới). Mỗi ca một lượt/ngày. Tính trễ, về sớm; công = số công của ca.
  - `hours`: Vào / Ra nhiều lượt mỗi ngày, cộng giờ làm. Trễ chỉ xét lượt đầu ngày.
- Trễ chỉ tính khi quá số phút cho phép (`grace_minutes`), và tính từ giờ vào chuẩn (trễ 15 phút, cho phép 10 → ghi 15).
- **Chặn khi chấm** (`AttendanceService::guardPunch`, cả vào và ra; trang Chấm công tắt nút và ghi lý do trước, khớp server qua `inWindow` ở `attendance.js`), theo thứ tự:
  1. ngoài giờ cho chấm (`punch_from`–`punch_to`, so `H:i` giờ server, tính cả hai đầu) → "Chỉ chấm công được từ … đến …";
  2. không có tọa độ → "Chưa lấy được vị trí GPS…";
  3. cửa hàng chưa cài vị trí → cho chấm (chưa rõ vị trí);
  4. chưa rõ (sai số GPS lớn) → "Vị trí chưa đủ chính xác…";
  5. công tác mà không có `allow_away` → "Bạn đang cách cửa hàng X. Bạn chưa được cấp quyền công tác…".
  Người được đi công tác bấm là chấm luôn, không hỏi lại, không ô lý do. Chỉ quản lý (`attendance.manage`) đổi được lượt thành công tác (review `away`, thêm công); yêu cầu sửa của nhân viên không đổi nơi.
- Vị trí đọc lúc bấm (cả lúc ra). Nơi làm việc của lượt = gộp vào + ra: công tác > chưa rõ > tại cửa hàng; nếu quản lý đã xác nhận tại cửa hàng thì giữ.
- **Quên chấm ra**: lượt chưa có giờ ra mà đã qua ngày → hiện "Quên chấm ra", giờ của lượt chưa được tính cho tới khi quản lý sửa giờ ra. Tính lúc đọc (không cần cron).
- "Cần xem" (31 ngày): lượt công tác của người chưa được cấp quyền đi công tác (người được cấp quyền thì không cần xem lại, quyết định #82), chưa rõ vị trí, quên chấm ra (kể cả người được cấp quyền) mà quản lý chưa xem. Điều kiện chung ở `AttendanceRecord::needsReview()` / `trustedAway()` và `AttendanceReport::reviewQuery()`. Xác nhận / đổi nơi / sửa giờ / từ chối đều đánh dấu đã xem.
- Từ chối: lượt không tính công nhưng vẫn giữ để đối chiếu; bỏ từ chối được.
- Chống bấm đúp: `Cache::lock('attendance.punch.<user>')` + transaction.
- Thông báo mỗi lần chấm (nếu bật `notify`): người có `attendance.view` (+ mọi người có `attendance.checkin` khi bật `allow_view_others`), trừ chính người chấm. Nội dung: tên, giờ, nơi + khoảng cách + địa chỉ (nếu có); dữ liệu kèm tọa độ để mở Google Maps.
- **Địa chỉ** (quyết định #74, #77, #80; thay #57): mọi lượt có tọa độ đều tra theo nguồn ở Cài đặt (`address_source`), cả tại cửa hàng để hiện giống công tác. Tại cửa hàng mà tra không được / tắt tra thì hiện địa chỉ cửa hàng (Cài đặt cửa hàng):
  - `osm` (mặc định, miễn phí, không cần mã): **Nominatim** (`nominatim.openstreetmap.org/reverse`, `jsonv2`, `accept-language=vi`, timeout 10 giây), không được thì **Photon** (`photon.komoot.io/reverse`, 6 giây; bản dùng thử, không cam kết). Theo quy định Nominatim: User-Agent `POS-ChamCong/1.0 (+https://<host của APP_URL>)`, tối đa 1 lượt/giây (`Cache::add` khóa 2 giây + `Sleep`), nhớ kết quả. Ghi nguồn "Dữ liệu địa chỉ © OpenStreetMap" chỉ một dòng nhỏ, mờ ở Cài đặt chấm công (`.cc-credit`, khi nguồn là OSM); không hiện ở trang khác (chị Ngọc muốn bỏ chữ; không ẩn hẳn vì điều kiện dùng miễn phí bắt buộc ghi nguồn). Gọn địa chỉ: bỏ mã bưu chính và "Việt Nam", ghép số nhà với tên đường.
  - `google` (cần mã + thẻ thanh toán): Geocoding API (`language=vi`, bỏ kết quả plus code, bỏ ", Việt Nam" và mã bưu chính), miễn phí 10.000 lượt/tháng.
  - `off`: chỉ ghi khoảng cách + link bản đồ.
  - Nhớ 30 ngày theo tọa độ làm tròn 4 số lẻ (~10 m). Lúc chấm: chỗ đã tra (thường do trang Chấm công vừa hiện địa chỉ đang đứng qua `attendance.geocode`) thì ghi ngay; chưa thì `AttendanceService::afterPunch` dùng `defer()` tra **sau khi đã trả lời** nhân viên, ghi vào lượt rồi mới gửi thông báo (để thông báo có địa chỉ). Lỗi / hết hạn mức thì để trống, không chặn chấm công.
  - Nút "Thử tra địa chỉ" chạy trên máy chủ (kiểm tra được mạng của hosting), báo nguồn nào trả lời và mất mấy giây. Mạng VN (thử 16/12/2026 trên máy chị Ngọc): nhà mạng chỉ chặn trang www.openstreetmap.org (theo tên miền); Nominatim, Photon, Google gọi được.
- **Ngày nghỉ & vắng**: ngày nghỉ = thứ đóng cửa hằng tuần (`closed_weekdays`) + `attendance_holidays`. "Điền ngày lễ Việt Nam {năm}" thêm 1/1, Tết 5 ngày (30 Tết → mùng 4), Giỗ Tổ 10/3 âm, 30/4, 1/5, 27/7 (từ 2027), Quốc khánh 2/9 + 1 ngày liền kề (2/9 thứ Ba thì 1/9, còn lại 3/9), 24/11 (từ 2026); bỏ qua ngày đã có (trùng khoảng). **Vắng** = ngày không nghỉ, không có lượt hợp lệ, từ max(**ngày 1 của tháng**, ngày 1 của tháng có lượt chấm đầu tiên của cả cửa hàng, **Ngày bắt đầu làm** `start_date` nếu có) tới **hôm qua**; không còn theo ngày tạo tài khoản (đợt 9). Người tắt "Cần chấm công" / đã xóa không tính. Đi làm ngày nghỉ vẫn tính công.
- **Yêu cầu sửa giờ**: nhân viên (quyền `attendance.checkin`) gửi cho ngày từ hôm nay lùi tối đa 31 ngày (`AttendanceService::REQUEST_DAYS`): chọn lượt (kiểu 1 lần/ngày đã có lượt thì là lượt đó) hoặc "thêm lượt mới", giờ mới, lý do (bắt buộc, có nút chọn nhanh). Giờ giống giờ đang ghi thì báo lỗi. Gửi lại cho cùng lượt (cùng ngày khi xin thêm, cùng ca) thì yêu cầu cũ chuyển "Đã hủy". Báo người có `attendance.manage` (loại `attendance.request`). Quản lý **Duyệt**: áp giờ vào lượt (bị từ chối thì khôi phục) hoặc tạo lượt `source=request`, nơi = tại cửa hàng (nếu trong lúc chờ đã có lượt cùng ngày / cùng ca thì sửa lượt đó); lịch sử `action=request` kèm `requested_by`. **Không duyệt**: bắt buộc lý do. Người gửi nhận kết quả (loại `attendance.request_result`); hủy được khi còn chờ.
- **Chấm vàng** trên Bảng công: ngày có lịch sử `edit` / `manual` / `request` (quản lý tự sửa, tự thêm, duyệt yêu cầu); di chuột (title) hoặc bấm ô xem lý do, ai sửa, lúc nào. Viền vàng đứt = có yêu cầu đang chờ.
- GPS chỉ chạy trên trang https (hoặc localhost). Trình duyệt theo dõi vị trí tối đa 30 giây, giữ kết quả chính xác nhất, dừng sớm khi sai số ≤ 25 m.
- **Game nuôi thú + cây Tết** (đợt 11, quyết định #84–#87; `PetGame`, `PetCatalog`): chỉ người có `attendance.checkin` và bật "Cần chấm công". Không lưu điểm: mỗi lần đọc tính lại từ lượt hợp lệ (sửa công / duyệt yêu cầu thì thú tự tính lại), tháng này + 12 tháng trước bằng một truy vấn.
  - Mỗi tháng một quả trứng, loài của tháng (12 loài: mèo, thỏ, cún, nhím, cú, rùa, chim cánh cụt, sóc, gấu trúc, cáo, rái cá, vịt con; tên thú cố định theo loài). Admin chọn **Theo lịch** (lịch 12 tháng tính từ tháng đang nuôi, nên tháng 12 vẫn đặt được các tháng năm sau; tháng chưa đặt theo thứ tự gợi ý) hoặc **Ngẫu nhiên không trùng** (bốc từ loài chưa dùng trong vòng, không trùng tháng trước, dùng hết thì sang vòng mới); bỏ bớt loài được, giữ tối thiểu 2. Tháng đang nuôi và tháng trước chốt ở `attendance_pet_months`.
  - Mỗi ngày (từ ngày bắt đầu game `start`, ngày 1 của tháng hoặc "Ngày bắt đầu làm", tới hôm nay): đúng giờ +10 lớn lên +5 sức khỏe; muộn / về sớm +5 lớn lên, trừ sức khỏe theo độ khó; nửa công / quên chấm ra +5, trừ ít hơn; vắng: dùng ngày miễn trước (mặc định 2/tháng), hết miễn thì trừ theo độ khó; **người chấm theo ca / theo giờ** (kiểu riêng ở Nhân viên, trống thì theo kiểu chung) ngày cửa hàng mở mà không có lượt là "không đi làm" (`rest`, dấu "–" ở 7 ngày qua): không lớn, không trừ sức khỏe, không dùng ngày miễn (quyết định #88; Bảng công vẫn đếm vắng như cũ); ngày nhiều lượt: muộn / về sớm ở bất kỳ lượt nào là "muộn", câu thú nói cộng phút trễ của mọi lượt; đi làm ngày nghỉ +15; ngày nghỉ của cửa hàng và hôm nay chưa chấm: không đổi. Độ khó (vắng / muộn / nửa công): Dễ 15/5/3, Vừa 25/10/5, Khó 35/15/8. Sức khỏe dưới 40 thì không lớn thêm.
  - Giai đoạn Trứng → Thú con → Thú nhỡ → Trưởng thành ở 3 / 10 / 20 ngày đúng giờ (×10 điểm), tỉ lệ theo số ngày làm việc của tháng / 26 (người vào giữa tháng mốc ngắn hơn). Tình trạng: ≥70 Khỏe, 40–69 Mệt, <40 Ốm, 0 Chết; ngày cửa hàng nghỉ hiện Ngủ. Chết thì hôm sau nhận trứng mới (sức khỏe 100, lớn lên 0), cùng loài.
  - Hết tháng: trưởng thành và không chết lần nào = huy hiệu tháng (không muộn ngày nào = viền vàng). Khung tên theo số tháng huy hiệu liên tiếp: Đồng 1, Bạc 3, Vàng 6, Kim cương 12 — hiện bằng **viền màu 3px quanh ô thú** (Đồng `#B87333`, Bạc `#A9B4BE`, Vàng `#D4A017`, Kim cương `#6EC6E8`; `.has-frame.is-frame-<key>` trong `pet.css`), không ghi chữ; title / aria-label "Khung Bạc: 3 tháng liền có huy hiệu", chạm vào thú ở thẻ thú thì hiện thoáng chữ "Khung Bạc". Vườn thú dùng cùng viền, có chú giải màu. Thưởng thật do chủ cửa hàng tự làm ngoài app.
  - **Cây Tết** cả năm (từ 2027): 6 cây đào, mai, quất, lan hồ điệp, cúc mâm xôi, bưởi. Lộc cộng khi tháng đã hết: trưởng thành +3, chỉ tới Thú nhỡ +1, không muộn (từ Thú nhỡ) +2, chết 0, hai tháng liền chết −2 (không xuống dưới 0). Mốc Hạt giống 0 → Nảy mầm 5 → Cây non 15 → Ra nụ / Ra quả xanh 30 → Nở rộ / Trĩu quả 52; người bắt đầu giữa năm mốc rút theo số tháng còn lại. Cây không chết. Chế độ "Mỗi người tự chọn" (đổi được khi còn hạt giống) hoặc "Cả tiệm chung một cây" (xoay vòng theo năm: 2027 đào … 2032 bưởi).
  - Thông báo `attendance.pet` (chỉ chủ thú): trứng nở, lớn, trưởng thành, ốm, chết; mỗi mốc một lần (`attendance_pet_marks`). Kiểm sau mỗi lần chấm (`defer()`) và mỗi sáng 07:00 (`PetNotices`, cron giả #72). Lần đầu chỉ ghi mốc, không báo.
  - Vườn thú: mọi người xem thú tháng này + cây Tết của nhau (chỉ hình và tình trạng, không số lần muộn); tắt "Cho mọi người xem Vườn thú" thì nhân viên chỉ thấy của mình (người có `attendance.view` vẫn thấy hết). Có bộ sưu tập huy hiệu 12 tháng của mình. Tắt game thì ẩn thẻ, menu Vườn thú (Gate `attendance.garden`).
  - Thêm loài / cây: thêm dòng ở `PetCatalog::SPECIES` / `TREES` và hình trong `pet/petArt.js` / `treeArt.js`; cài đặt, lịch, vòng ngẫu nhiên tự có loài mới.

## Giao diện trang Chấm công (17/12/2026, theo bản thiết kế đã chốt)
- Màu riêng của trang là biến `--cc-*` ở đầu `attendance.css` (`--cc-bg` #F7F4EE, `--cc-text` #24302A, `--cc-green` #2F6B4F, `--cc-green-soft` #E8F2EC, `--cc-line` #E6E0D4…); khối `.cc-home` gán lại `--app-primary` và các biến nút PrimeVue (`--p-button-text-primary-*`, `--p-button-outlined-primary-*`) sang màu xanh này. Đổi sang màu chủ đề: sửa các biến ở một chỗ đó.
- Thứ tự: hàng đầu (tiêu đề chỉ dưới 1024px + nút viên thuốc "Vườn thú →" khi có game), thẻ chấm công (đồng hồ, ngày, chip vị trí + nút lấy lại vị trí, địa chỉ, nút chấm 64px, dòng ca / lý do chặn / kiểu chấm, các ca hôm nay), thẻ thú (`PetCard`), thẻ tháng (3 ô Công / Muộn / Vắng, theo giờ thì ô đầu là Giờ làm; dòng số phụ; nút ‹ › đổi tháng), rồi Hôm nay, Yêu cầu sửa giờ của tôi, Lịch sử tháng (link Bảng công, gợi ý "Xin sửa").
- Bố cục: điện thoại 1 cột rộng tối đa 520px, lề 16px; từ 768px (`.cc-home.has-pet`) lưới 2 cột: trái thẻ chấm công + thẻ tháng, phải thẻ thú (chiếm 2 hàng), phần còn lại cả hàng; rộng tối đa 1040px. Không có game thì 1 cột.
- Chip vị trí: xanh "Tại cửa hàng · cách 12 m", vàng "Ngoài cửa hàng · cách …", xám "Đang lấy vị trí…" / "Chưa chắc chắn…" / "Đã lấy vị trí" (cửa hàng chưa cài vị trí), đỏ "Chưa lấy được vị trí" (lỗi chi tiết ở dòng nhỏ dưới). Nút: "Chấm công vào" / "Chấm công ra" (ca và giờ vào ở dòng nhỏ dưới nút), đã chấm (1 lần/ngày) nền `#5D7D6B` "Đã chấm vào 08:02", bị chặn hoặc chưa chọn ca nền xám nhạt.

## Route & màn hình
| Route name | URL | Quyền | Trang Vue |
|---|---|---|---|
| `attendance.index` | GET /attendance | `attendance.checkin` | `Attendance/Index` (giao diện theo bản thiết kế 17/12/2026, xem "Giao diện trang Chấm công"; đồng hồ giờ:phút:giây cùng cỡ, nút lớn tắt khi chưa có GPS / ngoài giờ / ở xa mà chưa được đi công tác kèm dòng lý do `.cc-block`, khoảng cách + địa chỉ đang đứng (cả tại cửa hàng), ca hôm nay, lịch sử tháng `?month=` có Vắng / Nửa công, "Xin sửa" từng ngày, yêu cầu của tôi). Không còn ô cài app (chuyển sang Hệ thống → Cài đặt app), không còn hộp hỏi lý do khi ở xa |
| `attendance.punch` | POST /attendance/punch | `attendance.checkin` (throttle 20/phút) | |
| `attendance.geocode` | GET /attendance/geocode?lat=&lng= | `attendance.checkin` (throttle 10/phút) | JSON `{address}` |
| `attendance.board` | GET /attendance/board?date= | Gate `attendance.board` | `Attendance/Board` (theo ngày, lọc, Yêu cầu sửa giờ `#yeu-cau`, Cần xem, Thêm công, ghi chú ngày nghỉ) |
| `attendance.timesheet` | GET /attendance/timesheet?month= | `attendance.checkin` (không có Gate `attendance.board` thì chỉ thấy dòng của mình) | `Attendance/Timesheet` (mặc định Theo ngày: giờ vào / giờ ra mỗi ô, dòng "Công, Muộn, Vắng" dưới tên, cột ngày nghỉ màu xám; bấm ô → khung nhỏ: giờ, lý do sửa, chờ duyệt, Chi tiết, Sửa. Tab Tổng hợp. Khung chi tiết có yêu cầu trong tháng) |
| `attendance.timesheet.user` | GET /attendance/timesheet/{user}?month= | `attendance.checkin` + (Gate `attendance.board` hoặc chính mình) | JSON `{records, requests, mode}` |
| `attendance.requests.store` / `.cancel` | POST /attendance/requests, DELETE /attendance/requests/{id} | `attendance.checkin` | Gửi / hủy yêu cầu của mình |
| `attendance.requests.approve` / `.reject` | POST /attendance/requests/{id}/approve, /reject | `attendance.manage` | Duyệt / không duyệt (bắt buộc lý do) |
| `attendance.timesheet.export` | GET /attendance/timesheet/export?month= | Gate `attendance.board` | Excel `bang-cong-YYYY-MM.xlsx` |
| `attendance.records.store` / `.update` / `.review` | POST /attendance/records, PUT /attendance/records/{id}, POST /attendance/records/{id}/review | `attendance.manage` | Thêm công, sửa giờ, xác nhận/đổi nơi/từ chối/bỏ từ chối |
| `attendance.settings` (+ `.update`, `.shifts.*`, `.staff.update`, `.closed`, `.holidays.store/update/destroy/fill`, `.geocode.source`, `.geocode`, `.geocode.destroy`, `.geocode.test`) | /attendance/settings | `attendance.settings` | `Attendance/Settings` (giờ trừ nửa công chung + riêng, **Cho chấm công từ / Đến**, Ngày nghỉ của cửa hàng, Địa chỉ nơi chấm công: nguồn OpenStreetMap / Google Maps / Tắt, mã Google, Thử tra; bảng riêng từng nhân viên: Kiểu chấm, Giờ vào, Giờ trừ nửa công, **Ngày bắt đầu làm**, **Được đi công tác**, **Cần chấm công**). Ô app Chấm công đã chuyển sang Hệ thống → Cài đặt app |
| `attendance.garden` | GET /attendance/garden | Gate `attendance.garden` (= `attendance.checkin` + game bật) | `Attendance/Garden` (Vườn thú: loài tháng, thú mọi người, cây Tết, khung tên, bộ sưu tập; menu "Vườn thú") |
| `attendance.garden.tree` | POST /attendance/garden/tree | Gate `attendance.garden` (throttle 20/phút) | Chọn cây Tết năm nay |
| `attendance.settings.pet` (+ `.update`) | GET/PUT /attendance/settings/pet | `attendance.settings` | `Attendance/PetSettings` (bật game, chọn loài theo lịch 12 tháng tới / ngẫu nhiên, bỏ loài, cây Tết, độ khó, ngày miễn, Vườn thú cho mọi người xem); link từ Cài đặt chấm công và Vườn thú |

Gate `attendance.board` = có `attendance.view`, hoặc (bật `allow_view_others` và có `attendance.checkin`). Quyền mặc định: quản lý có cả 4; thu ngân, kho có `attendance.checkin`. Menu "Bảng công" hiện cho mọi người có `attendance.checkin`; "Theo ngày" theo Gate. Nút tắt "Chấm công" trên thanh trên. Loại thông báo: `attendance`, `attendance.request` (người duyệt), `attendance.request_result` (người gửi).

## API công khai (module khác được gọi)
- Chưa có. Khi làm Lương: dùng `AttendanceReport::month($ym, $userIds)` (summary: days, workdays, minutes, absent, half_days, late_count, late_minutes, away_days, pending...).

## Phụ thuộc
- Dùng: Core (`Setting`, `StaffDirectory::idsCan|profiles`, `Notifier`, `Xlsx`).
- Được dùng bởi: chưa có.

## Lịch sử
- 15/12/2026: tạo module (chấm công GPS 3 kiểu, quản lý xử lý, thông báo trong app + đẩy, bảng công tháng + Excel, cài đặt). Chạy thử trên trình duyệt máy dev (GPS giả lập, 3 khổ màn hình): trễ/về sớm hiện dạng "13 giờ 32 phút"; trang Chấm công không lặp lượt hôm nay ở danh sách tháng; lưới Theo ngày tự cuộn tới hôm nay; Cài đặt riêng từng nhân viên chuyển thành thẻ ở khổ ≤1023px.
- 16/12/2026: app Chấm công cài riêng lên màn hình chính (`module.php` → `apps.attendance`; tên/ảnh ở Cài đặt chấm công, Setting `app_attendance`); gợi ý cài ở trang Chấm công.
- 16/12/2026 (đợt 4): khai loại thông báo `attendance` ở `module.php` (`notifications`) để chọn kênh ở Cài đặt > Thông báo (Telegram / email). `AttendanceService::notify` không còn thoát sớm khi không ai nhận trong app (Telegram / email vẫn gửi).
- 16/12/2026 (đợt 5): loại thông báo `attendance` khai thêm `can` = `attendance.view` (để Hồ sơ > Thông báo biết ai thấy loại này); người nhận vẫn theo Cài đặt chấm công.
- 16/12/2026 (đợt 7, theo yêu cầu chị Ngọc): **nâng cấp**. (1) Đếm **ngày vắng** (Vắng: trừ Chủ nhật / thứ đóng cửa và ngày lễ; nút "Điền ngày lễ Việt Nam", thêm tay được). (2) **Địa chỉ** nơi chấm: tại cửa hàng = địa chỉ cửa hàng, ngoài cửa hàng tra Google Maps (mã API ở Cài đặt chấm công). (3) **Bảng công** mặc định tab Theo ngày, ô hiện giờ chấm (giờ ra dòng dưới), dưới tên "Công: 5, Muộn: 1, Vắng: 1" (theo giờ "Công: 42,5h"), bỏ cột "Công / giờ" và ô thống kê tổng; nhân viên xem được dòng của mình. (4) **Giờ trừ nửa công** cho kiểu 1 lần/ngày. (5) **Yêu cầu sửa giờ** + duyệt; **chấm vàng** cho mọi lần sửa / thêm công / duyệt. Migration `2026_12_16_200001`. Test mới `AttendanceUpgradeTest.php`. Đã chạy thử giao diện trên trình duyệt (1280 / 820 / 390 px, chưa thử lưu) và sửa 3 lỗi giao diện sau khi thử: dòng gợi ý `.cc-month-tip` chảy liền như văn bản; hàng nút T2..CN (`.app-chips.cc-weekdays`) là lưới 7 cột, luôn đủ một hàng; bảng Cài đặt riêng từng nhân viên đổi sang thẻ theo bề rộng khung (`.cc-staffwrap`, container query `max-width: 60rem`, 2 cột thẻ khi khung ≥ 36rem) thay cho media query 1023px / 600px, nên không còn cuộn ngang ở 1280 px khi ghim menu.
- 16/12/2026 (đợt 8, theo yêu cầu chị Ngọc): nguồn tra địa chỉ **OpenStreetMap** miễn phí làm mặc định (Nominatim, dự phòng Photon), Google Maps thành tùy chọn, thêm Tắt (`address_source`, route `attendance.settings.geocode.source`). Tra sau khi chấm bằng `defer()` (chỗ đã tra thì ghi ngay). Ghi "© OpenStreetMap" (`GeoCredit.vue`). Thử tra báo nguồn + thời gian. Test mới trong `AttendanceUpgradeTest.php`; `AttendanceTest.php` tắt tra địa chỉ, cả hai chặn gọi mạng thật (`Http::preventStrayRequests`).
- 17/12/2026 (đợt 9, theo yêu cầu chị Ngọc): **chặn khi chấm** (cần GPS đủ chính xác; giờ cho chấm công `punch_from` / `punch_to` chặn cả vào và ra; chấm ở xa chỉ khi được bật "Được đi công tác", mặc định tắt cả quản lý; bấm là chấm, bỏ hộp lý do). Cột mới `attendance_staff.allow_away`, `start_date` (migration `2026_12_17_300001`). **Vắng tính từ ngày 1** của tháng, hoặc từ "Ngày bắt đầu làm". Cột "Theo dõi" đổi tên "Cần chấm công". Tra địa chỉ **cả tại cửa hàng**; dòng lượt chấm bỏ chữ "Lúc vào" (chỉ còn "Lúc ra:"). Đồng hồ: giây cùng cỡ giờ, phút. Ô giờ trong Sửa / Thêm công / Sửa giờ dùng `TimeSelect` (chọn nhanh 5 phút). Bỏ `GeoCredit.vue` và prop `geoCredit` / `shop.geo_credit`; nguồn OSM chỉ ghi nhỏ ở Cài đặt chấm công. Cài app Chấm công chuyển sang **Hệ thống → Cài đặt app** (Core), bỏ ô cài app ở trang Chấm công và Cài đặt chấm công. Lượt công tác của người được bật "Được đi công tác" không vào "Cần xem" (quyết định #82; bị bỏ quyền thì lượt chưa xem hiện lại; quên chấm ra vẫn vào).
- 17/12/2026 (đợt 10, theo yêu cầu chị Ngọc): mở từ biểu tượng **app Chấm công** thì chỉ có Chấm công (quyết định #83): menu chỉ còn Chấm công / Theo ngày / Bảng công / Cài đặt chấm công (theo quyền), bỏ nút tắt khác, logo về trang Chấm công, trang ngoài Chấm công tự quay về (trừ Hồ sơ, Đổi mật khẩu), chuông chỉ hiện thông báo `attendance`, `attendance.*` (khóa `notify` của `apps.attendance` trong `module.php`). Phần chung ở Core (`docs/modules/core.md`, mục Cài app).
- 17/12/2026 (đợt 11, theo yêu cầu chị Ngọc): **game nuôi thú + cây Tết** (quyết định #84–#87). Thẻ thú trên trang Chấm công (dưới nút chấm ở điện thoại, cạnh nút ở máy tính bảng), trang Vườn thú, trang Cài đặt game. Migration `2026_12_17_500001` (`attendance_pet_months`, `attendance_pet_trees`, `attendance_pet_marks`). Loại thông báo `attendance.pet`, việc theo giờ `PetNotices` (khai `schedules` ở `module.php`). Hình 12 loài + 6 cây vẽ bằng SVG trong code (bản vẽ đã chốt ở artifact thiết kế). Test `PetGameTest`. Sau khi chạy thử (1280 / 820 / 390 px): lịch chọn loài đổi thành 12 tháng từ tháng này; trang Chấm công từ 768 px là lưới 2 cột (`.cc-page.has-pet`: khối nút chấm | thẻ thú, phần khác cả hàng, rộng tối đa 64rem), thẻ thú co giãn theo bề rộng thẻ (container query); nút −/+ ngày miễn nằm ngang 44px; huy hiệu "Đang nuôi" xuống 2 dòng. Cùng ngày: câu thú nói ở ngày nhiều lượt cộng phút trễ / về sớm của mọi lượt; người chấm theo ca / theo giờ ngày không đi làm không bị trừ sức khỏe (quyết định #88), thẻ thú ghi chú thay cho "ngày miễn còn lại", Cài đặt game có dòng gợi ý dưới "Ngày vắng được miễn".
- 17/12/2026 (đợt 11, theo yêu cầu chị Ngọc): **giao diện trang Chấm công theo bản thiết kế đã chốt** (xem "Giao diện trang Chấm công") và **bỏ chữ khung tên**: khung Đồng / Bạc / Vàng / Kim cương hiện bằng viền màu quanh ô thú ở thẻ thú và Vườn thú (Vườn thú giữ chú giải). Chỉ đổi `Index.vue`, `Partials/PetCard.vue`, `Garden.vue`, `attendance.css`, `pet/pet.css`; không đổi props, server, test.
