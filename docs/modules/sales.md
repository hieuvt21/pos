# Module Sales (Bán hàng / POS)

Màn bán hàng tại quầy, hóa đơn, in hóa đơn 80mm. Phụ thuộc: Core, Catalog, Inventory, Customers, ServiceCatalog (chỉ qua Service công khai).

## Phạm vi đợt S1 (đã code, chờ chạy thử)
Bán sản phẩm và dịch vụ lẻ. **Chưa có:** trả hàng (S2), bán gói vào giỏ (S3), ca làm việc (bước 7). Gói vẫn bán ở trang "Gói của khách".

## Trang
- `/pos` (`pos.index`), làm lại 11/12/2026, **sắp xếp lại 23/12/2026** (xem mục Mẫu giao diện và Cài đặt bán hàng; chỗ nào khác với các dòng dưới thì theo mục đó):
  - **Bố cục:** máy tính / tablet ngang 2 cột (chọn hàng 40% | đơn hàng + thanh toán 60%, cột phải đủ rộng thì chia đôi: đơn hàng | thanh toán, dùng container query). Điện thoại / tablet dọc (≤1023px): một cột, 2 tab "Chọn hàng | Đơn hàng", thanh dưới hiện tổng tiền. Không còn hộp thoại Thanh toán.
  - **Chọn hàng:** tab Tất cả | Sản phẩm | Dịch vụ | Combo | Liệu trình (`pos.lookup?type=all|product|service|combo|course`). Tất cả khi chưa gõ = 20 mặt hàng vừa bán gần nhất (bù hàng khác nếu chưa đủ). Thẻ và dòng: xem mục Mẫu giao diện.
  - **Quét mã vạch toàn trang:** khi con trỏ không nằm trong ô nhập, chuỗi phím gõ nhanh (< 50ms/ký tự, ≥ 3 ký tự) kết thúc bằng Enter được coi là mã vạch (`pos.scan`), có tiếng bíp. Đang gõ trong ô nhập khác thì bỏ qua. Ô tìm kiếm vẫn nhận mã như cũ.
  - **Khách** (`Partials/CustomerBox.vue`, xem mục Khách hàng ở trang Bán hàng): chọn khách thì gọi `pos.customer_profile` (thông tin, hạng, công nợ, gói đang có, 20 hóa đơn gần nhất, tổng số hóa đơn). Giảm theo hạng tự áp khi cài đặt Hạng thành viên bật (tắt được cho từng đơn).
  - **Nhân viên bán:** ở đầu phần thanh toán, một người cho cả đơn; không chọn nhân viên từng dòng. Hiện khi bật Hoa hồng hoặc bật Chỉ định nhân viên thực hiện. Dòng dịch vụ không gửi `staff_id` thì server lấy `sold_by`.
  - **Giá bán:** bỏ ô Bảng giá chung. Dòng sản phẩm có ô chọn bảng giá (chỉ hiện khi sản phẩm có từ 2 bảng giá đang dùng). Dịch vụ, combo, liệu trình theo giá danh mục. Muốn bán khác giá: giảm giá dòng, hoặc bật **Cho phép sửa giá khi bán** (xem mục Sửa giá khi bán).
  - **Thanh toán:** Tiền mặt | Chuyển khoản | Thẻ, mặc định tiền mặt và đủ tiền (tự theo tổng tới khi người dùng sửa). Gợi ý mệnh giá: gõ số nhỏ (vd 50) gợi ý 50.000, 500.000 (không quá max(5 × tổng, 500.000)); chưa gõ thì gợi ý "Đủ tiền" + mức chẵn ngay trên tổng. Có "Trả bằng nhiều hình thức". Tiền thừa / còn thiếu (ghi nợ) hiện ngay.
  - **Ghi chú** (nút mở ô), **Ngày giờ hóa đơn** (nút "Đổi ngày giờ", quyền `sales.backdate`, gửi `sold_at`), ô tích **In hóa đơn** (nhớ ở trình duyệt `pos.sales.autoprint`): thanh toán xong tự in bằng khung ẩn (iframe) trang `sales.print?auto=1`, không bị chặn cửa sổ bật lên.
  - Phím tắt F2 (về ô tìm), F9 (thanh toán).
- `/sales` (`sales.index`, trang Hóa đơn, làm lại 12/12/2026):
  - **Kỳ:** `PeriodBar` (Hôm nay mặc định / Hôm qua / 7 ngày / Tháng này / Tháng trước / Tự chọn / Mọi ngày), kỳ tính bằng `Core\Support\Period`.
  - **Tham số trên địa chỉ trang** (chuẩn hóa ở `SaleSearch::normalize`, giá trị sai thì bỏ qua): `period`, `from`, `to`, `q` (mã HĐ, tên khách, SĐT từ 3 số), `seller` (id), `customer` (id hoặc `walkin` = khách lẻ), `item` (`product|service|package:id`), `type` (product/service/package), `method` (cash/transfer/card), `status` (`debt` còn nợ / `returned` có trả hàng), `sort` (`new` / `total`), `tab` (`invoices` / `items`), `per_page`, `page`.
  - **Lọc nhân viên:** hóa đơn có người bán là nhân viên đó HOẶC có dòng do nhân viên đó thực hiện. Tab Mặt hàng khi lọc nhân viên chỉ tính dòng của người đó (`COALESCE(staff_id, sold_by)`).
  - **Số tổng theo bộ lọc:** số hóa đơn, tổng tiền, đã thu, ghi nợ, đã trả hàng. Chỉ tính hóa đơn thật; dưới số hóa đơn ghi thêm "và N lượt dùng gói" (xem mục Lượt sử dụng gói).
  - **Tab Hóa đơn:** máy tính (≥1024px) dạng bảng: mã + giờ, khách + SĐT, mặt hàng (2 tên đầu + "+n", dưới là nhãn Sản phẩm / Dịch vụ / Combo / Liệu trình), nhân viên, thanh toán (nhãn màu, "Nợ"), tổng tiền, nút In. Nhỏ hơn: thẻ nhóm theo ngày.
  - **Tab Mặt hàng đã bán** (cần `reports.view`): số lượng, số hóa đơn, doanh thu (đã trừ hàng trả), lãi gộp (cần `inventory.cost`). Bấm một mặt hàng = lọc hóa đơn có mặt hàng đó.
  - **Ô lọc:** máy tính hiện sẵn (`Partials/SaleFilters.vue`, áp dụng ngay); máy tính bảng dọc / điện thoại: nút "Bộ lọc (n)" mở ngăn kéo dưới, bấm "Xem kết quả" mới áp dụng. Bộ lọc đang bật hiện thành chip có ×, kèm "Xóa bộ lọc". Gợi ý khách / mặt hàng gọi `sales.lookup`.
  - **Xem nhanh:** ≥768px bấm hóa đơn mở panel bên phải (`sales.preview`) với In / Trả hàng / Mở trang chi tiết; điện thoại mở thẳng trang chi tiết.
  - Liên kết tới đây: trang Cửa hàng (tên nhân viên → tab Mặt hàng của người đó; khách; sản phẩm / dịch vụ bán chạy, giữ kỳ đang xem), chi tiết khách ("Xem các hóa đơn và mặt hàng đã mua", `customer=id&period=all`). Trang danh sách lưu địa chỉ vào `sessionStorage` `pos.sales.list` để nút "Về danh sách" ở trang chi tiết quay đúng chỗ.
- `/sales/{id}` xem (nội dung dùng chung `Partials/SaleDetail.vue` với panel xem nhanh; tên khách bấm được = các hóa đơn của khách), `/sales/{id}/print` in 80mm (`?auto=1` tự mở hộp thoại in).

## Mẫu giao diện và Cài đặt bán hàng (23/12/2026, quyết định #130)
**Cài đặt bán hàng** (`/sales-settings`, `sales-settings.edit|update`, quyền `sales.settings`, trang `Sales/Settings.vue`). Lưu ở setting `sales_settings`, đọc / ghi chỉ qua `Support\SalesSettings` (`get()` luôn trả đủ khóa hợp lệ, `put()`, `tabs()` bỏ Combo / Liệu trình khi tính năng tắt):

| Khóa | Giá trị (mặc định đứng đầu) |
|---|---|
| `layout` | `cards` Thẻ ảnh, `list` Danh sách gọn, `columns` Ba cột, `scan` Quét mã |
| `default_tab` | `all`, `product`, `service`, `combo`, `course` |
| `sort` (mục Tất cả) | `recent` vừa bán, `best` bán chạy 30 ngày (đã trừ hàng trả), `name` tên A-Z |
| `show_out_of_stock` | bật. Tắt: `pos.lookup` bỏ sản phẩm có quản lý tồn mà tồn ≤ 0; **quét mã `pos.scan` vẫn ra** |
| `payment_method` | `cash`, `transfer`, `card` |
| `auto_print` | tắt. Máy đã tự đổi ô In hóa đơn thì theo máy (`pos.sales.autoprint`) |
| `beep` | bật |
| `edit_price` | tắt. Bật: sửa được giá trong giỏ hàng, xem mục Sửa giá khi bán |
| `assign_staff` | tắt. Bật: có ô Nhân viên thực hiện, xem mục Chỉ định nhân viên thực hiện. `get()` luôn trả tắt khi Giao việc đang tắt, `put()` vẫn giữ lựa chọn đã lưu |

Trang này còn có **Giới tính chọn sẵn khi thêm khách** (Không chọn sẵn, Nữ, Nam): lưu ở module Khách hàng (`CustomerForm::setDefaultGender`), dùng chung cho trang Bán hàng và trang Khách hàng.

**Mẫu giao diện:** mẫu chung theo cài đặt; máy đã chọn riêng thì theo `localStorage` khóa `pos.sales.layout` (nút lưới cạnh ô tìm; bấm "Dùng theo mẫu chung" là xóa khóa). Danh sách mẫu ở `Pages/Sales/pos.js` (`LAYOUTS`), hình thu nhỏ ở `Partials/LayoutPicker.vue`, danh sách hàng (thẻ / dòng) ở `Partials/PosItems.vue`. CSS theo `.pos[data-layout]` trong `sales.css`.
- **Thẻ mặt hàng** (24/12/2026, quyết định #134): số thẻ mỗi dòng theo bề rộng thật của khung chọn hàng (container query `posgrid` đặt ở `.pos-results`): 2 thẻ, ≥ 27rem 3 thẻ, ≥ 42rem 4 thẻ (không hơn). Ảnh 4:3 chiếm hết bề ngang thẻ; nhãn loại **góc phải** ảnh (combo / liệu trình kèm hạn dùng khi đủ chỗ), số lượng trong đơn góc trái, "Hết hàng" góc dưới; dưới ảnh là tên (2 dòng), "Còn N" bên trái (cam khi ≤ tồn tối thiểu), giá bên phải. Đang có trong đơn thì viền màu chủ đề.
- **Dòng mặt hàng** (mẫu Danh sách gọn, ô gõ tên của mẫu Quét mã): mỗi mặt hàng một khung riêng, ảnh nhỏ bên trái, giá bên phải.
- **Chưa có ảnh** (kể cả ảnh mặc định của loại): hiện 2 chữ cái đầu của tên trên nền màu theo loại, `initialsOf()` trong `pos.js` (bỏ chữ "Combo 5 lần", "Liệu trình", phần trong ngoặc để các gói không ra cùng một chữ).
- *Quét mã*: từ 1024px không có cột chọn hàng, ô quét nằm trên đơn hàng (gõ tên thì hiện danh sách xổ xuống, tìm mọi loại), nút Chọn hàng mở hộp thoại; điện thoại mở sẵn tab Đơn hàng.
- **Cột đơn hàng** đổi theo bề rộng của chính nó (container query), không theo màn hình: `poscart` ≥ 44rem chia đôi đơn hàng | tiền; `posorder` ≥ 30rem mỗi mặt hàng một dòng (≥ 40rem thêm ô bảng giá cùng dòng); `posmoney` ≥ 27rem hình thức trả và ô tiền chung một dòng. Màn hình cao ≥ 800px và cột ≥ 27rem: chỉ danh sách mặt hàng cuộn, phần tiền luôn thấy; còn lại cả cột cuộn, nút Thanh toán dính đáy.

Test: `tests/Feature/Sales/SalesSettingsTest.php`.

## Chỉ định nhân viên thực hiện (25/12/2026, quyết định #152)
Bật ở Cài đặt bán hàng (cần bật Giao việc trước, không thì nút bị khóa và ghi rõ bật ở đâu). Tắt: người bán là người thực hiện, màn hình như cũ.
- **Màn Bán hàng:** ô Nhân viên bán (kể cả khi tắt Hoa hồng), dưới là ô **Nhân viên thực hiện** (`Partials/PerformerBox.vue`), không bắt buộc, chọn tối đa 20 người, vai trò Kỹ thuật đứng đầu. Chỉ người có `tasks.assign` thấy (prop `performers`, null = không có ô). Chọn người rồi mới mở thêm: việc cần làm, ngày, giờ hẹn, địa chỉ (điền theo khách, đã gõ tay thì giữ), ghi chú.
- **Thanh toán:** `pos.store` nhận `task` {staff[], title, date, time, address, note}. `SaleService::checkout` kiểm tra trước khi ghi (`SaleAssignment::from`, lỗi ở khóa `task.*`), rồi tạo hóa đơn và việc trong cùng một transaction; thông báo gửi sau khi lưu xong. Mỗi hóa đơn một việc (`idempotency_key` = `sale-<id>`), gửi trùng không ra hai việc. Để trống thì không tạo việc.
- **Phụ thuộc:** Tasks phụ thuộc Sales nên Sales chỉ biết `Contracts\AssignsTasks`; module Tasks cài đặt và bind. Mọi chỗ trong Sales gọi qua `Support\SaleAssignment`.
- Hoa hồng không đổi: vẫn tính cho nhân viên bán. Đơn chờ nhớ phần đã chọn (mở lại thì bỏ người không còn nhận việc được, ngày đã qua thì về hôm nay). Sau mỗi đơn ô này trống lại. Hộp "Đã lập hóa đơn" ghi đã giao cho ai, vẫn còn nút giao thêm việc.
- Máy tính bảng (hai cột, dưới 1024px): nút Thanh toán nay bám đáy màn hình, vì phần giao việc làm cột tiền dài ra. Thanh chứa nút (`.pos-payline`) luôn nền đặc khi bám đáy; `.pos-cart` dùng `overflow: clip`, đổi thành `hidden` thì nút hết bám đáy.
- Test: `tests/Feature/Tasks/SaleAssignTest.php`.

## Sửa giá khi bán (24/12/2026, quyết định #137)
- Điều kiện: cửa hàng bật `edit_price` **và** người bán có quyền `sales.discount` (`SalesSettings::canEditPrice`, prop `canEditPrice`). Server kiểm tra lại ở `pos.quote` và `pos.store` (`allow_price`); không đủ điều kiện mà gửi giá khác giá gốc thì báo lỗi `lines.N.price`.
- Bấm vào giá của mặt hàng trong giỏ (sản phẩm, dịch vụ, combo, liệu trình) để nhập, nút **Về giá gốc** để bỏ. Ô nhập ở `Partials/PriceEditor.vue`, tách riêng để không bị vẽ lại lúc đang tính tiền (gõ nhanh không mất số). Số đang gõ được tính ngay, đơn chờ giữ giá đã sửa, đổi bảng giá thì về giá của bảng mới.
- Giá sửa chỉ thuộc đơn đó, danh mục giữ nguyên. Giảm giá dòng, giảm hạng, giảm hóa đơn, thuế, hoa hồng đều tính trên giá mới.
- `sale_lines.unit_price` = giá bán, `sale_lines.list_price` = giá gốc (chỉ có khi đã sửa, migration `2026_12_24_100001`). Giỏ hàng và chi tiết hóa đơn có ghi giá gốc, bản in chỉ có giá bán.
- Gói bán cao hơn giá mẫu: `PackageService::issue` nhận `list_price` để gói ghi đúng số khách trả.
- Bán gói từ trang Gói của khách (`PackageCheckout`) không sửa giá.

## Bán sản phẩm ghép (24/12/2026, quyết định #138, #140)
Sản phẩm dựng từ linh kiện, khai báo ở trang Sản phẩm ghép (xem `docs/modules/catalog.md`).
- Bấm vào sản phẩm ghép (hoặc quét mã) thì mở hộp **chọn cấu hình** (`Partials/OptionPicker.vue`; điện thoại là tấm kéo từ dưới lên): các lựa chọn mặc định đã chọn sẵn, giá và cảnh báo thiếu linh kiện đổi ngay khi bấm. Sản phẩm không có nhóm lựa chọn thì vào đơn luôn.
- Cùng cấu hình thì cộng số lượng, khác cấu hình thì thành dòng riêng. Bấm vào dòng lựa chọn trong đơn để đổi (lấy lại công thức mới nhất; giá sửa riêng trước đó về giá của cấu hình mới).
- Chỉ bán nguyên bộ (không số lẻ), kể cả đơn vị cho phép số lẻ.
- **Tồn**: thẻ hàng ghi số bộ còn ghép được. Trang bán hàng cộng nhu cầu của cả đơn (hàng bán lẻ + linh kiện của mọi bộ) để cảnh báo; server kiểm tra lại khi thanh toán, thiếu thì không lập hóa đơn (trừ khi bật tồn âm).
- **Server** (`SaleService`): dòng nhận `options` (id các lựa chọn; bỏ trống = mặc định); lỗi ở khóa `lines.N.options`. Giảm giá, sửa giá, hoa hồng, bảng giá tính trên giá đã cộng lựa chọn. Dữ liệu tính tiền trả về trình duyệt không có giá vốn, linh kiện.
- **Lưu** (migration `2026_12_24_200002`): `sale_lines.options` (null = hàng thường; mảng `[{group, name, price}]`), bảng `sale_line_components` (tên, đơn vị, số lượng **cho một bộ**, giá vốn lúc bán). `sale_lines.cost_price` = tổng giá vốn linh kiện một bộ, nên lãi gộp trong báo cáo đúng.
- **Trả hàng**: trả nguyên bộ, nhập lại đúng các linh kiện đã xuất theo giá vốn lúc bán, dù công thức sau đó đã đổi.
- Chi tiết hóa đơn, bản in, trang trả hàng, trang của khách đều ghi lựa chọn ("Loại cột: Inox · Phụ kiện: Khung đỡ"); chi tiết hóa đơn có thêm mục *Linh kiện đã xuất kho*.

## Khách hàng ở trang Bán hàng (24/12/2026, quyết định #134, #135, #136)
`Partials/CustomerBox.vue` (v-model = một dòng của `pos.customers`), chiếm trọn dòng ở đầu cột đơn hàng:
- **Đã chọn khách:** ảnh, tên, hạng, SĐT; 4 ô Công nợ (cam khi > 0), Gói đang có (tổng số buổi còn, hạn gần nhất; cam khi còn ≤ 7 ngày; ẩn khi tắt tính năng Combo & liệu trình), Tổng chi tiêu (còn bao nhiêu lên hạng), Lần mua gần nhất; ghi chú của khách trên nền vàng. Khung hẹp (< 37rem): 2 × 2 ô, bấm ô Gói / Lần mua để mở Thông tin / Lịch sử mua.
- **Thêm khách hàng nhanh:** nút nằm cuối kết quả tìm, cần `customers.create` (prop `customerForm`, null = không có quyền). Hộp thêm khách là form đầy đủ dùng chung với trang Khách hàng (`Components/CustomerFormDialog.vue`, xem `customers.md`). Gõ tên: luôn có nút (khách có thể trùng tên), tên tự điền và viết hoa. Gõ số: chỉ có nút khi đủ 10 số và chưa khách nào dùng, số tự điền; chưa đủ 10 số thì nhắc gõ đủ. Không có kết quả thì bấm Enter cũng mở hộp. Lưu xong khách vào đơn luôn.
- `POST /pos/customers` (`pos.customers.store`, quyền `sales.pos` + `customers.create`) dùng `Customers\Services\CustomerForm::create` (gửi multipart vì có thể kèm ảnh): chỉ họ tên bắt buộc, SĐT có nhập thì đúng 10 số và không trùng; trả về cùng dạng với `pos.customers`.
- Mọi route `/pos/*` có `throttle` **tên riêng** (`pos-find`, `pos-customer`, `pos-customer-add`, `pos-quote`, `pos-store`): trước đây đếm chung, quét và tìm nhanh có thể làm nút Thanh toán báo lỗi 429.

## Quy tắc
- **Giá luôn tính ở server** (`SaleService::quote`, route `pos.quote`); màn hình không tự tính. Bấm Thanh toán gửi kèm `expected_total`, lệch thì không lập hóa đơn.
- **Giảm giá** (cần quyền `sales.discount`): theo từng dòng và/hoặc cả hóa đơn, mỗi nơi chọn ₫ hoặc %. Thứ tự: giảm dòng, giảm hạng thành viên (tự áp khi có khách, tắt được cho từng hóa đơn), giảm cả hóa đơn (tính trên phần còn lại). Phần giảm hạng + giảm hóa đơn chia cho từng dòng theo tỷ lệ thành tiền (dư chia cho dòng có phần lẻ lớn nhất) để hoa hồng và trả hàng sau này tính theo dòng.
- **Hoa hồng:** mọi dòng tính cho nhân viên bán của hóa đơn (nhớ lựa chọn lần cuối ở trình duyệt). API vẫn nhận `lines.*.staff_id` nếu có. Tính lại theo giá bán thực tế sau mọi khoản giảm, chốt vào dòng hóa đơn.
- **Giá theo số lượng:** POS gợi ý "Từ N được giá X" kèm nút Áp dụng; server chỉ nhận bảng giá khi đủ số lượng tối thiểu, không thì dùng giá bán lẻ.
- **Thanh toán** nhiều phương thức. Tiền thừa chỉ trả từ tiền mặt (khoản tiền mặt lưu đã trừ tiền thừa). Thiếu tiền thì ghi công nợ: cần khách và quyền `sales.debt`.
- **Kho:** trừ qua `StockService::issue`, giá vốn chụp vào dòng. Không đủ tồn thì không lập hóa đơn (trừ khi bật tồn âm).
- **Làm tròn và thuế** theo `Setting::finance()`; phần làm tròn ghi riêng (`rounding_amount`).
- **Chống trùng:** `idempotency_key` do trình duyệt sinh; cùng khóa chỉ ra một hóa đơn.
- Hóa đơn không sửa, không xóa. Sai thì trả hàng (S2). Tên khách, tên/giá/giá vốn/hoa hồng từng dòng đều là bản chụp.
- **Đơn chờ** lưu ở `localStorage` của trình duyệt (không có bảng), mất khi xóa dữ liệu trình duyệt.

## API công khai
`SaleService::quote(array, options)`, `checkout(array, actorId, options)`, `detail(Sale)`. S2 thêm `refund`, `forCustomer`.

`Services\SellerJournal` (chỉ đọc, cho nhật ký của module Tasks): `counts`, `days`, `list` hóa đơn theo `sold_by`, không tính hóa đơn đã trả hết, bỏ qua các hóa đơn nằm trong truy vấn `$except`. Chỉ mục `sales(sold_by, sold_at)`.

`Services\SaleSearch` (trang Hóa đơn, chỉ đọc): `static normalize(array $input, ?CarbonImmutable $now)` (tham số địa chỉ trang → bộ lọc; `period` null = mọi ngày), `query($f)` (Builder hóa đơn, chưa sắp xếp), `summary($f)` {count, total, paid, debt, returned}, `list($f, $perPage)` (phân trang, dòng gọn cho danh sách), `items($f, $withProfit)` (mặt hàng đã bán: qty, invoices, revenue, profit; đã trừ hàng trả), `itemOptions($term)` (mặt hàng đã từng bán, lấy từ `sale_lines`), `itemName($item)`.

Route JSON: `sales.lookup` (`/sales/lookup?kind=customer|item&q=`, gợi ý cho ô lọc), `sales.preview` (`/sales/{id}/preview`: {sale, returns, can_return}). Cả hai cần `sales.view`, giới hạn 120 lần/phút.

`Services\CustomerPurchases` (chỉ đọc, cho trang của khách ở module Portal): `forCustomer($customerId, $perPage)` (phân trang, dòng gọn), `detail($customerId, $saleId)` (null nếu không phải hóa đơn của khách đó). Chỉ trả khóa khách được xem: không ghi chú, hoa hồng, nhân viên, giá vốn.

`SaleService::brief(int $id)`: thông tin gọn của một hóa đơn cho module khác (Giao việc): mã, khách, SĐT, các dòng hàng với số lượng còn lại sau khi trả hàng; null nếu không có.

`Services\SalesReport` (chỉ đọc, cho trang Cửa hàng của module Reports; ngày giờ so sánh bằng chuỗi): `totals`, `returnTotals` (trả hàng theo `returned_at`, kể cả hóa đơn kỳ trước; thuế và giá vốn trả tính theo tỷ lệ số lượng), `series($from,$to,$bucket)`, `byType` (doanh thu theo loại dòng, trừ phần trả), `payments` (theo phương thức + công nợ + tiền hoàn theo `refund_method`), `items` (mặt hàng, đã trừ phần trả), `staff` (theo `staff_id`, thiếu thì người bán; hoa hồng trừ theo tỷ lệ trả), `buyerIds`, `customersBoughtBefore`, `walkinOrders`, `customerSpending`, `sellerTotals($userId,...)`, `recent($limit, ?$sellerId)`. Doanh thu dòng = `line_total` (+ `tax_amount` nếu giá chưa gồm thuế).

## Bảng
`sales`, `sale_lines`, `sale_payments` (migration `2026_11_27_100001`), `sale_line_components` (linh kiện của sản phẩm ghép). Cột `returned_total`, `returned_qty` để sẵn cho trả hàng.

## Quyền
`sales.pos|view|discount|debt|return|backdate|settings`. Cashier: pos, view, discount, debt. Manager thêm return, backdate, settings.

Trang Hóa đơn: ai có `sales.view` cũng xem mọi hóa đơn; lọc theo nhân viên và tab Mặt hàng đã bán cần `reports.view` (không có quyền thì server bỏ qua `seller`, `tab=items`).

**Đổi ngày giờ hóa đơn (`sold_at`):** cần `sales.backdate`; không cho tương lai (chừa 5 phút), không lùi quá 1 năm; lệch dưới 1 phút coi như không đổi. Mã hóa đơn đánh số theo ngày hóa đơn. Sổ kho, công nợ, gói cấp cho khách vẫn ghi theo thời điểm nhập thực tế.

## Để sau
Trả hàng (S2); bán gói trong giỏ (S3, phải sửa `PackageService::issue` để hóa đơn là nơi duy nhất ghi tiền, công nợ, chi tiêu); ca làm việc (thêm `shift_id`).

## S2 — Trả hàng

- Quyền `sales.return` (mặc định chỉ quản lý). Route `GET /sales/{sale}/return`, `POST .../return/preview` (tính trước), `POST .../return`.
- `SaleReturnService`: hoàn tiền theo tỷ lệ số lượng trên giá thực thu của dòng (sau mọi giảm giá, cộng thuế nếu giá chưa gồm thuế); lần trả cuối của một dòng nhận phần dư.
- Hàng quản lý tồn nhập lại kho theo giá vốn lúc bán (`StockService::returnToStock`, lý do `sale_return`); dịch vụ chỉ hoàn tiền.
- Hóa đơn còn nợ: ưu tiên trừ vào công nợ (`CustomerService::offsetDebt`, sổ loại `adjust`), phần còn lại hoàn theo phương thức chọn.
- Giảm `total_spent` của khách bằng giá trị hàng trả. Trạng thái hóa đơn: `completed` → `partial_return` → `returned`.
- Bảng `sale_returns`, `sale_return_lines`, cột `sale_lines.returned_amount`. Gửi lại cùng `idempotency_key` không tạo phiếu thứ hai. Dòng gói không trả tại đây.

## S3 — Bán gói trong giỏ

- Dòng `type = package`: bắt buộc có khách, số lượng 1 mỗi dòng, giá lấy từ mẫu gói, hoa hồng bán theo định mức của gói trên giá sau giảm.
- Khi lập hóa đơn, `PackageService::issue` được gọi với `sale_id`: gói ghi giá bán = số khách thực trả cho dòng, KHÔNG tự ghi chi tiêu/công nợ (hóa đơn ghi một lần). `sale_lines.customer_package_id` trỏ tới gói đã cấp.
- Dòng gói trên hóa đơn không trả hàng được. Từ 16/12/2026 gói bán qua hóa đơn **hủy / hoàn tiền ở trang Gói của khách** (hóa đơn giữ nguyên; tiền hoàn tự nhập, trừ doanh thu theo ngày hủy; chi tiêu khách giảm đúng giá gói = số đã trả cho dòng gói).
- POS có tab "Gói" và nhắc "khách còn gói …" khi chọn khách (`GET /pos/customers/{id}/packages`).

## Lịch sử
- 14/12/2026: gói bán trong hóa đơn lùi ngày lấy ngày mua = `sold_at` (hạn dùng tính từ đó). POS: lúc chờ server tính lần đầu hiện tổng ước tính (mờ) thay vì "0 ₫".

## Hạn dùng gói ở POS (16/12/2026)
- `SaleController::packageRow` trả thêm `validity_label` ("1 tháng" / "30 ngày" / null): thẻ combo / liệu trình hiện "Combo · Hạn 1 tháng" (hoặc "Không hạn"), dòng gói trong đơn hiện "1 gói, hạn 1 tháng từ ngày bán".
- `pos.customer_packages` và `pos.customer_profile` (gói đang có) trả thêm `expires_on`, `days_left`, `warranty_left_days`, `remaining` (tổng buổi còn, null nếu có dịch vụ không giới hạn) qua `packageBrief()`. Thẻ khách hiện "Còn N gói (M sắp hết hạn)" (còn ≤ 7 ngày); hộp thoại Thông tin hiện từng gói "hạn đến dd/mm/yyyy (còn N ngày) · còn K buổi".
- Chạy thử trên trình duyệt: thẻ combo hiện "Hạn 180 ngày" / "Không hạn", dòng gói trong đơn, thẻ khách "Còn N gói", hộp Thông tin hiện hạn + số buổi còn. Sửa: câu "Bán combo / liệu trình cần chọn khách hàng" hiện 2 lần (cảnh báo trên máy + lỗi `lines.i.id` của server tính tiền) → chỉ hiện cảnh báo khi dòng chưa có lỗi server.

## Thông báo (16/12/2026 (đợt 5))
`Sales\Support\SaleNotices`: `created()` gọi cuối `SaleService::doCheckout` — **Đơn hàng mới** (`sale.created`, quyền `sales.view`, mặc định chỉ nhóm Telegram, chỉ báo đơn ≥ ngưỡng ở Cài đặt > Thông báo > Giờ gửi) và **Bán ghi nợ** (`sale.debt`, quyền `sales.debt`, kèm tổng nợ hiện tại của khách); `returned()` gọi trong `SaleReturnService::doCreate` — **Trả hàng / hoàn tiền** (`sale.return`, quyền `sales.return`, thêm người bán). Không báo người vừa thao tác.

## Xóa dữ liệu (18/12/2026, đợt 16)
`Sales\Support\SalesWipe`: mục **Bán hàng** (hóa đơn, phiếu trả) và 2 mục ẩn gỡ liên kết gói / khách trên hóa đơn còn lại. Trả hàng của hóa đơn có sản phẩm đã bị xóa: chỉ hoàn tiền, không nhập kho (`SaleReturnService` kiểm tra `stockProfile`). Khai ở khóa `wipe` trong `module.php`, xem `docs/modules/core.md`.

## Loại cửa hàng (18/12/2026, đợt 18)
- Tắt **Combo & liệu trình**: POS bỏ tab Combo, Liệu trình và gói ở ô tìm, hàng vừa bán, hồ sơ khách; `SaleService` từ chối dòng gói; đơn chờ có gói thì bỏ dòng đó và báo. Bộ lọc loại hàng bỏ Combo / Liệu trình. Hóa đơn cũ có gói vẫn xem, in, trả hàng như thường.
- Tắt **Hoa hồng**: ẩn ô Nhân viên bán; server luôn ghi `sold_by` = người đang đăng nhập (trừ khi bật Chỉ định nhân viên thực hiện: vẫn chọn được người bán). Ẩn nhân viên từng dòng ở chi tiết hóa đơn.
- Tắt **Sản phẩm ghép** (24/12/2026): ô tìm, quét mã, hàng vừa bán / bán chạy không có sản phẩm ghép; `SaleService::build` từ chối dòng đó (lỗi `lines.N.id`); đơn chờ có sản phẩm ghép thì bỏ dòng và báo. Hóa đơn cũ vẫn xem, in, trả hàng (nhập lại linh kiện), báo cáo kỳ cũ đủ số.
- Tắt **Giao việc** (25/12/2026): ẩn nút Giao việc ở hộp "Đã lập hóa đơn" và khung Công việc ở chi tiết hóa đơn (`Components/SaleTasks.vue`, `TaskAssignDialog.vue`, xem `docs/modules/tasks.md`). Đang mở hộp Giao việc thì quét mã vạch không thêm hàng vào đơn mới.

## Lượt sử dụng, bảo hành gói trong trang Hóa đơn (22/12/2026)
- Danh sách xen 3 loại dòng không phải hóa đơn, lấy từ sổ của module Packages (`Packages\Services\PackageActivity`), **không tạo hóa đơn 0 đồng, không tính vào số hóa đơn, doanh thu và tab Mặt hàng**:
  - `use` "Sử dụng Combo gội đầu lần 2", `warranty` "Bảo hành ... lần 1" (0 ₫, mã GK, người thực hiện, "Còn 8/10 buổi"). Gói nhiều dịch vụ ghi rõ dịch vụ và đếm riêng: "Sử dụng Liệu trình trị mụn: Lấy nhân mụn lần 2". Lượt hoàn tác không hiện, không đếm. Dữ liệu cũ tự có.
  - `sold`: gói bán ở trang Gói của khách trước 22/12/2026 (`sale_id` rỗng), hiện theo mã GK với giá bán, nợ, phương thức.
- `SaleSearch::list` ghép UNION hóa đơn với `PackageActivity::timeline` rồi phân trang; dòng có `kind` (invoice | use | warranty | sold), `key` ("use:12"), `tags`. `extras($f)` = {uses, sold, sold_total}. Bộ lọc áp dụng cho cả hai loại dòng: lọc hình thức thanh toán, "Có ghi nợ" thì lượt dùng không khớp; khách lẻ, "Có trả hàng", loại Sản phẩm / Dịch vụ thì không có dòng gói nào.
- Lọc nhanh trên danh sách (`kind` = sale | use | warranty): Tất cả | Mua hàng | Sử dụng | Bảo hành. Chỉ ở tab Hóa đơn, ẩn khi tắt Combo & liệu trình.
- Loại hàng (`type`) tách **Combo** và **Liệu trình** (`combo`, `course`); địa chỉ cũ `type=package` vẫn chạy. Nhãn loại: `SaleSearch::tag` + `Partials/TypeTag.vue`, chữ ở `Partials/types.js`; `package` ("Gói") chỉ còn khi không tìm thấy mẫu.
- Bấm một lượt mở panel gói (`Partials/PackageDetail.vue`, route JSON `sales.package` = `/sales/packages/{id}`, quyền `sales.view`): thông tin gói, số buổi còn, mọi lượt đã dùng, nút Hóa đơn mua và Mở gói của khách. Chi tiết hóa đơn có gói thì dưới dòng gói liệt kê các lượt (`lines[].package`, `Partials/PackageUses.vue`, quá 5 lượt thì gập).

## Bán gói ở trang Gói của khách ra hóa đơn (22/12/2026)
`Services\PackageCheckout` cài đặt `Packages\Contracts\SellsPackages` (bind ở `SalesServiceProvider`): lập hóa đơn một dòng gói qua `SaleService::checkout`, không tự giảm theo hạng, tổng tiền làm tròn theo cài đặt cửa hàng, lỗi trả về đúng ô của hộp Bán gói. Quyền vẫn là `customer_packages.sell` / `discount`.
