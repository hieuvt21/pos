# Module Catalog (Sản phẩm)

Phụ thuộc: Core. Port từ Almira, bỏ tồn đầu kỳ, thêm xóa mềm.

## Bảng
`categories`, `units` (có `is_default`, mỗi sản phẩm một đơn vị, không quy đổi), `price_lists` (một bảng mặc định "Bán lẻ"), `products` (xóa mềm; `is_assembled` = sản phẩm ghép; `code` SP-00001; `barcode` duy nhất, có thể trống; `track_stock`; `cost_price`; `qty_pricing`), `product_prices` (giá theo bảng giá, `min_qty` cho giá theo số lượng).
Migration tạo sẵn đơn vị "Cái" và bảng giá "Bán lẻ". Xóa sản phẩm: đặt `barcode = null` rồi xóa mềm; mã sản phẩm giữ lại cho lịch sử hóa đơn.

## API công khai
- `CatalogService::find($id)`, `search($term)`
- `CatalogService::posSearch($term, $limit, ?array $inStockIds = null)`: hàng cho trang Bán hàng; có `$inStockIds` thì chỉ lấy sản phẩm trong danh sách hoặc không quản lý tồn.
- `CatalogService::findByBarcode($code)`: khớp mã vạch trước, không có thì khớp mã sản phẩm; chỉ sản phẩm đang bán.
- `CatalogService::priceFor($product, $qty, $priceListId = null)`: bảng giá chỉ định > giá theo số lượng (mức min_qty cao nhất đạt tới, khi `qty_pricing`) > giá bán lẻ.
- Cờ `products.track_stock`: Inventory/Sales dùng để biết có trừ kho hay không. Số tồn thật nằm ở Inventory (`stock_movements`).
- `products.cost_price`: ban đầu nhập tay; Inventory cập nhật bình quân khi có nhập hàng (qua `CatalogService::setCostPrice($id, $cost)`).
- Giá vốn (`products.cost_price`) chỉ gửi xuống và sửa được với quyền `inventory.cost` (không phải `products.update`); thiếu quyền thì form không có ô giá vốn, sửa sản phẩm giữ nguyên giá vốn cũ, thêm mới thì 0.
- **Hoa hồng nhân viên của sản phẩm:** cùng ô "Định mức" như Dịch vụ (nút ₫ / % gắn liền ô nhập, ô Hoa hồng chỉ đọc cùng một dòng, tính ngay khi gõ; component `resources/js/Components/CommissionField.vue`). Cột `products.commission_type` (`amount` | `percent`, mặc định `amount`) và `commission_value` (mặc định 0); migration `..._200001`. Số tiền hoa hồng **không lưu**.
  - Hoa hồng hiển thị trong form, chi tiết và danh sách **tính trên giá bán lẻ** (bảng giá mặc định). Chi tiết sản phẩm không hiện thẳng định mức / hoa hồng: icon (i) `CommissionTip` cạnh "Giá bán lẻ" (rê chuột hoặc chạm), chỉ có khi sản phẩm có hoa hồng. Quy tắc: `Core\Support\Commission::amount($type, $value, $price)` (₫ = đúng số tiền; % = % của giá; không vượt giá; làm tròn theo số lẻ tiền tệ).
  - Kiểm tra: % tối đa 100 (2 chữ số thập phân); định mức tiền tối đa bằng giá bán lẻ ("Hoa hồng không được lớn hơn giá bán lẻ"). Không gửi định mức thì mặc định 0 (sửa sản phẩm bằng client cũ không làm mất định mức đã có).
  - **Khi bán (Sales):** tính lại theo giá bán thực tế của từng dòng bằng `Commission::amount($p->commission_type, $p->commission_value, $unitPrice)` rồi nhân số lượng, lưu bản chụp vào dòng hóa đơn. Giá sỉ / giá khác vẫn dùng cùng định mức: % theo giá dòng đó; tiền cố định bị chặn ở giá dòng.
- `CatalogService::lookupByCodes($keys)`: tra sản phẩm theo mã hoặc mã vạch (nhập Excel của Inventory).
- `CatalogService::trackedProducts($search, $categoryId)`, `productBrief($id)`, `briefs($ids)`, `categoryOptions()`: dữ liệu dạng mảng cho trang Tồn kho, thẻ kho và phiếu kho của Inventory.
- `CatalogService::categoriesOf($ids)`: `[product_id => {id, name}]` danh mục của sản phẩm (kể cả sản phẩm xóa mềm), cho báo cáo danh mục bán chạy.
- `CatalogService::stockProfile($id)`: mảng `id, track_stock, allow_decimal, cost_price, min_stock` cho Inventory (gồm cả sản phẩm xóa mềm); null nếu không có.
- `units.allow_decimal` (mặc định tắt): đơn vị cho phép số lượng lẻ (kg, lít). `products.min_stock` (mặc định 0): ngưỡng cảnh báo sắp hết, nhập ở form sản phẩm khi bật quản lý tồn. Migration `..._300001`.

## Sản phẩm ghép (24/12/2026, quyết định #138, #139, #142)
Sản phẩm dựng từ linh kiện (vd. hệ thống lọc tổng: cột + van + vật liệu lọc). Bán theo giá riêng, kho trừ theo linh kiện.
- **Menu riêng Sản phẩm ghép** (`/assembled-products`, route `assembled_products.*`, quyền `assembled_products.view|create|update|delete`). Trang Sản phẩm không hiện và không tạo loại này; thao tác lên sản phẩm ghép qua route `products.*` cũ thì chuyển sang trang mới, không đổi gì.
- `AssembledProductController` kế thừa `ProductController` (hằng `ASSEMBLED`, `PREFIX`, `NOUN`), cùng dùng `Products/Index.vue` với prop `assembled`: cột Cấu tạo, Ghép được thay cho mã vạch, đơn vị, ghi chú; form có phần Cấu tạo thay cho giá vốn, tồn kho. Máy tính bảng ngang: cấu tạo nằm dưới tên. Chọn sẵn đơn vị "Bộ" nếu có.
- **Chuyển sản phẩm thường thành sản phẩm ghép**: nút ở khung chi tiết (cần `products.update` và `assembled_products.update`), mở form ở trang mới qua `?from=<id>`; giữ mã, giá, hóa đơn cũ. Đang là linh kiện hoặc còn tồn thì không chuyển được. Không có chiều ngược lại.
- **Khai báo** (`Partials/AssemblyEditor.vue`, `PartList.vue`): *Linh kiện cố định* (bộ nào cũng có, kèm số lượng) và *nhóm lựa chọn* giống khai báo biến thể: tên nhóm, Chọn một / Chọn nhiều, Bắt buộc chọn; mỗi lựa chọn có tên, **giá cộng thêm** (≥ 0), chọn sẵn, linh kiện trừ kho (có thể để trống, vd. công lắp đặt). Cuối form có bảng *Giá từng cấu hình*: giá, số bộ ghép được, vốn và lãi (quyền `inventory.cost`).
- **Giá một bộ** = giá của sản phẩm theo bảng giá + tiền cộng thêm của các lựa chọn. Danh sách ghi "Từ …" (nhóm bắt buộc lấy lựa chọn rẻ nhất).
- **Không có tồn, giá vốn riêng**: luôn `track_stock = false`, `cost_price = 0`; "Ghép được N bộ" tính từ tồn linh kiện, giá vốn tính từ giá vốn linh kiện lúc bán.
- **Linh kiện** là sản phẩm thường (không lồng sản phẩm ghép). Loại không bán lẻ thì để "Ngừng bán": không hiện ở trang Bán hàng, vẫn ghép được và vẫn có cảnh báo sắp hết. Sản phẩm đang là linh kiện thì không xóa được, không chuyển thành sản phẩm ghép được; còn tồn cũng không chuyển được. Khung chi tiết ghi "Linh kiện của …".
- Giới hạn: 10 nhóm, 20 lựa chọn mỗi nhóm, 30 linh kiện mỗi chỗ. Form gửi công thức dạng chuỗi JSON (khóa `assembly`) để không vượt `max_input_vars` của PHP.
- Bảng (migration `2026_12_24_200001`): cột `products.is_assembled`; `product_option_groups`, `product_options`, `product_components` (`option_id` trống = linh kiện cố định). Sửa sản phẩm giữ nguyên id nhóm và lựa chọn cũ, vì đơn chờ ở máy bán hàng nhớ theo id.
- Mã: `Support\Assembly` (chỉ tính toán: `toArray`, `pick`, `minExtra`, `buildable`), `Services\AssemblyForm` (kiểm tra, ghi, chặn), `Exceptions\AssemblyException`. Trình duyệt dùng `resources/js/utils/assembly.js` để hiện nhanh, server luôn tính lại. Route `assembled_products.components` (tìm linh kiện).
- API cho Sales: `posProducts($ids)` (nhiều sản phẩm một lần, theo id), `posSearch`, `posByBarcode` trả thêm `assembly`; `CatalogService::pickOptions($item, $optionIds)` (tiền cộng thêm, tên lựa chọn, linh kiện của một bộ), `assemblyForSale`, `assemblyProductIds`. Cho Inventory: `watchedProducts()` (hàng đang bán và linh kiện của sản phẩm ghép đang bán) dùng cho cảnh báo sắp hết.

## Chặn trùng và phân trang
- Tên sản phẩm (chưa xóa), danh mục, đơn vị, bảng giá: không trùng, không phân biệt hoa thường nhưng phân biệt dấu ("Cá" khác "Ca"). Kiểm tra khi đang nhập qua `products.check` / `catalog.check` (dùng `useUniqueCheck('name', ...)`) và lại ở server (`Core\Support\UniqueName`). Migration `..._200002` đổi cột tên sang `utf8mb4_bin` để chỉ mục duy nhất phân biệt dấu.
- Số dòng mỗi trang: 10/15/30/50/100 (`per_page`, mặc định 15), nhớ ở `localStorage` khóa `pos.perPage`, dùng chung Khách hàng và Sản phẩm.
- Thẻ sản phẩm: mã + ảnh + trạng thái bên trái; tên, danh mục, đơn vị, tồn kho (không quản lý thì `-`), ghi chú bên phải; giá bán ở cuối, hover hiện mọi loại giá. Tồn kho hiện 0 cho tới khi có Inventory.

## Chi tiết sản phẩm và cảm ứng
- Bấm thẻ hoặc tên sản phẩm mở khung chi tiết (`Partials/ProductDetail.vue`): ảnh, trạng thái, mọi loại giá, giá vốn và lãi gộp (chỉ người có quyền sửa; server không gửi giá vốn cho người khác), tồn kho, mã vạch (sao chép), ngày tạo/sửa; nút Ngừng bán/Bán lại (`products.toggle`), Sao chép sản phẩm (mở form thêm với dữ liệu cũ, bỏ mã/mã vạch/ảnh), Sửa, Xóa.
- Quy ước cảm ứng: tooltip chỉ là phụ. Mọi thông tin trong tooltip phải xem được ở khung chi tiết, và có nút ⓘ chạm để mở Popover cùng nội dung.

## Thuế theo sản phẩm
Ô "Sản phẩm chịu thuế" trong form, mặc định tắt (`tax_rate = 0`). Bật thì chọn mức thuế (danh sách ở Cửa hàng > Tiền tệ & thuế, mặc định lấy `tax_default_rate`). Độc lập với công tắc thuế chung: module Sales sẽ quyết định có tính thuế lên hóa đơn hay không.

## Quyền
`products.view|create|update|delete`, `catalog.manage` (danh mục, đơn vị, bảng giá). Mặc định: manager đủ, warehouse xem/thêm/sửa, cashier xem.
`assembled_products.view|create|update|delete`: riêng cho Sản phẩm ghép, mặc định như trên. Migration `2026_12_24_400001` chép quyền từ `products.*` tương ứng (vai trò và quyền gán thẳng cho người dùng).

## Việc để sau
Nhập/xuất Excel sản phẩm, in tem mã vạch, tự sinh mã vạch nội bộ.

## Lịch sử
- 16/12/2026: chi tiết sản phẩm bỏ 2 dòng "Định mức hoa hồng" / "Hoa hồng", thay bằng icon (i) cạnh giá bán lẻ (`CommissionTip`).
- 14/12/2026: trang Sản phẩm lấy số tồn thật qua interface `Catalog\Contracts\StockReader` (Inventory đăng ký cài đặt); không có module Kho thì hiện 0. Test ở `StockPagesTest`.

## Xóa dữ liệu (18/12/2026, đợt 16)
`Catalog\Support\CatalogWipe`: mục **Sản phẩm** (sản phẩm, giá, danh mục, ảnh; kéo theo phiếu kho và tồn; giữ đơn vị tính, bảng giá). `defaults()` tạo lại đơn vị "Cái", bảng giá "Bán lẻ" sau khi xóa tất cả. Khai ở khóa `wipe` trong `module.php`, xem `docs/modules/core.md`.

## Loại cửa hàng (18/12/2026, đợt 18)
- Tắt **Hoa hồng**: ẩn mục Hoa hồng nhân viên ở form, chi tiết và danh sách sản phẩm. Định mức đã lưu giữ nguyên và không chặn khi hạ giá.
- Tắt **Sản phẩm ghép** (`assembled`, 24/12/2026, #142): ẩn menu, chặn trang và quyền `assembled_products.*`; `posSearch`, `posByBarcode` bỏ sản phẩm ghép (`posProducts` vẫn trả, nơi gọi tự chặn); linh kiện ngừng bán lẻ thôi cảnh báo sắp hết; ẩn "Linh kiện của". Công thức giữ nguyên, linh kiện vẫn không xóa được. Migration `2026_12_24_400001`: cửa hàng Spa (hoặc chưa chọn loại) đã có sản phẩm ghép thì chuyển sang Tùy chỉnh và bật sẵn.
