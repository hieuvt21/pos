<?php

use App\Models\User;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\LoginThrottle;
use App\Modules\Core\Support\TempPassword;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerLogin;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Packages\Models\CustomerPackage;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Sales\Models\Sale;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServicePackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->artisan('pos:sync')->assertSuccessful();
    $this->manager = User::factory()->create(['name' => 'Quản Lý Bí Mật']);
    $this->manager->assignRole('manager');
    $this->lan = ptCustomer('Lan', '0901234567');
    $this->mai = ptCustomer('Mai', '0907654321');
});

/** Khách đã được cấp đăng nhập và đã tự đặt mật khẩu "mat-khau-1". */
function ptCustomer(string $name, string $phone): Customer
{
    static $n = 0;
    $n++;
    $c = Customer::create(['code' => 'KH-P'.$n, 'name' => $name, 'phone' => $phone, 'note' => 'Ghi chú nội bộ về khách']);
    app(CustomerLogin::class)->enable($c);
    $c->forceFill(['password' => 'mat-khau-1', 'must_change_password' => false, 'temp_password_expires_at' => null])->save();

    return $c;
}

function ptLogin(string $phone, string $password = 'mat-khau-1')
{
    return test()->post(route('portal.login.store'), ['phone' => $phone, 'password' => $password]);
}

function ptSale(Customer $c, array $over = []): Sale
{
    static $n = 0;
    $n++;
    $sale = Sale::create($over + [
        'code' => 'HD-P'.$n, 'idempotency_key' => 'pt'.$n, 'customer_id' => $c->id, 'customer_name' => $c->name,
        'gross_total' => 100000, 'subtotal' => 100000, 'total' => 100000, 'paid_total' => 120000, 'change_amount' => 20000, 'debt_amount' => 0,
        'status' => 'completed', 'note' => 'Ghi chú nội bộ hóa đơn', 'sold_by' => test()->manager->id, 'created_by' => test()->manager->id, 'sold_at' => now(),
    ]);
    $sale->lines()->create([
        'line_no' => 1, 'type' => 'product', 'item_id' => 1, 'item_code' => 'SP1', 'item_name' => 'Kem dưỡng', 'unit_name' => 'Hộp', 'quantity' => 2, 'unit_price' => 50000,
        'gross' => 100000, 'line_total' => 100000, 'cost_price' => 33333, 'staff_id' => test()->manager->id,
        'commission_type' => 'amount', 'commission_value' => 7777, 'commission_amount' => 7777,
    ]);

    return $sale;
}

/** Gói 3 buổi gội của khách, đã dùng 1 buổi. */
function ptPackage(Customer $c): CustomerPackage
{
    static $n = 0;
    $n++;
    $t = test();
    $cat = ServiceCategory::create(['name' => 'Spa '.$n, 'is_active' => true]);
    $svc = Service::create(['code' => 'DV-P'.$n, 'name' => 'Gội đầu', 'price' => 50000, 'commission_type' => 'amount', 'commission_value' => 0, 'is_active' => true, 'service_category_id' => $cat->id]);
    $t->actingAs($t->manager, 'web')->post(route('service_packages.store'), [
        'type' => 'combo', 'name' => 'Combo gội '.$n, 'service_category_id' => $cat->id, 'price' => 120000,
        'validity_days' => 30, 'warranty_days' => null, 'remind_after_days' => null,
        'sale_commission_type' => 'amount', 'sale_commission_value' => 5555,
        'usage_commission_mode' => 'per_item', 'usage_commission_type' => 'amount', 'usage_commission_value' => 0,
        'note' => null, 'is_active' => true,
        'items' => [['service_id' => $svc->id, 'quantity' => 3, 'commission_type' => 'amount', 'commission_value' => 0]],
    ])->assertSessionHasNoErrors();
    $p = app(PackageService::class)->issue([
        'customer_id' => $c->id, 'service_package_id' => ServicePackage::latest('id')->first()->id, 'sold_by' => $t->manager->id,
        'created_by' => $t->manager->id, 'payment_method' => 'cash', 'note' => 'Ghi chú nội bộ gói',
    ]);
    $item = app(PackageService::class)->forCustomer($c->id)[0]['items'][0];
    app(PackageService::class)->consume($p->id, $item['id'], $t->manager->id, 1, $t->manager->id);
    Auth::forgetGuards();
    $t->flushSession();

    return $p;
}

it('khách đăng nhập bằng số điện thoại, vào trang chính của mình, ghi lần đăng nhập', function () {
    $this->get('/portal')->assertRedirect(route('portal.login'));
    $this->get(route('portal.login'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Portal/Login', false));

    ptLogin('0901.234.567')->assertRedirect(route('portal.home'));
    $this->assertAuthenticated('customer')->assertGuest('web');
    expect($this->lan->fresh()->last_login_at)->not->toBeNull();

    $this->get(route('portal.home'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Portal/Home', false)
        ->where('profile.name', 'Lan')->where('portal.name', 'Lan')
        ->where('auth.user', null)->where('navigation', [])->where('shortcuts', [])->where('pwaApps', [])
        ->missing('profile.note'));
    $this->get(route('portal.login'))->assertRedirect(route('portal.home'));
    $this->get('/')->assertRedirect(route('portal.home'));
});

it('sai mật khẩu, chưa được cấp, khách đã xóa thì không vào được; sai 5 lần thì khóa', function () {
    $none = Customer::create(['code' => 'KH-X', 'name' => 'Chưa cấp', 'phone' => '0911111111']);
    ptLogin('0911111111', '123456')->assertSessionHasErrors('phone');
    expect($none->fresh()->password)->toBeNull();

    app(CustomerLogin::class)->disable($this->mai);
    ptLogin('0907654321')->assertSessionHasErrors('phone');
    expect(session('errors')->first('phone'))->toContain('chưa mở đăng nhập');
    $this->mai->delete();
    ptLogin('0907654321')->assertSessionHasErrors('phone');
    ptLogin('123')->assertSessionHasErrors('phone');

    foreach (range(1, LoginThrottle::PER_ACCOUNT) as $i) {
        ptLogin('0901234567', 'sai')->assertSessionHasErrors('phone');
    }
    ptLogin('0901234567')->assertSessionHasErrors('phone');
    expect(session('errors')->first('phone'))->toContain('quá nhiều lần');
    $this->assertGuest('customer');
});

it('vào bằng mật khẩu tạm thì phải đổi trước; quá 24 giờ thì hết dùng', function () {
    app(CustomerLogin::class)->reset($this->lan);
    ptLogin('0901234567', '123456')->assertRedirect(route('portal.home'));
    foreach (['portal.home', 'portal.packages', 'portal.purchases', 'portal.bookings'] as $name) {
        $this->get(route($name))->assertRedirect(route('portal.password.edit'));
    }
    $this->get(route('portal.password.edit'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Portal/Password', false)->where('forced', true));

    foreach (['123456', '0901234567', '12345'] as $bad) {
        $this->put(route('portal.password.update'), ['password' => $bad, 'password_confirmation' => $bad])->assertSessionHasErrors('password');
    }
    $this->put(route('portal.password.update'), ['password' => 'cua-lan-1', 'password_confirmation' => 'cua-lan-1'])->assertRedirect(route('portal.home'));
    $this->get(route('portal.home'))->assertOk();
    expect($this->lan->fresh()->temp_password_expires_at)->toBeNull();

    // Tự đổi thì phải nhập mật khẩu hiện tại
    $this->put(route('portal.password.update'), ['password' => 'cua-lan-2', 'password_confirmation' => 'cua-lan-2'])->assertSessionHasErrors('current_password');
    $this->put(route('portal.password.update'), ['current_password' => 'cua-lan-1', 'password' => 'cua-lan-2', 'password_confirmation' => 'cua-lan-2'])->assertSessionHasNoErrors();
    expect(Hash::check('cua-lan-2', $this->lan->fresh()->password))->toBeTrue();

    app(CustomerLogin::class)->reset($this->mai);
    $this->travel(TempPassword::HOURS * 60 + 1)->minutes();
    Auth::forgetGuards();
    $this->flushSession();
    ptLogin('0907654321', '123456')->assertSessionHasErrors('phone');
    expect(session('errors')->first('phone'))->toContain('hết hạn');
});

it('đặt lại mật khẩu hoặc tắt đăng nhập thì khách đang mở trang bị thoát ngay', function () {
    ptLogin('0901234567');
    app(CustomerLogin::class)->reset($this->lan->fresh());
    Auth::forgetGuards();
    $this->get(route('portal.home'))->assertRedirect(route('portal.login'))->assertSessionHas('error');
    $this->assertGuest('customer');

    ptLogin('0907654321');
    app(CustomerLogin::class)->disable($this->mai->fresh());
    Auth::forgetGuards();
    $this->get(route('portal.purchases'))->assertRedirect(route('portal.login'));
    $this->assertGuest('customer');
});

it('khách không vào được trang nhân viên, nhân viên không vào được trang khách', function () {
    ptLogin('0901234567');
    foreach (['/dashboard', '/customers', '/sales', '/appointments', '/booking-requests', '/users', '/profile'] as $url) {
        Auth::forgetGuards();
        Auth::shouldUse('web'); // mỗi lượt thật bắt đầu với guard mặc định
        $this->get($url)->assertRedirect(route('login'));
    }

    $this->flushSession();
    Auth::forgetGuards();
    $this->actingAs($this->manager, 'web')->get('/portal')->assertRedirect(route('portal.login'));
    // Rồi đăng nhập nhân viên thì không bị đưa sang trang khách
    Auth::forgetGuards();
    $this->manager->forceFill(['username' => 'quanly', 'password' => 'mat-khau-2'])->save();
    $this->withSession(['url.intended' => url('/portal')])->post('/login', ['login' => 'quanly', 'password' => 'mat-khau-2'])->assertRedirect('/dashboard');
});

it('mua hàng: chỉ hóa đơn của mình, không lộ ghi chú, hoa hồng, nhân viên, giá vốn', function () {
    $mine = ptSale($this->lan);
    $other = ptSale($this->mai);
    app(CustomerService::class)->addDebt($this->lan->id, 30000, 'sale', $mine->id, $this->manager->id, 'Ghi chú nội bộ nợ');
    ptLogin('0901234567');

    $list = $this->get(route('portal.purchases'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Portal/Purchases', false)
        ->has('sales.data', 1)->where('sales.data.0.code', $mine->code)->where('sales.data.0.items', 'Kem dưỡng ×2')
        ->where('debt', 30000)->has('debtEntries', 1)->where('debtEntries.0.label', 'Ghi nợ'));
    $detail = $this->getJson(route('portal.purchases.show', $mine))->assertOk()
        ->assertJsonPath('lines.0.name', 'Kem dưỡng')->assertJsonPath('paid', 100000);
    foreach ([$list->getContent(), $detail->getContent()] as $body) {
        expect(json_decode('"'.$body.'"') ?? $body)->not->toContain('nội bộ')->not->toContain('7777')->not->toContain('33333')->not->toContain('Bí Mật');
    }
    expect(array_keys($detail->json('lines.0')))->toBe(['name', 'options', 'unit', 'quantity', 'unit_price', 'discount_amount', 'line_total', 'returned_qty']);

    $this->getJson(route('portal.purchases.show', $other))->assertNotFound();
});

it('gói: chỉ gói của mình, có số buổi còn và các lần đã dùng, không lộ ghi chú, hoa hồng, nhân viên', function () {
    $p1 = ptPackage($this->lan);
    ptPackage($this->mai);
    ptLogin('0901234567');

    $res = $this->get(route('portal.packages'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Portal/Packages', false)
        ->has('packages', 1)->where('packages.0.id', $p1->id)
        ->where('packages.0.items.0.remaining', 2)->where('packages.0.items.0.total', 3)
        ->has('packages.0.uses', 1)->where('packages.0.uses.0.title', 'Gội đầu lần 1')->where('packages.0.uses.0.left', 'Còn 2/3 buổi'));
    $props = json_encode($res->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
    expect($props)->not->toContain('nội bộ')->not->toContain('5555')->not->toContain('Bí Mật');

    $this->get(route('portal.home'))->assertInertia(fn (Assert $p) => $p->has('packages', 1)->where('packages.0.uses', []));
});

it('tắt combo hoặc lịch hẹn ở Loại cửa hàng thì trang tương ứng của khách cũng ẩn', function () {
    ptLogin('0901234567');
    Features::save('custom', ['packages' => false, 'appointments' => false]);

    $this->get(route('portal.packages'))->assertRedirect(route('portal.home'))->assertSessionHas('error', 'Cửa hàng hiện không dùng tính năng này.');
    $this->get(route('portal.bookings'))->assertRedirect(route('portal.home'));
    $this->get(route('portal.home'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('packages', [])->where('upcoming', []));
});

it('đăng xuất chỉ thoát tài khoản khách, máy đang có nhân viên đăng nhập thì giữ nguyên', function () {
    $this->actingAs($this->manager, 'web');
    ptLogin('0901234567');
    $this->post(route('portal.logout'))->assertRedirect(route('portal.login'));
    $this->assertGuest('customer')->assertAuthenticated('web');
});

it('giữ đăng nhập lâu dài bằng cookie riêng của khách', function () {
    $res = ptLogin('0901234567');
    $name = Auth::guard('customer')->getRecallerName();
    $res->assertCookie($name);
    $cookie = $res->getCookie($name, false)->getValue();

    $this->flushSession();
    Auth::forgetGuards();
    $this->withUnencryptedCookie($name, $cookie)->get(route('portal.home'))->assertOk();
    $this->assertGuest('web');
});

it('app cài từ trang khách: mở thẳng /portal, tên theo app chính, không hiện cho nhân viên', function () {
    $this->get(route('portal.login'))->assertInertia(fn (Assert $p) => $p->where('pwa.key', 'portal')->where('pwa.manifest', '/apps/portal/manifest.webmanifest'));
    $main = $this->get('/manifest.webmanifest')->json();
    $this->get(route('apps.manifest', 'portal'))->assertOk()
        ->assertJsonPath('name', $main['name'])->assertJsonPath('start_url', '/portal?pwa=portal')->assertJsonPath('id', '/app/portal');

    $this->actingAs($this->manager, 'web')->get(route('apps.index'))
        ->assertInertia(fn (Assert $p) => $p->where('apps', fn ($apps) => ! collect($apps)->contains('key', 'portal')));
});
