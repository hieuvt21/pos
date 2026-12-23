# Module Catalog (Sản phẩm)

Phụ thuộc: Core. Port từ Almira, bỏ tồn đầu kỳ, thêm xóa mềm.

## Bảng
`categories`, `units` (có `is_default`, mỗi sản phẩm một đơn vị, không quy đổi), `price_lists` (một bảng mặc định "Bán lẻ"), `products` (xóa mềm; `code` SP-00001; `barcode` duy nhất, có thể trống; `track_stock`; `cost_price`; `qty_pricing`), `product_prices` (giá theo bảng giá, `min_qty` cho giá theo số lượng).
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

## Việc để sau
Nhập/xuất Excel sản phẩm, in tem mã vạch, tự sinh mã vạch nội bộ.

## Lịch sử
- 16/12/2026: chi tiết sản phẩm bỏ 2 dòng "Định mức hoa hồng" / "Hoa hồng", thay bằng icon (i) cạnh giá bán lẻ (`CommissionTip`).
- 14/12/2026: trang Sản phẩm lấy số tồn thật qua interface `Catalog\Contracts\StockReader` (Inventory đăng ký cài đặt); không có module Kho thì hiện 0. Test ở `StockPagesTest`.

## Xóa dữ liệu (18/12/2026, đợt 16)
`Catalog\Support\CatalogWipe`: mục **Sản phẩm** (sản phẩm, giá, danh mục, ảnh; kéo theo phiếu kho và tồn; giữ đơn vị tính, bảng giá). `defaults()` tạo lại đơn vị "Cái", bảng giá "Bán lẻ" sau khi xóa tất cả. Khai ở khóa `wipe` trong `module.php`, xem `docs/modules/core.md`.

## Loại cửa hàng (18/12/2026, đợt 18)
Tắt **Hoa hồng**: ẩn mục Hoa hồng nhân viên ở form, chi tiết và danh sách sản phẩm. Định mức đã lưu giữ nguyên và không chặn khi hạ giá.
