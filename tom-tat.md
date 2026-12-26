# POS Tạp hoá - Tóm tắt dự án

> Đọc file này đầu tiên trước khi làm bất cứ việc gì. Cách cập nhật tài liệu và chạy test: xem `CLAUDE.md`.
> Trả lời và viết giao diện bằng tiếng Việt. Trả lời ngắn gọn; chưa hiểu hoặc cần gì thì hỏi lại.

## 1. Mục tiêu & phạm vi

Phần mềm bán hàng (POS) cho **một cửa hàng tạp hoá, một kho**, dùng thật hằng ngày trên cPanel.

**Có làm:** bán hàng tại quầy (quét mã vạch), sản phẩm, tồn kho, nhập hàng, khách hàng + công nợ, ca làm việc, thu chi, báo cáo, phân quyền nhân viên, **trang khách hàng** (khách đăng nhập xem lịch sử mua, yêu cầu lịch hẹn; module `Portal`).

**KHÔNG làm:** nhiều chi nhánh, nhiều kho, bán hàng online, kế toán đầy đủ, app mobile riêng. Không thêm `store_id` / `warehouse_id` vào bảng.

## 2. Stack & môi trường

| Hạng mục | Chi tiết |
|---|---|
| Backend | Laravel 13, PHP ^8.4, MySQL, Spatie `laravel-permission` (+ `activitylog` đã cài, chưa dùng; `maatwebsite/excel` đã cài, Bảng công dùng PhpSpreadsheet đi kèm) |
| Frontend | Inertia 3 (`@inertiajs/vue3` ^3.11, `inertia-laravel` ^3.7) + Vue 3 (`<script setup>`) + PrimeVue 4 (^4.5, preset Aura, `@primeuix/themes` ^2) + PrimeIcons |
| Build / CSS | Vite 8 + Tailwind 4 (`@tailwindcss/vite`, **không** có `tailwind.config.js`, cấu hình bằng `@theme` trong CSS) + CSS riêng `resources/css/ui.css` (tiền tố `app-`) |
| Giao diện | Kính mờ, font Be Vietnam Pro (tự host qua `@fontsource`, subset latin + vietnamese), chỉ giao diện sáng |
| Test / chất lượng | Pest 4, Pint, Larastan |
| Dev | Windows + Laragon (Document Root của Laragon phải chứa thư mục dự án để có `pos.test`) |
| Múi giờ | `Asia/Ho_Chi_Minh` (`config/app.php` đọc `APP_TIMEZONE`, mặc định giờ Việt Nam). Ngày giờ lưu DB là giờ Việt Nam, do PHP tạo (không dùng `NOW()` của MySQL) |
| Chạy thật | cPanel: **không SSH, không Node, không Redis**. Build Vite ở GitHub Actions/máy dev; lệnh artisan chạy qua `deploy-helper.php` |

**Lưu ý phiên bản (AI hay viết nhầm cú pháp cũ):**
- Tailwind 4: `@import 'tailwindcss'`, `@theme`; không `tailwind.config.js`, không PostCSS plugin.
- Inertia 3: không Axios (XHR có sẵn), không `resolvePageComponent`; root view dùng `<x-inertia::head />` và `<x-inertia::app />`. Gọi API nhỏ bằng `fetch` (xem `useUniqueCheck`).
- PrimeVue 4 (không dùng bản 5 vì yêu cầu key). `import Aura from '@primeuix/themes/aura'`.
- `route()` của Ziggy: `@routes` trong `app.blade.php`, `import { ZiggyVue } from '../../vendor/tightenco/ziggy'` (không cài `ziggy-js`).
- Trong file route **không dùng closure** (để chạy được `route:cache`).

## 3. Kiến trúc module & quy ước code

Tự tổ chức trong `app/Modules/<Ten>/` (không dùng gói laravel-modules). `CoreServiceProvider` quét thư mục này: nạp `Database/migrations`, `routes.php` (nhóm `web`), và `<Ten>ServiceProvider` nếu có. **Thêm module mới không phải sửa file chung nào.**

```
app/Modules/<Ten>/
  module.php          # khai báo: label, depends_on, permissions, default_roles, navigation (xem docs/modules/core.md)
  routes.php
  Http/{Controllers,Requests}/  Models/  Services/  Policies/
  Database/migrations/
  Resources/js/Pages/<Tên trang>/...    # tên trang = phần sau "Pages/", phải duy nhất giữa các module
tests/Feature/<Ten>/
docs/modules/<ten>.md                   # theo docs/modules/_template.md
```
Dùng chung (không thuộc module nào): `resources/js/{Layouts,Components,composables,utils}`, `resources/css/{app.css,ui.css}`, `app/Models/User.php`, `app/Http/Middleware/HandleInertiaRequests.php`.

### Quy tắc bắt buộc
1. Module không truy cập Model của module khác; gọi qua Service công khai (vd `Sales` -> `Inventory\Services\StockService`).
2. Controller kiểu `UserController`: validate trong controller (hoặc Form Request), thông báo lỗi tiếng Việt, `redirect()->route(...)->with('success'|'error', ...)`. Logic nghiệp vụ nặng đặt trong Service.
3. **Migration chỉ thêm mới**, không sửa migration đã chạy (có dữ liệu thật trên cPanel).
4. Ghi nhiều bảng phải nằm trong `DB::transaction`. Tiền lưu số nguyên VND.
5. `SoftDeletes` cho sản phẩm, khách hàng, nhà cung cấp. Hoá đơn không xoá, chỉ huỷ/trả.
6. Mỗi route có `can:<quyền>` (hoặc `role:admin`); route cố định (`/x/check`) đặt **trước** route có `{id}`.
7. Quyền khai báo trong `module.php` của module (không sửa seeder chung); chạy `php artisan pos:sync` để đồng bộ.
8. Mã tự sinh dùng `DocumentNumber::next(...)`; tiền luôn qua `useMoney()` / `Money`, không viết cứng `₫`.
9. Mỗi module có test Pest cho logic quan trọng.
10. Form: ô đầu tự focus (dùng `AppDialog`; hộp mà ô chữ đầu tiên là Lý do / Ghi chú thì đặt `:focusFirst="false"`), lỗi hiện dưới ô, hỗ trợ bàn phím và `aria-label`, ô bắt buộc đánh dấu sao đỏ (class `app-req`).
11. **Module có bảng dữ liệu riêng thì khai `wipe` trong `module.php`** (mục ở Cài đặt app > Xóa dữ liệu, lớp xử lý theo `Core\Contracts\WipesData`, xem `docs/modules/core.md`). Dữ liệu mặc định tạo bằng migration thì khai thêm `reset_defaults`. "Tất cả" tự lấy mọi bảng từ file migration nên không phải khai; bảng phải tạo bằng `Schema::create('ten_bang'` viết thẳng tên.

Đặt tên: bảng `snake_case` số nhiều; route `<module>.<resource>.<action>`; quyền `<nhóm>.<hành động>`.

## 4. Quy ước giao diện

- Layout: trong từng trang dùng `<AppLayout title="...">`. Khung thật (menu, thanh trên, chuông, toast) là `Layouts/AppShell.vue`, `app.js` gắn một lần và **giữ nguyên khi đổi trang** (menu không mất chỗ cuộn, đỡ lag); trang không dùng khung thì thêm vào `NO_SHELL` trong `app.js`. Trong khung không dùng `route().current()` (không tự cập nhật) mà dùng `composables/useCurrentRoute.js`; trạng thái tạm (menu mở…) phải tự đóng khi `page.url` đổi.
- **Trang danh sách: có nút chọn Danh sách / Thẻ** (`Components/ViewSwitch.vue` + `composables/useListView.js`, nhớ theo từng máy, khóa `pos.<tên>.view`): điện thoại (< 768px) luôn là thẻ, không có nút; máy tính bảng dọc mặc định thẻ; từ 1024px mặc định danh sách. Thẻ dùng `.app-cards` / `.app-lcard` trong `ui.css`.
- **Phân trang:** luôn dùng `Components/AppPaginator.vue` (`‹ 1 2 3 … 20 ›` ở giữa, ô chọn số dòng sát bên phải), không dùng Paginator của PrimeVue.
- CSS riêng `ui.css`, tiền tố class và biến **`app-`** (`.app-panel`, `--app-glass`); `.glass` là thẻ kính mờ. Màu chủ đạo do cài đặt Giao diện của cửa hàng quyết định (biến `--p-primary-*`, xem `useBranding`).
- Trang theo mẫu `Users/Index.vue`: `<Head>` + `<AppLayout>`, panel `app-panel app-fill`, `DataTable`, thêm/sửa trong `AppDialog`, `useForm`, xoá bằng `useConfirm`.
- **Thao tác quan trọng hỏi mật khẩu** (quyết định #124): xóa / đổi quyền / tải dữ liệu ra ngoài thì dùng `usePasswordGate()`: `confirmImportant({...})` thay `confirm.require`, `guard(action, {header})` bọc thao tác lưu không có hộp xác nhận. Server gắn middleware `RequireRecentPassword` (hoặc gọi `PasswordGate::ensure`). Hộp đã có ô mật khẩu riêng (Xóa dữ liệu) thì gọi `PasswordGate::check`. Test gọi các route này thêm `->withSession(passwordConfirmed())`.
- Component dùng chung: `AppDialog` (dùng thay `Dialog`), `FieldStatus`, `PhoneInput`, `ImageInput`, `AvatarPicker`, `UserAvatar`, `BrandMark`, `CommissionField` (ô định mức hoa hồng), `HelpTip` và `FieldLabel` (chú thích). Toast và ConfirmDialog đã có sẵn trong layout.
- **Chú thích ẩn sau biểu tượng ?:** mọi lời giải thích (hướng dẫn nhập, ý nghĩa tùy chọn) dùng `HelpTip` (bấm biểu tượng ? thì hiện khung nội dung, bấm ra ngoài hoặc Esc để đóng); với ô nhập dùng `<FieldLabel for="id">Tên<template #help>Nội dung</template></FieldLabel>` (biểu tượng nằm ngoài thẻ `<label>`; phím Tab bỏ qua biểu tượng này). **Không** viết thêm dòng `field-hint` dưới ô nhập. Vẫn để hiện sẵn: lỗi, cảnh báo cần thấy ngay (ví dụ "Màu hơi sáng"), trạng thái (Đang tải, Mặc định) và dữ liệu phụ.
- Cờ giao diện cá nhân (thanh bên ghim/tự thu, ảnh nền) lưu localStorage (`pos.ui`).
- **Thanh bên tự ẩn** (quyết định #143): mở / thu do `composables/useAutoHideAside.js` đặt lớp `is-open` trên `.app-aside`. CSS lúc thu gọn viết theo `.app-aside:not(.is-open)`, **không dùng `:hover` / `:focus-within`** (mục vừa bấm còn giữ focus, máy cảm ứng giữ hover, nên thanh bị kẹt mở). Số thông báo lúc thu gọn đặt rời ở góc biểu tượng để các biểu tượng luôn thẳng hàng. Kiểu lúc thu gọn **không được đổi chiều cao** của tên nhóm hay mục nào (mục nhảy dọc thì dễ bấm nhầm).
- **Trường bắt buộc:** dấu sao đỏ ngay sau nhãn: `<span class="app-req" aria-hidden="true">*</span>`. Trường tùy chọn thì KHÔNG ghi "không bắt buộc".
- **Tự viết hoa chữ cái đầu** ở mọi ô nhập chữ (`utils/autoCapitalize.js`, cài ở `app.js`). Tên người (khách, người dùng, chủ cửa hàng) thêm `data-cap="words"` để viết hoa đầu mỗi từ. Ô mã/mã vạch/tên đăng nhập/email/số/mật khẩu/tìm kiếm tự được bỏ qua; ô khác muốn tắt thì thêm `data-nocap`. Ô mới phải đặt `id` không chứa `code|barcode|username|login|email|phone|tax|hex` nếu là ô mã.
- **Menu:** mỗi module một nhóm riêng trong `module.php` (Khách hàng, Sản phẩm...), không gộp chung "Bán hàng".
- **Cảm ứng:** không để thông tin chỉ nằm trong tooltip (hover). Thông tin đó phải có ở khung chi tiết, và thêm nút ⓘ chạm để mở `Popover`.
- **Responsive:** mọi trang phải dùng tốt trên máy tính bảng và điện thoại: lưới `minmax(min(100%, Xrem), 1fr)`, bảng cuộn ngang, nút/ô nhập cao tối thiểu 44px, chữ ô nhập >= 16px, dialog ~96vw. Breakpoint dùng: 1023 / 767 / 480px (cuối `ui.css`).
- **Bố cục thoáng (chị Ngọc yêu cầu 18/12/2026, áp dụng cho mọi màn cũ và mới, nhất là điện thoại):** khoảng cách lấy từ thang chung trong `ui.css`, **không viết số px/rem rời**: `--app-gap-xs` 6px (nhãn - ô nhập, dòng thông tin nhỏ), `--app-gap-sm` 12px (tiêu đề hoặc hàng tiêu đề có nút - chữ bên dưới; đoạn mô tả - khối tiếp theo), `--app-gap-md` 16px (giữa các ô form), `--app-gap-lg` 24px (nhóm lớn trong một thẻ), `--app-gap-btn` 10px (giữa các nút), `--app-gap-card` (giữa các thẻ: 16px điện thoại, 20px từ 768px). Tailwind đặt margin = 0 cho mọi `p`, `h*`, `ul`, nên chỗ nào không tự đặt là chữ dính nhau: màn mới dùng `.app-sec-head` (tiêu đề + nút), `.app-desc` (đoạn mô tả), `.app-btnrow` (hàng nút). Không để chữ, nút, ô nhập nào sát nhau dưới 6px. Làm xong kiểm tra ở 390px và 820px.
- **Giao diện vs Thiết lập cửa hàng:** trang Giao diện = tên hiển thị (tối đa 12 ký tự, hiện trên thanh bên/tab), logo, màu chủ đề (17 màu hoặc tự nhập mã hex). Trang **Thiết lập cửa hàng** (menu Hệ thống, trước đây tên "Cửa hàng") = tên đầy đủ, logo, địa chỉ... in trên hóa đơn (độc lập hoàn toàn, `store_info.name` + setting `store_logo`).
- **Trang Cửa hàng** (menu Tổng quan, `/dashboard`, trang chủ sau đăng nhập) là trang báo cáo tổng quát của module `Reports`, xem `docs/modules/reports.md`. Không còn "Bảng điều khiển" và phần "Lối tắt" (nút tắt nằm trên thanh trên).
- **Biểu đồ:** dùng `primevue/chart` (chart.js tự tách thành file riêng, chỉ tải ở trang có biểu đồ; chỉ gói phần đang dùng, thêm loại biểu đồ mới thì đăng ký ở `resources/js/utils/chart.js`). Màu lấy từ `--p-primary-*`; chú thích viết bằng HTML; nhiều mốc thì cho biểu đồ rộng hơn màn hình và cuộn ngang trên điện thoại. Số liệu dạng tỷ lệ (cơ cấu, thanh toán) dùng thanh ngang CSS thay biểu đồ tròn.
- **Chọn kỳ (Hôm nay / Hôm qua / 7 ngày / Tháng này / Tháng trước / Tự chọn / Mọi ngày):** dùng `Components/PeriodBar.vue` (prop `period` {key, from, to}, `presets`, `today`, `maxDays`; phát `change`), chip `.app-chip` trong `ui.css` (điện thoại: một hàng cuộn ngang). Server tính kỳ bằng `Core\Support\Period`. Đang dùng ở trang Cửa hàng và trang Hóa đơn.
- **Trang danh sách có nhiều bộ lọc** (mẫu: `Sales/Index.vue`): bộ lọc nằm trên địa chỉ trang; máy tính (≥1024px) hiện sẵn các ô lọc, áp dụng ngay; máy tính bảng dọc / điện thoại gom vào nút "Bộ lọc (n)" mở ngăn kéo dưới, bấm "Xem kết quả" mới áp dụng; bộ lọc đang bật hiện thành chip có ×. Bấm dòng: ≥768px mở panel xem nhanh bên phải, điện thoại mở trang chi tiết.
- **Số điện thoại hiển thị LUÔN dạng `xxxx.xxx.xxx`** (yêu cầu của chị Ngọc): mọi chỗ hiện SĐT (danh sách, chi tiết, POS, hóa đơn, hóa đơn in...) dùng `formatPhone()` trong `resources/js/utils/phone.js`; ô nhập dùng `PhoneInput`. Lưu DB vẫn là 10 số liền. Số dài hơn 10 chữ số (máy bàn, nước ngoài) thì giữ nguyên.
- **Nút tắt trên thanh trên:** khai báo ở khóa `shortcuts` trong `module.php` (không sửa `AppShell`), có thể kèm số (`badge`) và nút nổi bật nền màu chủ đề (`dark`). Hiện có Bán hàng, Gói của khách, Lịch hẹn (số lịch hôm nay); Chấm công chỉ vào từ menu (quyết định #116). Từ 1280px: dải nút biểu tượng + chữ. **Dưới 1280px (điện thoại, máy tính bảng dọc và ngang): từ 2 nút trở lên thì gom vào một nút** (biểu tượng ô vuông, kèm tổng số) mở menu các nút tắt, để tên trang trên thanh trên đủ chỗ; tên trang dài xuống tối đa 2 dòng (quyết định #110).
- **Màu nền tắt được theo loại máy** (quyết định #129): thẻ `<html>` có `data-device="pc|tablet|phone"` và `data-tint="on|off"` (đặt sẵn ở `app.blade.php`, cập nhật ở `useBranding.js`). Khối trắng mờ **không có viền** nằm trong khung phải viết `background: var(--app-fill, rgba(255,255,255,x))`, nền khi rê chuột / dòng menu viết `var(--app-hover, rgba(...))`; hai biến này chỉ có khi tắt màu nền, nếu ghi trắng cứng thì khối chìm vào khung trắng.
- **Tính năng bật / tắt theo Loại cửa hàng:** phần giao diện thuộc combo / liệu trình, lịch hẹn, hoa hồng, sản phẩm ghép, giao việc phải bọc bằng `const { on } = useFeatures()` (`composables/useFeatures.js`): `v-if="on('packages')"`, `on('appointments')`, `on('commission')`, `on('assembled')`, `on('tasks')`. Server dùng `Features::on('...')`. Quyền và menu tự ẩn, không cần kiểm tra thêm. Chi tiết: `docs/modules/core.md`.
- **Chọn ngày:** lịch PrimeVue đã là tiếng Việt, tuần bắt đầu thứ hai (`utils/primevueLocale.js`). Ô "chọn ngày hoặc sau N ngày" dùng `Components/DateAfterPicker.vue` (v-model 'YYYY-MM-DD'); xử lý ngày dạng chuỗi bằng `utils/date.js`.
- **Chọn giờ:** dùng `Components/TimeSelect.vue` (v-model 'HH:MM', '' = chưa chọn; danh sách 24 giờ, gõ "930" để lọc). Không dùng `<input type="time">`: hiện SA/CH theo máy và khó gõ trên máy tính bảng.
- **Hạng thành viên:** menu Hệ thống > Hạng thành viên; `CustomerTiers::for($tongChiTieu)` / `discountFor()`; component `TierBadge`. Setting key `customer_tiers`.

## 5. Xác thực & phân quyền

- **Nhân viên:** guard `web`, bảng `users`. Đăng nhập bằng tên đăng nhập / SĐT / email. Mật khẩu tối thiểu **6 ký tự** (không bắt buộc phức tạp). Không đăng ký công khai; admin tạo tài khoản ở trang Người dùng.
- **Giữ đăng nhập tới khi bấm Đăng xuất:** luôn ghi nhớ đăng nhập (không còn ô tick); middleware `KeepLoginAlive` gửi lại cookie ghi nhớ hạn 400 ngày mỗi ngày nên còn dùng là không hết hạn; Đăng xuất chỉ thoát máy đang dùng (`logoutCurrentDevice`); lỗi 419 (trang để lâu) quay lại trang cũ kèm lời nhắc, `fetch` (`utils/xsrfFetch.js`) tự lấy mã mới rồi gửi lại. `SESSION_LIFETIME` không cần đổi.
- **Đổi mật khẩu lần đầu:** `users.must_change_password` bật khi tạo mới hoặc admin đặt lại mật khẩu; middleware chuyển về `/password/change` tới khi đổi xong; màn này **không hỏi mật khẩu cũ** (nhưng mật khẩu mới phải khác mật khẩu được cấp). Đổi mật khẩu tự nguyện ở trang Hồ sơ vẫn hỏi mật khẩu hiện tại. Tài khoản seed `admin` / `admin` cũng bị bắt đổi.
- **Quên mật khẩu:** không tự phục vụ; admin bấm **Đặt lại mật khẩu** ở trang Người dùng (nhân viên) hoặc Khách hàng: thành `123456`, dùng được 24 giờ, mọi máy bị thoát, đăng nhập xong phải đổi (`Core\Support\TempPassword`, `LoginStamp`, quyết định #131). Chống dò mật khẩu: `Core\Support\LoginThrottle`. Admin tự quên (không có SSH): dán mã băm vào bảng `users` bằng phpMyAdmin hoặc dùng helper tạm có token.
- **Vai trò mặc định** (`module.php` của Core): `admin` (toàn quyền qua `Gate::before`), `manager`, `cashier`, `warehouse`, `technician` (Kỹ thuật). `pos:sync` chỉ gán quyền mặc định cho vai trò mới tạo hoặc quyền mới thêm, không ghi đè phần đã chỉnh trên giao diện. `pos:sync` chỉ tạo tài khoản `admin` khi **chưa có ai giữ vai trò quản trị viên** (xét theo vai trò, không theo tên đăng nhập), nên đổi tên đăng nhập của quản trị viên thì deploy không tạo thêm tài khoản.
- **Trang khách hàng (module `Portal`, xem `docs/modules/portal.md`):** guard riêng `customer` trên bảng `customers`; đăng nhập ở `/portal/login` bằng SĐT + mật khẩu; quản trị viên bật "Cho phép đăng nhập" ở từng khách (quyền `customers.login`), mật khẩu đầu là `123456` như trên. Quyền nhân viên không áp dụng cho khách; mọi truy vấn gắn với đúng khách đang đăng nhập; chỉ trả ra khóa khách được xem (không ghi chú nội bộ, hoa hồng, nhân viên, giá vốn).

## 6. Thành phần dùng lại & dữ liệu chung

Chi tiết ở `docs/modules/core.md`. Tóm tắt:
- Backend: `Setting` (key/value có cache: `shop_name`, `theme`, `logo_*`, `store_info`, `finance`, `numbering`), `DocumentNumber::next('invoice'|'sale_return'|'purchase'|'stock_check'|'cash_in'|'cash_out'|'shift'|'product'|'customer'|'supplier'|'appointment'|...)`, `Money::round/format`, `ModuleRegistry`, trait `ManagesIdentity`.
- Frontend: `usePermission`, `useMoney`, `useNavigation`, `useBranding`, `useUiSettings`, `useUniqueCheck`. Ô chọn một ngày: `Components/DateInput.vue` (v-model `YYYY-MM-DD`, lịch tiếng Việt); không dùng `<input type="date">` của trình duyệt.
- Inertia shared props: `auth.user {id,name,username,email,avatar_url,roles,permissions}`, `navigation`, `branding`, `finance`, `flash {success,error}`.
- Tên cửa hàng mặc định: **Pos** (đổi ở trang Thiết lập cửa hàng / Giao diện).
- Báo cáo nhóm theo giờ / ngày / tháng: `Core\Support\SqlDate::bucket` (chạy cả MySQL và sqlite).
- Kỳ báo cáo / kỳ lọc: `Core\Support\Period` (today, yesterday, 7d, month, last_month, custom; kèm kỳ trước để so sánh). Module nào cũng dùng được (trước ở Reports, đã chuyển về Core).
- Ảnh tải lên lưu ở `public/uploads/{products,avatars,branding}` (không dùng `storage:link`). Ảnh riêng tư (vd ảnh nhà khách khi làm xong việc) dùng `Core\Support\PrivateUpload`: nằm ngoài `public/`, chỉ xem qua route có kiểm tra quyền; loại ảnh nhiều dần thì khai thêm khóa `uploads` ở `module.php` để quản trị viên tự dọn và không đưa vào bản sao lưu mặc định (`UploadStores`, `docs/modules/core.md`). Thu nhỏ ảnh trên máy trước khi gửi: `utils/shrinkImage.js` (≤ 1280px, ≤ 250 KB). Hiện dung lượng: `utils/fileSize.js`.
- Thông báo: `Core\Support\Notifier::send(userIds, type, title, body, url, data)` ghi vào chuông (bảng `app_notifications`) + gửi thông báo đẩy về máy (Web Push viết tay `Core\Support\WebPush`, không thư viện). Chuông `Components/NotificationBell.vue` hỏi server 30 giây/lần; service worker `public/sw.js`. Thông báo đẩy cần https (iPhone: phải "Thêm vào MH chính"). Kênh ngoài app: **Cài đặt > Thông báo** gửi thêm Telegram (một nhóm của cửa hàng) / email (SMTP, mặc định Gmail) theo loại thông báo; loại khai ở `module.php` khóa `notifications` (nhãn, quyền `can` = ai nhận, gợi ý, `schedule`, kênh mặc định); nhật ký `notification_deliveries` + Gửi lại (xem `docs/modules/core.md`). Bắn sự kiện: `Notifier::event(type, title, body, url, data, extra, except)` (người nhận = có quyền `can` + `extra` − `except`, lỗi không làm hỏng nghiệp vụ). Mỗi người chọn kênh riêng ở **Hồ sơ > Thông báo** (App / Telegram riêng / Email riêng, cột `users.notify_prefs`, `users.telegram_chat_id`). Tin theo giờ: module khai `schedules` => `[[Lớp::class, 'run']]` nhận `now`, chống gửi trùng bằng `NotifyScheduler::once($key)` (bảng `notification_marks`), giờ so bằng `NotifyScheduler::due('HH:MM', $now)`; chạy bằng cron giả (middleware `RunNotifySchedule`, ≥ 5 phút/lần), đường dẫn `/cron/notify/{khóa}` hoặc `php artisan pos:notify`. `Notifier::$muted = true` để tắt khi tạo dữ liệu hàng loạt.
- Bộ nhớ đệm (mặc định tắt): `Core\Support\AppCache` (setting `app_cache`), prop chung `appCache`, `composables/useAppCache.js`, `utils/serviceWorker.js`, `public/sw.js`. Chỉ lưu tệp tĩnh, **không bao giờ lưu trang hay số liệu**.
- Tìm nhân viên theo quyền: `StaffDirectory::idsCan('quyền')`, `StaffDirectory::profiles($ids)`.
- Thời hạn theo tháng / ngày (hạn sử dụng, bảo hành, nhắc lại, gia hạn): `Core\Support\Validity` (`add`, `until`, `label`, `MAX`, `REMIND_MAX`; cộng tháng không tràn) và `utils/validity.js` (`addValidity`, `daysAfter`, `durationLabel`, `REMIND_MAX`) + `addMonths` trong `utils/date.js`; ô nhập `Components/DurationInput.vue` (ô số + nút Tháng | Ngày, prop `maxes`).
- Hộp thêm / sửa khách hàng: `Components/CustomerFormDialog.vue` (server `Customers\Services\CustomerForm`), không viết form khách thứ hai.
- Đăng nhập cho khách và nhân viên: `Components/TempPasswordDialog.vue` (hộp Thông tin đăng nhập + Chép nội dung), `utils/copyText.js`; chọn dịch vụ còn buổi trong gói: `Components/PackagePicker.vue`; khung trang khách: `Layouts/PortalShell.vue` (trang `Portal/*` tự nhận trong `app.js`).
- Hoa hồng nhân viên không hiện thẳng ở danh sách: `Components/CommissionTip.vue` (icon (i) cạnh giá, prop `rows` [{ label, value, note }]) dùng `HelpTip` kiểu `hover` (có chuột thì rê vào là hiện, cảm ứng thì chạm). `HelpTip` có thêm prop `icon`, `hover`.

## 7. Quy tắc nghiệp vụ cho Catalog / Kho / POS (kế thừa từ bản Almira)

- **Sản phẩm:** mỗi sản phẩm **một đơn vị tính** (`unit_id`), thuế chung (`tax_rate`). **Không có đơn vị quy đổi, không có biến thể** (muốn bán theo thùng thì tạo sản phẩm riêng). **Sản phẩm ghép** (`is_assembled`, #138): dựng từ linh kiện, có nhóm lựa chọn; bán giá riêng, trừ kho theo linh kiện; quản lý ở menu riêng, bật / tắt được (#142).
- **Giá:** ở `product_prices` (mỗi bảng giá một dòng; bán lẻ = bảng giá mặc định, bắt buộc). POS luôn chọn thủ công được bảng giá. **Giá theo số lượng** (`products.qty_pricing`, mặc định tắt): bảng giá khác bán lẻ có `min_qty`; khi bật và số lượng dòng >= `min_qty` thì POS hỏi áp dụng giá đó (nhiều mức: lấy `min_qty` lớn nhất đã đạt).
- **Tồn kho:** `products.track_stock` (mặc định tắt); chỉ sản phẩm bật mới bị trừ kho khi bán. **Mặc định không cho tồn âm**, có công tắc cho phép (Setting `inventory.allow_negative`, bật thì POS cảnh báo). Module Inventory ghi sổ bằng `stock_movements` (chỉ thêm), tồn hiện tại cache ở bảng `stock_levels` của Inventory (không ghi vào bảng Catalog). Tồn đầu kỳ nhập bằng phiếu nhập kho (không có ô ở form sản phẩm). **Không có huỷ phiếu**: sai thì lập phiếu ngược hoặc kiểm kho. Số lượng tối đa 3 chữ số thập phân; số lẻ chỉ khi `units.allow_decimal`. `products.min_stock` là ngưỡng "sắp hết".
- `products.cost_price` (mặc định 0): Inventory cập nhật bình quân gia quyền khi nhập có giá (qua `CatalogService::setCostPrice`); xuất/bán/kiểm kho không đổi giá vốn. Trả hàng nhập lại theo giá vốn snapshot trên hóa đơn gốc. Giá vốn chỉ hiện và sửa được với quyền `inventory.cost` (kể cả ô giá vốn ở form sản phẩm).
- **Hoá đơn:** snapshot tên, giá, giá vốn tại thời điểm bán. Bán hàng chạy trong transaction + `lockForUpdate` trên tồn; mỗi hoá đơn gắn **mã duy nhất do trình duyệt sinh (idempotency key)** để bấm đúp/mạng chập chờn không ra hai hoá đơn.
- **Khách hàng:** `customers.total_spent` do POS cộng dồn; giảm giá theo hạng: `CustomerTiers::discountFor($total_spent)` (Setting `customer_tiers`). SĐT 10 số, duy nhất.
- In hoá đơn bằng CSS `@media print` (khổ 58/80mm).

## 8. Sơ đồ module & tiến trình

```
Core (nền tảng)  <- mọi module
Catalog   <- Inventory, Purchasing, Sales
Inventory <- Purchasing, Sales   (Inventory cấp số tồn cho Catalog qua interface `Catalog\Contracts\StockReader`)
Customers <- Sales
ServiceCatalog, Customers <- Packages, Sales
Customers, ServiceCatalog, Packages <- Appointments (Lịch hẹn)
Purchasing -> Inventory | Sales -> Catalog, Inventory, Customers
Reports (trang Cửa hàng, chỉ đọc) -> service công khai của Sales, Packages, Customers, Catalog, ServiceCatalog, Inventory, Appointments
Portal (trang khách hàng, duyệt yêu cầu đặt lịch) -> Customers, Packages, Sales, Appointments, ServiceCatalog
Attendance (Chấm công) -> chỉ Core (Setting, StaffDirectory, Notifier, Xlsx)
Tasks (Giao việc) -> Sales (`SaleService::brief`, `SellerJournal`; cài đặt `Contracts\AssignsTasks` cho màn Bán hàng), Customers
```

**Đã xong, đã deploy lên cả 2 web:** Core, Catalog (gồm Sản phẩm ghép), Customers, Inventory, ServiceCatalog (dịch vụ, combo, liệu trình), Packages, Sales, Appointments, Reports (trang Cửa hàng), Attendance, Portal, Tasks (Giao việc, deploy 25/12/2026).

**Push để deploy lên cả 2 web ngày 25/12/2026:** nén ảnh công việc, quản trị viên bấm xóa ảnh cũ; chỉ định nhân viên thực hiện khi bán hàng (mặc định tắt); nhật ký công việc từng nhân viên kèm hóa đơn tự bán, nút cho xem của nhau (mặc định tắt); vai trò mặc định Kỹ thuật. Vườn thú thêm 6 linh vật (18 loài), 4 cây may mắn (14 cây), cây, hoa, ao có cá và thú nhỏ trang trí; cùng ngày sửa lỗi cảnh Vườn thú đè lên menu bên trái, trang trí che thú. Tối 25/12/2026 (đợt 2, #159 – #163): cảnh quan Vườn thú mới (đồi, luống hoa, đài phun nước, sông có cầu, hồ koi, vườn rau, chuồng bồ câu; ngày / đêm theo giờ Việt Nam, Tết, Trung thu, mưa), 24 linh vật, 18 cây. Sau đó: bóng bay sinh nhật ở Vườn thú, ô Ngày sinh không bắt buộc ở trang Người dùng (#163, có migration). Rồi thu gọn Vườn thú (#164): bỏ hồ koi, vườn rau; máy tính thấy cả cảnh trong màn đầu, điện thoại dải vuốt ngang có nút "Thú của tôi", cây may mắn 1 hàng dưới cảnh. Ngày 26/12/2026 (#165): cây may mắn trồng trong cảnh Vườn thú, mỗi cây một chỗ ngẫu nhiên cố định theo năm, bảng tên gỗ dưới chậu (thay hàng cây dưới cảnh). Cùng ngày (#166): cây nở rộ có đốm lấp lánh thay vòng sáng, thuyền giấy to hơn, bỏ máng nước (thú uống ở sông, đài phun nước; chạm vào đó để gọi thú ra uống). Sau đó nút "Thú của tôi" trên điện thoại ra ngoài cảnh, ở hàng dưới dải vườn.

**Chưa làm, theo thứ tự dự kiến:** Purchasing, Ca làm việc, Báo cáo chi tiết (xuất Excel), tự sao lưu theo lịch, nhật ký hoạt động (`activitylog` đã cài, chưa dùng).

## 9. Quyết định đã chốt

Xem `docs/quyet-dinh.md`, tìm theo số hoặc từ khóa. Đọc quyết định liên quan trước khi đổi cách làm đang có.

## 10. Việc đang làm / bước tiếp theo

Nhật ký những việc đã xong: `docs/nhat-ky.md`.

Còn phải thử (theo ghi chép tới 25/12/2026):
- Trên 2 web thật (sau lần deploy 25/12/2026): kiểm tra vai trò Kỹ thuật đã có và các vai trò tự tạo còn nguyên quyền.
- Bán hàng có nhân viên thực hiện trên máy tính bảng thật: nút Thanh toán bám đáy, ô chọn người khi bàn phím mở.
- Vườn thú trên điện thoại, máy tính bảng thật: cảnh quan chạy mượt (cối xay, đài phun nước, thuyền, koi dưới sông, bướm), không nóng máy khi để lâu; thú qua cầu; đêm, Tết, Trung thu, mưa, bóng bay sinh nhật (thử `?gio=21:00`, `?dip=tet`, `?mua=1`, `?sinhnhat=1`); mở menu thì menu nằm trên cảnh. Sau khi thu gọn (#164): vuốt dải cảnh ngang mượt, không kéo theo trang; nút "Thú của tôi" (từ 26/12 ở hàng dưới dải, ngoài cảnh) dễ bấm, chữ hướng dẫn không xuống dòng; xoay ngang máy; iPhone (Safari) cuộn ngang trong dải. Cây may mắn trong cảnh (#165): chạm cây trên điện thoại mở khung chi tiết, bảng tên đọc được, cây ở cùng chỗ trên máy tính và điện thoại; quản trị xem thử bằng `?cay=1`; sau 1/1/2027 xem cây thật có hiện đúng chỗ. Chỉnh 26/12 (#166): cây nở rộ lấp lánh nhìn rõ mà không rối (cả thẻ cây, Cài đặt game); thuyền giấy trôi trong lòng sông; chạm sông, đài phun nước trên điện thoại gọi được thú ra uống, chạm không nhầm sang thú, cây đứng gần; vuốt dải cảnh qua sông không bị coi là chạm.
- Giao việc trên điện thoại thật: chụp ảnh bằng camera (nhất là iPhone), nút Gọi khách và Chỉ đường, thông báo đẩy và Telegram.
- Điện thoại, máy tính bảng thật: các màn mới của Bán hàng, thanh bên tự ẩn, trang khách hàng; cài 2 app cạnh nhau trên Android, tên và biểu tượng thông báo, chấm công GPS.
- Tài khoản thật: bot Telegram (nhóm và riêng), gửi Gmail từ cPanel (host có thể chặn cổng SMTP), sao lưu lên Google Drive.
- cPanel: cài Cron Jobs cho thông báo theo giờ (mục 12).

Còn mở: bước tải FTP trong workflow dùng `--insecure` (bỏ kiểm tra chứng chỉ), đổi nếu host có chứng chỉ hợp lệ.

## 11. Làm việc với AI

**Module mới:** trước khi code, liệt kê bảng, route, quyền, API công khai dự kiến. Lấy module Catalog làm mẫu, tài liệu theo `docs/modules/_template.md`.

**Sửa module cũ:** đọc `docs/modules/<ten>.md` và các module gọi vào nó. Không phá API công khai; đổi database thì thêm migration mới.

## 12. Deploy cPanel

1. Push lên nhánh `main` -> `.github/workflows/deploy.yml`: job `build` cài PHP 8.4, `composer install --no-dev`, `npm ci && npm run build`, nén `deploy.zip`, lưu thành bản build (artifact, giữ 1 ngày). Job `deploy` chạy song song cho từng web (Web 1, Web 2): tải zip lên bằng FTP, tải `deploy-helper.php` vào `public/`. `fail-fast: false` nên một web lỗi thì web kia vẫn cập nhật. `deploy.zip` chỉ chứa thứ máy chủ cần (không `node_modules`, `.git`, `tests`, `docs`; có bước tự kiểm tra). Tải FTP có giới hạn thời gian và tự thử lại tối đa 3 lần. `deploy-helper.php` chạy thêm `route:cache` ở cuối (không lưu config: sửa `.env` trên máy chủ có tác dụng ngay). Chép file tay lên máy chủ thì phải chạy `optimize:clear`.
2. Workflow gọi `POST /deploy-helper.php` (header `X-Deploy-Token`, khớp `DEPLOY_TOKEN` trong `.env` trên server): giải nén, xoá cache, `migrate --force`, `pos:sync`, rồi tự xoá.
3. Secrets GitHub (Settings > Secrets and variables > Actions): Web 1 `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `DEPLOY_TOKEN`, `APP_URL`; Web 2 cùng tên thêm đuôi `_2`. Thiếu secret nào thì lượt của web đó dừng ngay ở bước "Kiểm tra secrets" và ghi tên secret thiếu.
4. Production `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_DRIVER=database` (hoặc file), `QUEUE_CONNECTION=database`/`sync`, `CACHE_STORE=file`.
5. Chạy tay: Actions > Deploy to cPanel > Run workflow, chọn Cả 2 web / Web 1 / Web 2. Commit có `[skip ci]` trong lời nhắn thì push không tự deploy.
6. Thêm web mới (làm 1 lần): database riêng; `.env` riêng ở thư mục gốc app (`APP_KEY` mới, `DEPLOY_TOKEN` trùng secret của web đó); document root trỏ vào `public/`, FTP mở ra thư mục gốc app; PHP 8.4 + zip. Lần deploy đầu `pos:sync` tạo tài khoản `admin` / `admin`, bắt đổi mật khẩu khi đăng nhập (các lần sau không tạo nữa nếu đã có quản trị viên). Web thứ 3: thêm 1 dòng ở bước "Chọn web cần deploy", thêm lựa chọn ở `workflow_dispatch`, secrets đuôi `_3`.
- Thông báo theo giờ: cPanel > Cron Jobs > "Once Per Five Minutes", lệnh lấy ở Cài đặt > Thông báo > Giờ gửi (`php .../artisan pos:notify`). Không có thì vẫn chạy bằng cron giả khi có người mở app; riêng **nhắc chấm công trước giờ vào** (#102) cần Cron Jobs mới đúng giờ vì sáng sớm thường chưa ai mở app.


## 13. Lưu ý đã gặp lỗi

- `bootstrap/app.php` phải có `$middleware->web(append: [HandleInertiaRequests::class, ...])`, thiếu thì mất toàn bộ shared props.
- Mật khẩu: model đã cast `hashed`, truyền chuỗi thường, không `bcrypt()`.
- Email cho phép rỗng; username 10 chữ số bị cấm (tránh nhầm số điện thoại).
- Sau khi thêm quyền ở `module.php` phải chạy `php artisan pos:sync` (deploy tự chạy).
- Deploy lỗi `curl: (9) Server denied you to change to the given directory` khi tải `deploy-helper.php`: trên server chưa có `public/` (lần deploy đầu, zip chưa giải nén). Đã thêm `--ftp-create-dirs` và đổi `--ftp-ssl` thành `--ssl-reqd` (16/12/2026). Thư mục gốc của FTP phải là thư mục gốc app, document root của domain trỏ vào `public/`.
- Múi giờ: `config/app.php` của bộ khung Laravel ghi cứng `UTC`, không đọc `APP_TIMEZONE`; đã sửa (quyết định #50). Không dùng `NOW()` / `useCurrent()` của MySQL để giờ luôn theo cấu hình Laravel.
- Vue: `v-else` sau một `v-if` có điều kiện ghép (`!a && b`) sẽ chạy cả khi `a` rỗng. Khối dùng dữ liệu có thể null phải dùng `v-else-if` kiểm tra rõ, nếu không lỗi JS làm trắng cả trang.
- Chạy Pest khi `npm run dev` đang mở: Inertia thấy `public/hot` nên gọi SSR sang cổng 5173, test có `Http::preventStrayRequests()` báo lỗi `Attempted request to [http://[::1]:5173/__inertia_ssr]`. Không phải lỗi code: PowerShell đặt `$env:INERTIA_SSR_ENABLED='false'` rồi chạy lại (hoặc tắt dev server).
- `Ziggy` do `@routes` in ra là hằng toàn cục, **không** nằm trong `window` (`window.Ziggy` là `undefined`): viết thẳng `Ziggy`.
- Trắng trang (cả trang đăng nhập) khi còn file `public/hot` mà Vite dev server không chạy: trang tải JS từ `[::1]:5173`. Chạy `npm run dev`, hoặc xóa `public/hot` để dùng bản `npm run build`.
- Chuỗi tiền (`formatMoney`, `Money::format`) có khoảng trắng không ngắt dòng U+00A0 trước `₫` (từ 16/12/2026): test so chuỗi tiền phải viết `"1.234.567\u{00A0}₫"`, không dùng dấu cách thường.
- `watch(ô, clearErrors)` + `form.reset('password')` trong `onError`: làm trống ô cũng kích hoạt `watch` nên lỗi "Mật khẩu không đúng" biến mất ngay. Chỉ xóa lỗi khi ô có chữ (`(v) => v && form.clearErrors(...)`).
- **Phạm vi app (manifest `scope`) trên Android quyết định 2 việc:** app nào coi là "đã cài", và tên hiện trên thông báo (Chrome tìm app đã cài có phạm vi chứa phạm vi của **service worker**). Thu hẹp phạm vi app mà service worker vẫn ở "/" thì thông báo hiện tên Chrome. `navigator.serviceWorker.getRegistration(x)` trả cả bản phạm vi rộng hơn: dùng `workerAt()`.
- **Hosting chặn mọi địa chỉ có tham số `?app=`** (trả 406, kiểm tra 19/12/2026; gửi `app` trong thân POST thì được): không đặt tên tham số GET là `app`. Máy dev không có tường lửa này nên test vẫn qua.
- `throttle:20,1` đếm theo **người dùng**, gộp chung mọi route dùng cùng kiểu: route được gọi nhiều (xem trước, tìm kiếm) và route giới hạn thấp (6 – 10 lần/phút) phải thêm tiền tố riêng `throttle:60,1,ten-rieng`, kẻo nút Lưu bị lỗi 429 (chuông thông báo cũng tính vào bộ đếm chung).
- `ol` / `ul` mất số thứ tự và dấu chấm vì CSS gốc đặt `list-style: none`: cần thì khai `list-style: decimal | disc`.
- Chạy 2 lệnh `pest` riêng cùng lúc (không phải `--parallel`) mà các file cùng dùng `Storage::fake('local')`: 2 tiến trình dùng chung thư mục giả, test sao lưu thấy file của nhau và lỗi ngẫu nhiên. Chạy cả bộ thì dùng `--parallel`.
- Hàm helper khai thẳng trong file test Pest là hàm toàn cục: trùng tên với file khác (ví dụ `pgUser`) thì cả bộ test chết ngay khi nạp. Đặt tiền tố riêng theo file.
- `Schema::getTables()` không truyền tên database sẽ liệt kê bảng của **mọi** database trên máy chủ MySQL: không dùng để chọn bảng cần xóa (xem `AppTables`).
- Lỗi validate của server (`form.errors.x`) không tự mất khi người dùng sửa ô: ô nào có thể bị server báo lỗi thì `clearErrors` khi giá trị đổi, kẻo lỗi cũ còn treo dù đã nhập đúng.
- 24/12/2026: lịch sử `main` đã viết lại; **không merge / push từ mã commit trước `f01a05f`**.
