# Module Core

Nền tảng của mọi module: đăng nhập nhân viên, hồ sơ, người dùng, vai trò & quyền, cài đặt cửa hàng, giao diện, khung nạp module.

## Thư mục
```
app/Modules/Core/
  module.php                    # khai báo quyền, vai trò, menu
  CoreServiceProvider.php       # quét app/Modules: nạp migration, route, provider riêng của module
  Console/SyncCommand.php       # php artisan pos:sync
  Http/Controllers/...          # Auth, Profile, User, Role, StoreSettings, Appearance, Home
  Http/Middleware/EnsurePasswordIsChanged.php
  Http/Middleware/KeepLoginAlive.php     # gia hạn cookie ghi nhớ đăng nhập mỗi ngày
  Http/Requests/LoginRequest.php
  Models/Setting.php
  Support/{ModuleRegistry,DocumentNumber,Money,SqlDate,Period}.php
  Database/migrations/
  Resources/js/Pages/{Auth,Users,Roles,Store,Appearance,Profile,MemberTiers,NotifySettings,Apps}/...   # trang chủ /dashboard nay ở module Reports
  routes.php
app/Models/User.php            # giữ ở app/Models (Laravel mặc định)
app/Http/Middleware/HandleInertiaRequests.php
resources/js/{Layouts,Components,composables,utils}/   # giao diện dùng chung cho mọi module
resources/css/{app.css,ui.css}
```

## Bảng
- `users`: thêm `username` (unique), `phone` (10 số, unique), `avatar`, `must_change_password`; `email` cho phép rỗng.
- `settings` (key, value): `Setting::read/write/json/putJson`, có cache. Khóa dùng: `shop_name`, `theme`, `logo_*`, `store_info`, `finance`, `numbering`.
- `document_sequences` (type, period, last_number): bộ đếm mã chứng từ.
- Bảng Spatie (permissions, roles, ...) do `vendor:publish` của gói tạo.
- `app_notifications` (user_id, type, title, body, url, data json, read_at, created_at): thông báo trong app (chuông), tự xóa bản cũ hơn 60 ngày (ngẫu nhiên 1/50 lần gửi).
- `push_subscriptions` (user_id, endpoint_hash unique, endpoint, p256dh, auth, user_agent, last_used_at): máy đã bật thông báo đẩy; một máy thuộc một người (đăng nhập người khác thì chuyển sang người đó). Khóa VAPID lưu ở setting `webpush` (khóa riêng mã hóa bằng `Crypt`, tự tạo lần đầu).
- `notification_deliveries.user_id` (null = nhóm Telegram / email chung; có = tin riêng gửi tới Telegram / email của người đó). `users.telegram_chat_id`, `users.notify_prefs` (json `{loại: {app, telegram, email}}`, ẩn khỏi JSON). `notification_marks` (key chính, created_at): đánh dấu tin theo giờ đã gửi, xóa bản > 60 ngày.
- `notification_deliveries` (channel telegram|email, type, title, body, url tuyệt đối, status pending|sent|failed, error, attempts, sent_at, created_at): nhật ký gửi ra ngoài app, ghi trước khi gửi; tự xóa bản cũ hơn 60 ngày. Cài đặt kênh ở setting `notify` (JSON: `telegram {enabled, token (Crypt), bot, chat_id, chat_title}`, `email {enabled, host, port, username, password (Crypt), from_name, to[]}`, `types {loại: {app, telegram, email}}`).

## API công khai (module khác được gọi)
**Backend**
- `Setting::read($key)`, `Setting::finance()`, `Setting::storeInfo()`, `Setting::branding()`.
- `Commission::amount($type, $value, $price)` (`Support/Commission.php`): tính hoa hồng nhân viên từ định mức, dùng chung cho Dịch vụ và Sản phẩm (`amount`: đúng số tiền; `percent`: % của giá, tối đa 100; không vượt giá, làm tròn theo số lẻ tiền tệ). Ô nhập dùng chung: `resources/js/Components/CommissionField.vue`. Chú thích: `HelpTip.vue` (biểu tượng ? bấm để xem, dùng PrimeVue Popover) và `FieldLabel.vue` (nhãn ô nhập kèm ?, biểu tượng nằm ngoài thẻ `<label>`); thay cho các dòng `field-hint` dưới ô nhập.
- `DocumentNumber::next('invoice'|'sale_return'|'purchase'|'stock_in'|'stock_out'|'stock_check'|'service'|'cash_in'|'cash_out'|'shift'|'product'|'customer'|'supplier')`. Thứ tự nhóm menu cố định trong `ModuleRegistry::GROUP_ORDER` (Tổng quan, Bán hàng, Khách hàng, Sản phẩm, Dịch vụ, Kho, Hàng hóa, Báo cáo, Hệ thống); nhóm không có trong danh sách (hoặc không khai `order`) xếp ở mức 80. Mục menu có thể khai `'badge' => [Class::class, 'method']`: hàm tĩnh nhận người dùng và trả số (hoặc null) hiện thành huy hiệu đỏ cạnh mục; lỗi khi tính thì bỏ huy hiệu, không làm hỏng menu.
- `Money::round($n)`, `Money::format($n)` (khoảng trắng không ngắt dòng U+00A0 trước ký hiệu, giống `formatMoney` ở `utils/money.js`).
- `Validity` (`Support/Validity.php`): hạn theo **tháng** hoặc **ngày** (`Validity::MONTH|DAY`, `MAX` = 120 tháng / 3650 ngày, `REMIND_MAX` = 12 tháng / 365 ngày cho "Nhắc lại sau"). `add($from, $qty, $unit)` (tháng cộng kiểu không tràn `addMonthsNoOverflow`: 31/01 + 1 tháng = 28/02; luôn đến 23:59:59 ngày cuối), `until($from, $days, $months)` (ưu tiên tháng, cả hai null = không hạn), `label($days, $months)` ("1 tháng" / "30 ngày"), `unitLabel($unit)`. Dùng cho hạn, bảo hành, nhắc lại của combo / liệu trình và gia hạn gói. Giao diện: `utils/validity.js` (`addValidity`, `daysLeftLabel`, `unitLabel`, `VALIDITY_MAX`, `REMIND_MAX`, `durationLabel({qty, unit})` → "1 tháng", `daysAfter(ymd, {qty, unit})` → số ngày từ `ymd` đến hết hạn), `utils/date.js` có `addMonths` (cùng quy tắc), ô nhập `Components/DurationInput.vue` (ô số + nút Tháng | Ngày, `v-model` + `v-model:unit`, prop `maxes` = giới hạn theo đơn vị, mặc định `VALIDITY_MAX`).
- `SqlDate::bucket($column, SqlDate::HOUR|DAY|MONTH)`: biểu thức SQL nhóm thời gian theo giờ / ngày / tháng, chạy được cả MySQL (`DATE_FORMAT`) và sqlite (`strftime`, dùng trong test). Dùng cho báo cáo.
- `Period::make($key, $from, $to, $now)`: kỳ báo cáo / kỳ lọc (`today`, `yesterday`, `7d`, `month`, `last_month`, `custom`; sai thì về `today`), kèm kỳ trước để so sánh, `bucket` (giờ / ngày / tháng), `toArray()`, `compareLabel()`. Dùng ở trang Cửa hàng (Reports) và trang Hóa đơn (Sales).
- `CustomerTiers::for($spent)` (hạng + hạng kế tiếp), `discountFor($spent)`, `config()`, `enabled()`; setting `customer_tiers`.
- `Features::on('packages'|'appointments'|'commission')`: tính năng có đang bật không (xem mục Loại cửa hàng). Frontend: `useFeatures()`.
- `ModuleRegistry` (đọc module.php): `permissionNames()`, `permissionGroups()`, `defaultRoles()`, `navigation($user)`.
- `Notifier::send($userIds, $type, $title, $body, $url, $data)`: ghi thông báo trong app cho từng người rồi gửi thông báo đẩy sau khi trả trang (`defer`). Lỗi gửi đẩy chỉ `report()`, không làm hỏng thao tác chính; máy trả 404/410 thì xóa đăng ký. Đồng thời (kể cả khi `$userIds` rỗng) gửi **một** tin Telegram / email cho cửa hàng nếu loại `$type` được chọn kênh đó ở Cài đặt > Thông báo; bỏ chọn App thì không ghi chuông. Loại thông báo khai ở module.php: `'notifications' => ['loai' => 'Nhãn']` (`ModuleRegistry::notificationTypes()`); loại chưa chỉnh mặc định chỉ App.
- `Notifier::event($type, $title, $body, $url, $data, $extra, $except)`: người nhận = người có quyền `can` khai ở loại thông báo (gồm admin) + `$extra` − `$except` (người vừa thao tác); bọc try/report nên lỗi không làm hỏng nghiệp vụ. `Notifier::$muted` tắt toàn bộ (dùng trong `pos:demo`); ai tắt thì phải trả lại như cũ khi xong, kể cả khi lỗi (`try/finally`).
- Khai loại thông báo ở `module.php`: `'notifications' => ['sale.debt' => ['label' => ..., 'can' => 'sales.debt', 'hint' => ..., 'schedule' => true, 'defaults' => ['app' => false, 'telegram' => true]]]` (hoặc chỉ chuỗi nhãn). Tin theo giờ: `'schedules' => [[Lop::class, 'run']]`, hàm nhận `CarbonImmutable $now`; dùng `NotifyScheduler::due('HH:MM', $now)` và `NotifyScheduler::once($key)` (true lần đầu) để không gửi trùng. Tùy chọn giờ gửi: `NotifyChannels::options()`.
- `NotifyScheduler::maybeRun()` (middleware `RunNotifySchedule`, GET của người đã đăng nhập, tối đa 5 phút / lần, chạy sau khi trả trang), `run($now)`, `lastRun()`. Chạy tay: `php artisan pos:notify`; dịch vụ ngoài: `GET /cron/notify/{khóa 32 ký tự}` (route `notify.cron`, giới hạn 30 lần/phút, sai khóa 404).
- `NotifyChannels` (`Support/NotifyChannels.php`): `config()`, `route($type)`, `ready($channel)`, `queue(...)` (ghi nhật ký chờ gửi), `deliver($ids)`, `attempt($delivery)`, `sendTo($channel, $title, $body, $url, $config)` (ném `RuntimeException` tiếng Việt), `MAX_ATTEMPTS` = 5. `TelegramBot` (`send` tự đổi sang mã siêu nhóm khi Telegram báo `migrate_to_chat_id`, `me`, `chats` qua `getUpdates`, không cần webhook). `MailSender::send` dựng SMTP tại chỗ bằng `Mail::build` (không sửa .env); test thay bằng `MailSender::$fake`.
- `WebPush` (`Support/WebPush.php`): Web Push viết tay bằng OpenSSL của PHP (VAPID ES256 + mã hóa aes128gcm RFC 8291), không cần thư viện; `publicKey()`, `send(...)` trả `ok|gone|error`. Trên Windows cần `Support/openssl.cnf` khi tạo khóa EC.
- `StaffDirectory::idsCan($permission)` (id người có quyền + admin), `StaffDirectory::profiles($ids)` (`{id,name,avatar_url}`, sắp theo tên).
- `Xlsx::write(..., $sheetName = 'Khách hàng')`: thêm tham số tên sheet (tối đa 31 ký tự, bỏ ký tự cấm).
- Trait `ManagesIdentity` (chuẩn hóa username/email/phone, ảnh đại diện) cho controller liên quan người dùng.

**Frontend** (`@/`): `usePermission()`, `useMoney()`, `useNavigation()`, `useBranding()`, `useUiSettings()`, `useUniqueCheck(field, getValue, { url, ignoreId, original })`; component `AppDialog`, `HelpTip` (dấu ? mở khung giải thích; prop `icon`, `hover`: có chuột thì rê vào hiện, rời ra ẩn, bấm thì giữ mở; cảm ứng thì chạm), `CommissionTip` (icon (i) cạnh giá, prop `rows` [{ label, value, note }], `title`; dùng ở Dịch vụ, Combo, Liệu trình, chi tiết sản phẩm), `FieldStatus`, `PhoneInput`, `ImageInput`, `AvatarPicker`, `UserAvatar`, `BrandMark`; layout `AppLayout`.
- Component `NotificationBell` (trên thanh trên, cạnh nút người dùng) + `composables/useNotifications.js`: hỏi `notifications.feed` 30 giây/lần khi trang đang mở (ẩn trang thì ngừng), hiện toast khi có thông báo mới, đánh dấu đã đọc, bật/tắt thông báo đẩy trên máy (`public/sw.js`). Route: `notifications.feed|read|push.subscribe|push.unsubscribe`, `manifest` (`/manifest.webmanifest`, để "Thêm vào màn hình chính" trên iPhone).
- Component `PeriodBar` (thanh chọn kỳ: chip `.app-chip` + lịch Tự chọn; prop `period`, `presets` (có thể thêm `all` = Mọi ngày), `today`, `maxDays`, `idPrefix`; phát `change({ period, from?, to? })`). CSS dùng chung trong `ui.css`: `.app-sr` (chỉ cho trình đọc màn hình), `.app-period`, `.app-chips`, `.app-chip`.

**Khoảng cách dùng chung (`ui.css`, quyết định #109, tom-tat mục 4):** biến `--app-gap-xs` 6px, `--app-gap-sm` 12px, `--app-gap-md` 16px, `--app-gap-lg` 24px, `--app-gap-btn` 10px, `--app-gap-card` (16px, 20px từ 768px). Lớp dùng cho màn mới: `.app-sec-head` (hàng tiêu đề + nút, cách chữ dưới 12px, tự xuống dòng), `.app-desc` (đoạn mô tả, cách khối sau 12px), `.app-btnrow` (hàng nút). Đoạn `p` nằm thẳng trong hộp thoại tự cách 12px (luật `:where`, lớp của module vẫn thắng); `.st-switch-row` không phải phần tử cuối thì cách 16px.

## Dữ liệu chia sẻ cho mọi trang (Inertia)
`auth.user {id,name,username,email,avatar_url,roles,permissions}`, `navigation` (menu đã lọc quyền), `branding`, `finance`, `flash {success,error}`.

## Quyền (khai báo trong module.php)
`users.view|create|update|delete`, `roles.manage`, `settings.manage` (gồm Giao diện chung, Thiết lập cửa hàng, Hạng thành viên, Thông báo). Vai trò mặc định: `admin` (toàn quyền), `manager`, `cashier`, `warehouse`.

Menu nhóm Hệ thống (thứ tự `order` trong module.php, theo chị Ngọc 17/12/2026): Thông báo (5), Giao diện (10), Thiết lập cửa hàng (20), Người dùng (30), Vai trò & quyền (40), Hạng thành viên (45), Cài đặt app (50, ai cũng thấy).

## Cài app (PWA)
- **Hệ thống → Cài đặt app** (`apps.index`, GET /apps, mọi người đã đăng nhập; `InstallAppController@index`, trang `Apps/Index.vue`): thẻ app chính + từng app riêng người dùng được dùng (`can` của app). Mô tả ngắn lấy từ `description` trong `apps` của module.php. Người có quyền `manage` của app (vd `attendance.settings`; app chính là `settings.manage`, lấy bằng `InstallableApps::manageAbility($key)`) thấy nút "Đổi tên, ảnh" (form `InstallAppSettings`, POST `apps.update`).
- **Tên, ảnh từng app** lưu ở setting `app_<key>` {name, image}, kể cả `app_main` (app full, quyết định #114). App chính để trống thì theo tên, logo ở Giao diện; đổi ở đây **không** đổi tên, logo bên trong app (`branding`), và chỉ đổi tên thì biểu tượng chữ cái giữ theo tên ở Giao diện. `get($key)`: `image` = ảnh đang dùng, `custom_image` = ảnh riêng, `default_image` = logo ở Giao diện (chỉ app chính).
- **SVG** (quyết định #115): `utils/svgToPng.js` (`isSvg`, `svgToPng(file, size = 1024)`) đổi sang PNG vuông nền trắng trên trình duyệt rồi mới gửi; máy chủ từ chối SVG (`mimes:jpg,jpeg,png,webp`), không nới luật này. Ô ảnh khác muốn nhận SVG thì dùng lại hàm này.
- Trình duyệt chỉ mời cài app của trang đang mở (manifest theo prop `pwa`), nên: app chính bấm Cài app là cài ngay (`useInstallApp().install()`, không có lời mời thì hiện hướng dẫn `InstallAppHelp`); app riêng thì tải hẳn trang của app đó kèm `?cai-app=1`, `InstallAppBanner` (trong `AppLayout`) hiện ô "Cài app …" với nút Cài app, đóng được. Đang mở trong app (standalone) thì không hiện ô và tắt nút.
- **Hai app trên một máy Android** (đợt 26, quyết định #122): `InstallableApps::scope($key, $userAgent)` cho app riêng phạm vi `/attendance` (đường dẫn của `route`) khi máy là Android, máy khác "/"; dùng ở manifest (`Vary: User-Agent`) và `pwaApps[].scope`. Chrome chỉ cho cài app có `start_url` nằm ngoài phạm vi các app đã cài, nên phải cài app riêng **trước** app chính. Trong app riêng, trang ngoài phạm vi (đăng nhập, hồ sơ) có thể hiện thêm thanh địa chỉ ở trên. Thông báo: `useNotifications` đăng ký service worker thứ hai theo `openedAppScope()` để Android hiện đúng tên app; đăng ký chung cũ tự chuyển sang (`moveFromShared`, gửi `replaces`, server từ chối nếu là của app chính). `push_subscriptions.device` (mã trong `localStorage` `pos.device`) + `Notifier::onePerDevice`: máy có cả hai đăng ký chỉ báo một lần, đúng app.
- Menu tài khoản không còn mục "Cài app" (đợt 9).
- **Chế độ app riêng** (đợt 10, quyết định #83): mở từ biểu tượng app riêng thì giao diện chỉ còn trang của app đó. Nhận biết trong cửa sổ app (chỉ khi standalone) bằng `sessionStorage` `pwa-app`: đường dẫn có `?pwa=<key>`, hoặc lúc vừa mở app (trang đầu, không có `document.referrer`, đã đăng nhập) thì lấy app của trang mở đầu (`'main'` với app chính). `useInstallApp.js`: `rememberApp(page, initial)` (gọi ở `app.js` mỗi lần đổi trang), `useAppMode()` → `scope` `{key, name, home, match, icon}` lấy từ prop chung **`pwaApps`** (`InstallableApps::scopes`, chỉ app người dùng được dùng), `routeMatches(name, pattern)` (kiểu `Str::is`). Khi có `scope`: `useNavigation` chỉ giữ mục menu khớp `match`; `AppLayout` lọc nút tắt và trang ngoài app (trừ `profile.*`, `password.*`) tự `router.visit(home, { replace: true })` và ẩn nội dung trang đó trong lúc chờ (`leaving`); `SidebarNav` logo = biểu tượng app (`icon`), bấm về `home`, tên = tên app; chuông gửi `?pwa=<key>` cho `notifications.feed` / `read` và server chỉ lấy các loại khai ở `notify` của app (`InstallableApps::notifyTypes`, mẫu `*` → `LIKE %`). Link Cài app của app riêng ở trang Cài đặt app kèm `?pwa=<key>&cai-app=1` để iPhone lưu đúng địa chỉ.

## Thông báo qua app (19/12/2026, đợt 22, quyết định #118)
- Cài đặt → Thông báo → thẻ **App**: `PUT notify-settings/app` (`notify-settings.app`, setting `notify.app.enabled`, mặc định bật), `POST notify-settings/app/test` gửi tới các máy của chính người bấm (cả khi công tắc chung tắt). Công tắc cho máy đang dùng là `Components/PushDeviceSwitch.vue`, dùng chung với chuông.
- `NotifyChannels::pushEnabled()` = công tắc chung; `Notifier::push($ids, $payload, $force)` trả về số máy gửi được. Tắt thì chuông vẫn ghi, Telegram / email không đổi.
- `push_subscriptions.app` = app đang mở lúc bật (`main`, `attendance`, null = trình duyệt); `InstallableApps::notifyIcons($app)` cho `icon` và `badge` (hình trắng nền trong, Android dùng ở thanh trạng thái và vòng tròn bên trái thông báo).
- **Biểu tượng nhỏ (`badge`) chọn theo từng app** (đợt 24, quyết định #121): khóa `badge` trong setting `app_<key>`: `{type: icon, icon}` hoặc `{type: image, image}`; không có khóa = theo logo app. `BadgeIcons` giữ danh sách hình (mã ký tự PrimeIcons, tên tiếng Việt; thêm hình thì thêm ở đây, `AppIcon` vẽ theo danh sách này). `AppIcon::silhouette` tách ảnh: nền trong suốt thì lấy phần có màu, có nền thì lấy phần khác màu viền; ảnh trơn hoặc kín khung thì không tách được (`hasShape` = false), dùng biểu tượng của app.
- `Components/NotifyBadgeField.vue` (trong `InstallAppSettings`): thông báo mẫu, 3 kiểu; ảnh vừa chọn gửi `POST apps/{app}/badge-preview` (`apps.badge-preview`, không lưu gì) để xem đúng hình máy chủ sẽ gửi. SVG đổi sang PNG nền trong suốt bằng `svgToPng(file, 512, null)`.
- Dòng tên phía trên thông báo do hệ điều hành đặt: muốn là tên app thì phải cài app và bật thông báo từ trong app. Chưa thử trên máy thật.

## Bộ nhớ đệm (19/12/2026, đợt 22, quyết định #119)
- `Support/AppCache` (setting `app_cache` `{enabled, version}`, mặc định tắt), `AppCacheController` (`app-cache.update`, `app-cache.clear`, quyền `settings.manage`), ô **Bộ nhớ đệm** trong Cài đặt app (`Apps/Partials/CachePanel.vue`).
- `public/sw.js` đăng ký bằng `/sw.js` (không lưu) hoặc `/sw.js?cache=<version>` (có lưu) qua `utils/serviceWorker.js`. Đổi `version` là trình duyệt cài bản mới, bản cũ đã lưu bị xóa; đăng ký thông báo đẩy vẫn giữ. Chỉ lưu `/build/assets`, `/avatars`, `/uploads/avatars|branding`, biểu tượng app. Trang, số liệu, `/notifications` không bao giờ qua cache (`AppCacheTest` kiểm).
- `useAppCache.js`: `applyAppCache(page)` gọi ở `app.js` khi tải và sau mỗi lần đổi trang; tải sẵn cả bản build một lần cho mỗi bản; menu và nút tắt dùng `prefetch` 5 giây, bấm lưu / xóa bất kỳ thì bỏ hết trang đã tải trước.
- Cần https (hoặc localhost); `http://pos.test` không chạy được phần này.

## Xóa dữ liệu và sao lưu (18/12/2026, quyết định #99, #100, #101)
Cuối trang Cài đặt app, chỉ vai trò `admin` (Gate `data.manage` trong `CoreServiceProvider`; người khác nhận prop `data` = null, gọi route bị 403).

- **Khai mục xóa** ở `module.php`: `'wipe' => ['customers' => ['label', 'icon', 'order', 'deletes', 'keeps', 'with' => [...], 'hidden' => true, 'handler' => CustomerWipe::class]]`. `with` = bị xóa kèm khi chọn một trong các mục đó (module khác tự khai, không gọi chéo); `hidden` = chỉ bị xóa kèm, không có thẻ riêng. `handler` theo `Contracts\WipesData`: `counts($set)` (nhãn => số lượng), `wipe($set)` (trả đường dẫn ảnh cần xóa). `'reset_defaults' => [Lop::class, 'ham']`: tạo lại dữ liệu mặc định sau khi xóa tất cả.
- `DataWiper`: `overview()`, `selectable()`, `expand($keys)`, `wipe($keys, $user, $backup)`, `reset($user, $backup)`, `history()`. Xóa trong một transaction bằng `DELETE` (không `TRUNCATE`: MySQL tự commit, và số id bị dùng lại). Ảnh xóa sau khi commit. Nhật ký ở `activity_log` (`log_name` = `data`).
- `AppTables::all()`: mọi bảng của app, đọc từ `Schema::create('...'` trong file migration + bảng Spatie, bảng con trước bảng cha. `AppTables::RUNTIME`: bảng tạm (phiên, cache, hàng đợi), sao lưu cấu trúc nhưng không sao lưu dữ liệu.
- `Backup`: `create($kind)`, `all()`, `path($name)`, `delete($name)`, `parts($path)`, `extractPart(...)`, `KEEP` = 5, `PART_BYTES` = 10 MB. File `pos-YYYYMMDD-HHMMSS-(thu-cong|truoc-khi-xoa).zip` trên disk `local`.
- `DriveBackup`: gọi ứng dụng web Apps Script của chủ cửa hàng (setting `backup_drive` {url, folder, sent}); khóa sinh từ `APP_KEY` nên đổi `APP_KEY` thì phải chép lại mã. `script()` là đoạn mã để dán; sửa đoạn mã thì cửa hàng đã kết nối phải dán và triển khai lại.
- Route (`can:data.manage`): `app-data.wipe`, `app-data.backups.store|download|destroy|drive`, `app-data.drive.connect|disconnect`. Mỗi lúc một việc (`Cache::lock('app-data')`).
- Lưu ý: hóa đơn **còn nợ** mà khách đã bị xóa thì khi trả hàng, app gợi ý hoàn đủ tiền (khoản nợ không còn để trừ). Thu ngân tự kiểm tra.

## Đăng nhập & đổi mật khẩu lần đầu
- Đăng nhập bằng tên đăng nhập, số điện thoại hoặc email; chặn dò mật khẩu 5 lần/khóa.
- **Luôn ghi nhớ đăng nhập**, chỉ thoát khi bấm Đăng xuất. `KeepLoginAlive` (đầu nhóm `web`, chạy sau controller) mỗi ngày gửi lại cookie ghi nhớ hạn 400 ngày, tạo mới từ dữ liệu người dùng (đổi mật khẩu xong máy đang dùng vẫn giữ đăng nhập; tạo `remember_token` nếu chưa có). Đăng xuất dùng `logoutCurrentDevice()` nên các máy khác cùng tài khoản vẫn đăng nhập. Lỗi 419: yêu cầu trang quay lại trang cũ (303) + flash `error`; `fetch` qua `utils/xsrfFetch.js` tự tải ngầm (HEAD) lấy mã XSRF mới rồi gửi lại một lần.
- `users.must_change_password = true` khi tài khoản mới tạo, hoặc quản trị viên đặt lại mật khẩu người khác. Middleware `EnsurePasswordIsChanged` chuyển mọi trang về `password.force` cho tới khi đổi xong.
- Mật khẩu tối thiểu 6 ký tự. Màn đổi lần đầu không hỏi mật khẩu cũ.
- `pos:sync` chỉ tạo tài khoản `admin` khi **chưa có ai giữ vai trò quản trị viên** (xét theo vai trò, không theo tên đăng nhập), nên đổi tên đăng nhập của quản trị viên thì deploy không tạo thêm tài khoản. Test: `SyncAndSupportTest`.
- Không có đăng ký công khai, không có quên mật khẩu tự phục vụ (admin đặt lại ở trang Người dùng).

## Lịch sử
- Chuyển từ Almira (bản phẳng): bỏ Breeze/Sanctum/đăng ký/xác minh email; menu và quyền chuyển sang khai báo theo module.
- 2026-12-11: bỏ trang "Bảng điều khiển" (`DashboardController`, `Dashboard.vue`, CSS `.dash-*`); route `dashboard` chuyển sang module Reports (trang Cửa hàng), tên route giữ nguyên nên chuyển hướng sau đăng nhập không đổi. Menu Hệ thống "Cửa hàng" (thông tin in hóa đơn, tiền tệ & thuế, đánh số) đổi tên thành **"Thiết lập cửa hàng"**. Thêm `SqlDate`.
- 2026-12-11: múi giờ app đọc `APP_TIMEZONE`, mặc định `Asia/Ho_Chi_Minh` (`config/app.php` trước đó ghi cứng `UTC`).
- 2026-12-12: `Period` chuyển từ module Reports về `Core\Support`, thêm kỳ `yesterday`; thêm component `PeriodBar` và các lớp `.app-sr`, `.app-chip` trong `ui.css`.
- 2026-12-14: lệnh `php artisan pos:demo` (`app/Console/Commands/DemoDataCommand.php`) tạo dữ liệu mẫu cho máy dev qua service thật của các module; không chạy khi `APP_ENV=production`, chỉ chạy một lần (dựa vào tài khoản `demo.quanly`), mật khẩu tài khoản mẫu lấy từ `DEMO_PASSWORD`.
- 2026-12-15: thông báo trong app + thông báo đẩy (`Notifier`, `WebPush`, `NotificationController`, bảng `app_notifications`, `push_subscriptions`, `NotificationBell`, `public/sw.js`, manifest); `StaffDirectory::idsCan|profiles`; `Xlsx::write` thêm tên sheet. Dùng đầu tiên cho module Chấm công. `AppDialog` bỏ qua ô chọn ngày khi tự đặt con trỏ; `ui.css`: toast vừa màn hình điện thoại; manifest lấy màu theo chủ đề (`THEME_COLORS`).
- 2026-12-16: `Core\Support\Validity` (hạn theo tháng / ngày), `utils/validity.js`, `addMonths` trong `utils/date.js`, component `DurationInput.vue`. Test `tests/Unit/ValidityTest.php`.
- 2026-12-16: chuỗi tiền dùng khoảng trắng không ngắt dòng trước `₫` (`formatMoney`, `Money::format`) để "650.000 ₫" không bị tách dòng; test so chuỗi tiền viết `"1.234.567\u{00A0}₫"`.
- 2026-12-16 (đợt 2): `Validity::REMIND_MAX`; `utils/validity.js` thêm `REMIND_MAX`, `durationLabel`, `daysAfter`; `DurationInput` prop `maxes`; `HelpTip` thêm prop `icon`, `hover`; component mới `CommissionTip.vue`.
- 16/12/2026: cài app (PWA): `InstallableApps` (đọc `apps` trong module.php, prop `pwa`, đăng nhập trong app riêng), `AppIcon` (PNG bằng GD, font lấy từ public/build/assets, lưu storage/app/app-icons), `InstallAppController` (manifest, `/apps/{app}/icon-{any|maskable|apple}-{180|192|512}.png`, `POST /apps/{app}`), `Setting::THEME_COLORS/themeColor()`; JS `useInstallApp`, `InstallAppHelp`, `InstallAppSettings`.
- 16/12/2026 (đợt 4): **Cài đặt > Thông báo** (menu Hệ thống, quyền `settings.manage`, route `notify-settings.edit|telegram|email|types|telegram.chats|test|retry`, trang `NotifySettings/Edit.vue` 4 thẻ: Loại thông báo, Telegram, Email, Nhật ký gửi). Kênh Telegram (một nhóm / chat của cửa hàng, nút Tìm nhóm) và Email (SMTP, mặc định Gmail + Mật khẩu ứng dụng, tối đa 5 người nhận); nút Gửi thử dùng thông tin trên form chưa lưu; mã bot / mật khẩu mã hóa, không trả ra trình duyệt, để trống = giữ. Migration `2026_12_16_500001` (`notification_deliveries`). `NotifyChannels`, `TelegramBot`, `MailSender`, `NotifySettingsController`, `ModuleRegistry::notificationTypes()`. Test `tests/Feature/Core/NotifySettingsTest.php` (8 ca).
- 16/12/2026 (đợt 5): **Thông báo giai đoạn 2.** Loại thông báo khai thêm `can`/`hint`/`schedule`/`defaults`; `Notifier::event`; người nhận theo quyền; kênh riêng mỗi người ở **Hồ sơ > Thông báo** (`ProfileNotifyController`, `Profile/Partials/NotifyPrefsForm.vue`: bảng loại × App / Telegram / Email, chỉ hiện loại mình có quyền, kết nối Telegram riêng bằng link `t.me/<bot>?start=<mã>` lưu Cache 30 phút + nút "Tôi đã bấm Start" (`TelegramBot::findStart`), Ngắt, Gửi thử). Trang Cài đặt > Thông báo: nhóm theo module, cột Nhân viên / Nhóm Telegram / Email chung, thẻ **Giờ gửi** (route `notify-settings.options`, `notify-settings.cron_key`). Tin theo giờ: `NotifyScheduler`, `RunNotifySchedule`, `pos:notify`, `notify.cron`. `resources/js/utils/postJson.js` dùng chung gọi JSON. Migration `2026_12_17_100001`.
- 16/12/2026 (đợt 6): **giữ đăng nhập tới khi bấm Đăng xuất**: `KeepLoginAlive`, `LoginRequest` luôn ghi nhớ, bỏ ô tick ở `Login.vue`, `logoutCurrentDevice()`, 419 quay lại trang cũ (`bootstrap/app.php`), `utils/xsrfFetch.js`. `Pos.vue`, `Return.vue`, `Appointments/Index.vue` gửi JSON qua `xsrfFetch`; xoá CSS `.app-auth-remember`. Test `tests/Feature/Core/StayLoggedInTest.php` (5 ca).
- 17/12/2026 (đợt 9, theo chị Ngọc): trang **Hệ thống → Cài đặt app** (`apps.index`, `Apps/Index.vue`) gom cài app chính + app Chấm công (đổi tên, ảnh app riêng chuyển về đây); `InstallAppBanner.vue` mời cài khi mở trang có `?cai-app=1`; bỏ mục "Cài app" ở menu tài khoản và nút cài trong `InstallAppSettings`. Sắp lại menu Hệ thống: Thông báo, Giao diện, Thiết lập cửa hàng, Người dùng, Vai trò & quyền, Hạng thành viên, Cài đặt app. App trong module.php thêm khóa `description`. Test trong `tests/Feature/Core/InstallAppTest.php`.
- 17/12/2026 (đợt 10, theo chị Ngọc): **app Chấm công chỉ có Chấm công** (chế độ app riêng, xem mục Cài app): prop `pwaApps`, `InstallableApps::scopes|notifyTypes`, khóa `notify` của app trong module.php, `notifications.feed|read` nhận `app`, `useAppMode`, `rememberApp`, `routeMatches`; sửa `useNavigation`, `SidebarNav`, `AppLayout`, `useNotifications`, `app.js`. Test trong `InstallAppTest.php`, `NotificationTest.php`.
- 18/12/2026 (đợt 16, theo chị Ngọc): **Xóa dữ liệu + Sao lưu** (xem mục riêng ở trên). Test `tests/Feature/Core/DataWipeTest.php` (9 ca), `BackupTest.php` (5 ca); test dùng thư mục tạm, không đụng `public/uploads` và `storage` thật.
- 19/12/2026 (đợt 21, theo chị Ngọc): **app full đổi tên, ảnh riêng + nhận SVG** cho mọi app ở Cài đặt app (xem mục Cài app). `InstallAppTest` thêm 2 ca.
- 19/12/2026 (đợt 22, theo chị Ngọc): khung app `AppShell.vue` giữ nguyên khi đổi trang; `ViewSwitch` / `useListView` / `AppPaginator` dùng chung; thẻ **App** ở Cài đặt → Thông báo; **Bộ nhớ đệm** (xem 2 mục trên). `NotificationTest` thêm 2 ca, mới `AppCacheTest`.
- 19/12/2026 (đợt 24, theo chị Ngọc): **chọn biểu tượng nhỏ trên thông báo** cho từng app (xem mục Thông báo qua app). `InstallAppTest` thêm 4 ca.
- 19/12/2026 (đợt 25): chuông trong app riêng gửi `?pwa=` thay `?app=` (tường lửa hosting chặn `?app=`); tải lỗi thì báo và có nút Thử lại.
- 19/12/2026 (đợt 26, theo chị Ngọc): cài app chính và app Chấm công cạnh nhau trên Android (xem mục Cài app). `NotificationTest` thêm 2 ca, `InstallAppTest` thêm 1 ca.
- 18/12/2026 (đợt 19, theo chị Ngọc): **giao diện thoáng hơn**: thang khoảng cách `--app-gap-*` + lớp `.app-sec-head`, `.app-desc`, `.app-btnrow` trong `ui.css`; `.field`, `.dialog-actions`, `.set-title`, `.ap-grid`, `.pf-grid` dùng biến; đoạn chữ trong hộp thoại và hàng công tắc `.st-switch-row` không còn dính khối dưới. Các module đổi khoảng cách giữa thẻ sang `--app-gap-card` (xem tom-tat mục 10, đợt 19). Tiêu đề hộp thoại (`.p-dialog-header`) cách nút đóng 12px; trang Hạng thành viên: nhãn - ô nhập 6px, ô mã màu co lại trên điện thoại.
- 18/12/2026 (đợt 19b, quyết định #110): `AppLayout` trên điện thoại (dưới 768px; từ đợt 19d là dưới 1280px, gồm cả máy tính bảng dọc và ngang) gom từ 2 nút tắt trở lên vào nút `.app-sc-more` (biểu tượng `pi-th-large`, tổng số `badge`) mở `Menu` `.app-sc-menu`; dải `.app-shortcuts.has-many` ẩn; tên trang `.app-title` tối đa 2 dòng.
- 2026-12-18: `pos:demo` chỉ tắt thông báo trong lúc tạo dữ liệu rồi trả lại như cũ. Trước đó để tắt luôn, làm test thông báo chạy sau bị lỗi tùy thứ tự.

## Loại cửa hàng và công tắc tính năng (18/12/2026, đợt 18)
Tab **Loại cửa hàng** trong Thiết lập cửa hàng, chỉ vai trò `admin` (Gate `features.manage`, route `PUT /store/features` = `store.features`).

| Mẫu | Combo & liệu trình (`packages`) | Lịch hẹn (`appointments`) | Hoa hồng (`commission`) |
|---|---|---|---|
| Spa (mặc định) | bật | bật | bật |
| Bán lẻ | tắt | bật | tắt |
| Tùy chỉnh | tự chọn | tự chọn | tự chọn |

- Lưu ở setting `features` (json `{store_type, packages, appointments, commission}`). Chưa có = Spa, bật hết. Dịch vụ luôn bật, không có công tắc.
- `Support/Features.php`: `on($key)` (khóa lạ = bật), `all()`, `storeType()`, `save($type, $flags)` (mẫu có sẵn thì bỏ qua `$flags`), `preset($type)`, `blocks($quyền|$nhóm)`, `blockedGroups()`, `blockedRoute($tên)`, `inUse($key)`.
- Khi tắt, Core tự lo: **quyền** trả về không cho cả admin (kiểm tra đăng ký trong `register()` để chạy trước Spatie), vai trò vẫn giữ quyền đó; **menu, nút tắt, trang Vai trò** ẩn nhóm đó; **đường dẫn** qua middleware `EnsureFeatureIsOn` về trang Cửa hàng kèm lời nhắn (gọi JSON thì 404); **thông báo** không gửi, ẩn ở Cài đặt > Thông báo nhưng giữ cài đặt cũ; **việc theo giờ** không chạy.
- Module khai phần của mình ở khóa `features` trong `module.php` (mẫu ở `_template.md`). `commission` chỉ là giao diện, không có quyền hay đường dẫn.
- Trước khi tắt thứ đang dùng: hộp hỏi lại ghi số gói còn hiệu lực / bảo hành và số lịch hẹn sắp tới. Không xóa dữ liệu nào.
- Test: `tests/Feature/Core/FeaturesTest.php`.
