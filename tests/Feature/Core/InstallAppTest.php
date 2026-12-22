<?php

use App\Models\User;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\AppIcon;
use App\Modules\Core\Support\BadgeIcons;
use App\Modules\Core\Support\InstallableApps;
use App\Modules\Core\Support\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->artisan('pos:sync');
    $this->manager = iaUser('manager');
    $this->cashier = iaUser('cashier');
});

afterEach(function () {
    // ảnh app tải lên trong test
    foreach (glob(public_path('uploads/branding/app-{attendance,main}-*'), GLOB_BRACE) ?: [] as $file) {
        @unlink($file);
    }
});

function iaUser(?string $role): User
{
    $u = User::factory()->create();
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

/** Nội dung ảnh PNG mà route biểu tượng trả về. */
function iaPng(TestResponse $res): string
{
    return file_get_contents($res->baseResponse->getFile()->getPathname());
}

it('manifest app chính: biểu tượng PNG vẽ sẵn theo màu và chữ cái của cửa hàng', function () {
    Setting::write(['shop_name' => 'Đông Á', 'theme' => 'purple']);

    $m = $this->get('/manifest.webmanifest')->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJsonPath('id', '/')->assertJsonPath('start_url', '/')->assertJsonPath('display', 'standalone')
        ->assertJsonPath('name', 'Đông Á')->assertJsonPath('theme_color', '#9333ea')
        ->json();

    expect(collect($m['icons'])->pluck('purpose')->all())->toBe(['any', 'any', 'maskable']);

    $png = iaPng($this->get($m['icons'][1]['src'])->assertOk()->assertHeader('Content-Type', 'image/png'));
    expect(getimagesizefromstring($png))->toMatchArray([0 => 512, 1 => 512]);
});

it('manifest app Chấm công: id riêng, mở thẳng trang chấm công, cùng phạm vi "/"', function () {
    $m = $this->get('/apps/attendance/manifest.webmanifest')->assertOk()
        ->assertJsonPath('id', '/app/attendance')
        ->assertJsonPath('name', 'Chấm công')
        ->assertJsonPath('start_url', '/attendance?pwa=attendance')
        ->assertJsonPath('scope', '/')
        ->json();

    $apple = iaPng($this->get(str_replace('any-192', 'apple-180', $m['icons'][0]['src']))->assertOk());
    expect(getimagesizefromstring($apple))->toMatchArray([0 => 180, 1 => 180]);

    $this->get('/apps/khong-co/manifest.webmanifest')->assertNotFound();
    $this->get('/apps/attendance/icon-any-100.png')->assertNotFound();
    $this->get('/apps/attendance/icon-tron-192.png')->assertNotFound();
});

it('Android: app Chấm công chỉ nhận phạm vi /attendance để cài được cạnh app chính; máy khác giữ "/"', function () {
    $android = ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/157.0 Mobile Safari/537.36'];
    $iphone = ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1'];

    $m = $this->get('/apps/attendance/manifest.webmanifest', $android)->assertOk()
        ->assertJsonPath('scope', '/attendance')->assertJsonPath('id', '/app/attendance')->json();
    expect($m['start_url'])->toStartWith($m['scope']);
    $this->get('/manifest.webmanifest', $android)->assertJsonPath('scope', '/')->assertJsonPath('start_url', '/');
    $this->get('/apps/attendance/manifest.webmanifest', $iphone)->assertJsonPath('scope', '/');

    $this->actingAs($this->cashier)->get(route('attendance.index'), $android)->assertInertia(fn (Assert $p) => $p->where('pwaApps.0.scope', '/attendance'));
    $this->actingAs($this->cashier)->get(route('attendance.index'), $iphone)->assertInertia(fn (Assert $p) => $p->where('pwaApps.0.scope', '/'));
});

it('trang Chấm công gắn manifest app Chấm công, trang khác gắn app chính', function () {
    $this->actingAs($this->cashier)->get(route('attendance.index'))->assertOk()
        ->assertSee('/apps/attendance/manifest.webmanifest', false)
        ->assertSee('apple-touch-icon', false)
        ->assertInertia(fn (Assert $p) => $p->where('pwa.key', 'attendance')->where('pwa.name', 'Chấm công'));

    $this->actingAs($this->cashier)->get(route('profile.edit'))->assertOk()
        ->assertSee('href="/manifest.webmanifest"', false)
        ->assertInertia(fn (Assert $p) => $p->where('pwa.key', 'main')->where('pwa.manifest', '/manifest.webmanifest'));
});

it('quản lý đổi tên, ảnh app Chấm công; nhân viên không đổi được', function () {
    $before = $this->get('/apps/attendance/manifest.webmanifest')->json('icons.0.src');

    $this->actingAs($this->cashier)->post(route('apps.update', 'attendance'), ['name' => 'Điểm danh'])->assertForbidden();
    $this->actingAs($this->manager)->post(route('apps.update', 'khong-co'), ['name' => 'X'])->assertNotFound();

    $this->actingAs($this->manager)->post(route('apps.update', 'attendance'), [
        'name' => '  Điểm danh ',
        'image' => UploadedFile::fake()->image('logo.png', 300, 200),
    ])->assertRedirect()->assertSessionHas('success');

    $own = Setting::json('app_attendance', []);
    expect($own['name'])->toBe('Điểm danh')
        ->and($own['image'])->toStartWith('uploads/branding/app-attendance-')
        ->and(is_file(public_path($own['image'])))->toBeTrue();

    $m = $this->get('/apps/attendance/manifest.webmanifest')->assertJsonPath('name', 'Điểm danh')->json();
    expect($m['icons'][0]['src'])->not->toBe($before);
    $png = iaPng($this->get($m['icons'][2]['src'])->assertOk());
    expect(getimagesizefromstring($png))->toMatchArray([0 => 512, 1 => 512]);

    // Bỏ ảnh + tên trùng tên gốc = quay về mặc định
    $this->actingAs($this->manager)->post(route('apps.update', 'attendance'), ['name' => 'Chấm công', 'remove_image' => true])->assertRedirect();
    expect(Setting::json('app_attendance', []))->toBe(['name' => null, 'image' => null])
        ->and(is_file(public_path($own['image'])))->toBeFalse();
    $this->get('/apps/attendance/manifest.webmanifest')->assertJsonPath('name', 'Chấm công')->assertJsonPath('icons.0.src', $before);
});

it('app full: đổi tên, ảnh riêng trên màn hình chính, không đổi tên và logo trong app; để trống thì theo Giao diện', function () {
    Setting::write(['shop_name' => 'Đông Á']);
    $before = $this->get('/manifest.webmanifest')->json('icons.0.src');

    // Cần quyền settings.manage
    $this->actingAs($this->cashier)->post(route('apps.update', 'main'), ['name' => 'X'])->assertForbidden();
    $this->actingAs($this->manager)->post(route('apps.update', 'main'), ['name' => 'X'])->assertForbidden();
    $this->manager->givePermissionTo('settings.manage');
    $boss = $this->manager->fresh();

    // Chỉ đổi tên: biểu tượng giữ nguyên
    $this->actingAs($boss)->post(route('apps.update', 'main'), ['name' => ' Tạp hoá Ngọc '])->assertRedirect()->assertSessionHas('success');
    $this->get('/manifest.webmanifest')->assertJsonPath('name', 'Tạp hoá Ngọc')->assertJsonPath('id', '/')->assertJsonPath('icons.0.src', $before);

    $this->actingAs($boss)->post(route('apps.update', 'main'), [
        'name' => 'Tạp hoá Ngọc',
        'image' => UploadedFile::fake()->image('logo.png', 1024, 1024),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $own = Setting::json('app_main', []);
    expect($own['image'])->toStartWith('uploads/branding/app-main-')->and(is_file(public_path($own['image'])))->toBeTrue();

    $m = $this->get('/manifest.webmanifest')->json();
    expect($m['icons'][0]['src'])->not->toBe($before);
    expect(getimagesizefromstring(iaPng($this->get($m['icons'][1]['src'])->assertOk())))->toMatchArray([0 => 512, 1 => 512]);

    // Tên, logo trong app vẫn theo Giao diện; app Chấm công không đổi theo
    $this->actingAs($boss)->get(route('apps.index'))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('branding.name', 'Đông Á')->where('branding.logo.image_url', null)
            ->where('pwa.name', 'Tạp hoá Ngọc')
            ->where('apps.0.name', 'Tạp hoá Ngọc')->where('apps.0.settings.key', 'main')
            ->where('apps.0.settings.default_name', 'Đông Á')->where('apps.0.settings.custom_name', 'Tạp hoá Ngọc')
            ->where('apps.0.settings.has_image', true)->where('apps.1.name', 'Chấm công')->where('apps.1.settings.has_image', false));

    // Dùng mặc định: về lại tên, logo ở Giao diện và đổi theo Giao diện
    $this->actingAs($boss)->post(route('apps.update', 'main'), ['name' => '', 'remove_image' => true])->assertRedirect();
    expect(Setting::json('app_main', []))->toBe(['name' => null, 'image' => null])
        ->and(is_file(public_path($own['image'])))->toBeFalse();
    $this->get('/manifest.webmanifest')->assertJsonPath('name', 'Đông Á')->assertJsonPath('icons.0.src', $before);
    Setting::write(['shop_name' => 'Tây Á']);
    $this->get('/manifest.webmanifest')->assertJsonPath('name', 'Tây Á');
});

it('máy chủ không nhận file SVG gốc (trình duyệt đã đổi sang PNG), kể cả khi đổi đuôi', function () {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><script>alert(1)</script><rect width="512" height="512"/></svg>';

    foreach (['logo.svg', 'logo.png'] as $name) {
        $this->actingAs($this->manager)->post(route('apps.update', 'attendance'), [
            'image' => UploadedFile::fake()->createWithContent($name, $svg),
        ])->assertSessionHasErrors('image');
    }
    expect(Setting::json('app_attendance', []))->toBe([]);
});

it('kiểm tra ảnh và tên app', function () {
    $this->actingAs($this->manager)->post(route('apps.update', 'attendance'), [
        'name' => str_repeat('a', 31),
        'image' => UploadedFile::fake()->image('nho.png', 100, 100),
    ])->assertSessionHasErrors(['name', 'image']);

    $this->actingAs($this->manager)->post(route('apps.update', 'attendance'), [
        'image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
    ])->assertSessionHasErrors('image');
});

it('Hệ thống → Cài đặt app: ai cũng mở được, app riêng theo quyền, ô đổi tên / ảnh chỉ cho người quản lý app', function () {
    $nobody = iaUser(null);
    $this->actingAs($nobody)->get(route('apps.index'))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Apps/Index', false)
            ->has('apps', 1)->where('apps.0.key', 'main')->where('apps.0.url', null)
            ->where('apps.0.settings', null)->where('canBrand', false));

    $this->actingAs($this->cashier)->get(route('apps.index'))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->has('apps', 2)
            ->where('apps.1.key', 'attendance')->where('apps.1.name', 'Chấm công')
            ->where('apps.1.url', '/attendance?pwa=attendance&cai-app=1')->where('apps.1.settings', null));

    $this->actingAs($this->manager)->get(route('apps.index'))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('apps.1.settings.key', 'attendance')
            ->where('apps.1.settings.default_name', 'Chấm công')
            ->where('apps.1.settings.has_image', false)->where('apps.1.settings.glyph', 'pi-map-marker'));

    // Trang Cài đặt chấm công không còn ô app
    $this->actingAs($this->manager)->get(route('attendance.settings'))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->missing('app'));
});

it('mọi trang có danh sách app riêng người dùng được dùng (pwaApps) để app Chấm công chỉ hiện trang chấm công', function () {
    $this->actingAs($this->cashier)->get(route('profile.edit'))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->has('pwaApps', 1)
            ->where('pwaApps.0.key', 'attendance')->where('pwaApps.0.name', 'Chấm công')
            ->where('pwaApps.0.home', '/attendance')->where('pwaApps.0.match', 'attendance.*')
            ->has('pwaApps.0.icon')); // logo thanh bên khi mở trong app Chấm công
    $this->actingAs(iaUser(null))->get(route('profile.edit'))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('pwaApps', []));
});

it('menu Hệ thống: Thông báo, Giao diện, Thiết lập cửa hàng, Người dùng, Vai trò, Hạng thành viên, Cài đặt app, Dữ liệu', function () {
    $admin = User::where('username', 'admin')->first();
    $group = collect(app(ModuleRegistry::class)->navigation($admin))->firstWhere('label', 'Hệ thống');

    expect(collect($group['items'])->pluck('label')->all())->toBe([
        'Thông báo', 'Giao diện', 'Thiết lập cửa hàng', 'Người dùng', 'Vai trò & quyền', 'Hạng thành viên', 'Cài đặt app', 'Dữ liệu',
    ]);

    // Nhân viên không có quyền cài đặt vẫn thấy Cài đặt app
    $cashierItems = collect(app(ModuleRegistry::class)->navigation($this->cashier))
        ->firstWhere('label', 'Hệ thống')['items'];
    expect(collect($cashierItems)->pluck('label')->all())->toContain('Cài đặt app')->not->toContain('Dữ liệu');
});

it('mở app Chấm công khi chưa đăng nhập: bật sẵn ghi nhớ, đăng nhập xong về trang chấm công', function () {
    $this->get('/attendance?pwa=attendance')->assertRedirect(route('login'));
    $this->get(route('login'))->assertInertia(fn (Assert $p) => $p->where('app.key', 'attendance')->where('app.name', 'Chấm công'));

    $this->post('/login', ['login' => $this->cashier->email, 'password' => 'password', 'remember' => true])
        ->assertRedirect('/attendance?pwa=attendance');
});

it('đăng nhập lại trong app Chấm công (không có trang định vào) thì về trang chấm công', function () {
    $this->get(route('login'))->assertInertia(fn (Assert $p) => $p->where('app', null));

    $this->post('/login', ['login' => $this->cashier->email, 'password' => 'password', 'app' => 'attendance'])
        ->assertRedirect(route('attendance.index', absolute: false));
    $this->post('/logout');

    // không có quyền chấm công, hoặc app không tồn tại: về trang chủ như thường
    $nobody = iaUser(null);
    $this->post('/login', ['login' => $nobody->email, 'password' => 'password', 'app' => 'attendance'])
        ->assertRedirect(route($nobody->homeRoute(), absolute: false));
});

/** Ảnh PNG thử: nền màu (null = trong suốt) + hình tròn màu ở giữa. */
function iaLogo(?array $bg, ?array $circle): UploadedFile
{
    $im = imagecreatetruecolor(300, 300);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, $bg ? imagecolorallocate($im, ...$bg) : imagecolorallocatealpha($im, 0, 0, 0, 127));
    if ($circle) {
        imagefilledellipse($im, 150, 150, 120, 120, imagecolorallocate($im, ...$circle));
    }
    ob_start();
    imagepng($im);

    return UploadedFile::fake()->createWithContent('logo.png', (string) ob_get_clean());
}

/** Độ đục (0..1) ở giữa và ở góc của biểu tượng nhỏ, kèm kiểm tra chỉ có màu trắng. */
function iaBadgeAlpha(string $png): array
{
    $im = imagecreatefromstring($png);
    $at = function (int $x, int $y) use ($im) {
        $c = imagecolorat($im, $x, $y);
        $a = 1 - (($c >> 24) & 0x7F) / 127;
        expect($a < 0.05 || ($c & 0xFFFFFF) === 0xFFFFFF)->toBeTrue();

        return round($a);
    };

    return [$at(96, 96), $at(4, 4)];
}

it('biểu tượng nhỏ trên thông báo: mặc định tách từ logo app, bỏ nền', function () {
    $badge = fn () => app(InstallableApps::class)->notifyIcons('attendance')['badge'];
    $glyph = $badge();

    foreach ([[[255, 255, 255], [0, 80, 160]], [[0, 80, 160], [255, 255, 255]], [null, [0, 80, 160]], [null, [255, 255, 255]]] as [$bg, $circle]) {
        $this->actingAs($this->manager)->post(route('apps.update', 'attendance'), ['image' => iaLogo($bg, $circle)])->assertSessionHasNoErrors();
        expect($badge())->not->toBe($glyph)
            ->and(iaBadgeAlpha(iaPng($this->get($badge())->assertOk())))->toBe([1.0, 0.0]);
    }

    // Ảnh trơn không tách được hình: vẽ biểu tượng của app, báo cho trang cài đặt biết
    $this->actingAs($this->manager)->post(route('apps.update', 'attendance'), ['image' => iaLogo([0, 80, 160], null)])->assertSessionHasNoErrors();
    $this->get($badge())->assertOk();
    $this->actingAs($this->manager)->get(route('apps.index'))
        ->assertInertia(fn (Assert $p) => $p->where('apps.1.settings.badge.type', 'logo')->where('apps.1.settings.badge.logo_ok', false));
});

it('biểu tượng nhỏ: chọn hình có sẵn, tải hình riêng, quay về theo logo', function () {
    $badge = fn (string $app = 'attendance') => app(InstallableApps::class)->notifyIcons($app)['badge'];
    $send = fn (array $data) => $this->actingAs($this->manager)->post(route('apps.update', 'attendance'), $data);
    $before = $badge();
    $main = $badge('main');
    $icon = app(InstallableApps::class)->notifyIcons('attendance')['icon'];

    $send(['badge_type' => 'icon', 'badge_icon' => 'pi-khong-co'])->assertSessionHasErrors('badge_icon');
    $send(['badge_type' => 'icon'])->assertSessionHasErrors('badge_icon');
    $send(['badge_type' => 'image'])->assertSessionHasErrors('badge_image');
    $send(['badge_type' => 'image', 'badge_image' => iaLogo([9, 9, 9], null)])->assertSessionHasErrors('badge_image');

    $send(['badge_type' => 'icon', 'badge_icon' => 'pi-sparkles'])->assertSessionHasNoErrors();
    expect(Setting::json('app_attendance', [])['badge'])->toBe(['type' => 'icon', 'icon' => 'pi-sparkles'])
        ->and($badge())->not->toBe($before)->and($badge('main'))->toBe($main)
        ->and(app(InstallableApps::class)->notifyIcons('attendance')['icon'])->toBe($icon); // biểu tượng app giữ nguyên

    $send(['badge_type' => 'image', 'badge_image' => iaLogo(null, [0, 0, 0])])->assertSessionHasNoErrors();
    $own = Setting::json('app_attendance', [])['badge']['image'];
    expect($own)->toStartWith('uploads/branding/app-attendance-badge-')->and(is_file(public_path($own)))->toBeTrue()
        ->and(iaBadgeAlpha(iaPng($this->get($badge())->assertOk())))->toBe([1.0, 0.0]);

    // Đổi tên không gửi gì về biểu tượng nhỏ, hoặc gửi lại kiểu "ảnh" không kèm ảnh mới: giữ ảnh cũ
    $send(['name' => 'Điểm danh'])->assertSessionHasNoErrors();
    $send(['name' => 'Điểm danh', 'badge_type' => 'image'])->assertSessionHasNoErrors();
    expect(Setting::json('app_attendance', [])['badge']['image'])->toBe($own)->and(is_file(public_path($own)))->toBeTrue();

    $send(['badge_type' => 'logo'])->assertSessionHasNoErrors();
    expect(Setting::json('app_attendance', []))->not->toHaveKey('badge')
        ->and(is_file(public_path($own)))->toBeFalse()->and($badge())->toBe($before);
});

it('mọi hình có sẵn đều vẽ được và khác nhau', function () {
    $hashes = collect(BadgeIcons::keys())->map(fn ($key) => md5(AppIcon::png(['glyph' => $key, 'text' => 'A'], 'badge', 180)));
    expect($hashes->unique()->count())->toBe($hashes->count())->toBeGreaterThanOrEqual(60);
    foreach (Setting::LOGO_ICONS as $key) {
        expect(BadgeIcons::keys())->toContain($key); // biểu tượng ở Giao diện cũng vẽ bằng danh sách này
    }
});

it('xem trước biểu tượng nhỏ: cần quyền, không lưu gì', function () {
    $url = route('apps.badge-preview', 'attendance');
    $this->actingAs($this->cashier)->postJson($url, ['badge_image' => iaLogo(null, [0, 0, 0])])->assertForbidden();
    $this->actingAs($this->manager)->postJson($url, [])->assertJsonValidationErrors('badge_image');
    $this->actingAs($this->manager)->postJson($url, ['badge_image' => iaLogo([9, 9, 9], null)])->assertJsonValidationErrors('badge_image');

    $res = $this->actingAs($this->manager)->postJson($url, ['badge_image' => iaLogo([255, 255, 255], [200, 0, 0])])->assertOk();
    expect(iaBadgeAlpha(base64_decode(substr($res->json('preview'), strlen('data:image/png;base64,')))))->toBe([1.0, 0.0])
        ->and(Setting::json('app_attendance', []))->toBe([]);
});
