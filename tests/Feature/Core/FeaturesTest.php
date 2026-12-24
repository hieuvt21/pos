<?php

use App\Models\User;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Appointments\Support\AppointmentNotices;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Core\Support\NotifyChannels;
use App\Modules\Core\Support\Period;
use App\Modules\Customers\Models\Customer;
use App\Modules\Packages\Models\CustomerPackage;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Packages\Support\PackageNotices;
use App\Modules\Reports\Services\StoreOverview;
use App\Modules\Reports\Support\DailySummary;
use App\Modules\Sales\Models\Sale;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServicePackage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->admin = ftUser('admin');
    $this->manager = ftUser('manager');
    $this->cashier = ftUser('cashier');
    $this->customer = Customer::create(['code' => 'KH-F1', 'name' => 'Lan', 'phone' => '0901234567']);
    $this->cat = ServiceCategory::create(['name' => 'Spa', 'is_active' => true]);
    $this->svc = Service::create(['code' => 'DV-F1', 'name' => 'Gội đầu', 'price' => 50000, 'commission_type' => 'amount', 'commission_value' => 5000, 'is_active' => true, 'service_category_id' => $this->cat->id]);
    $this->pkg = ServicePackage::create(['code' => 'GOI-F1', 'type' => 'combo', 'name' => 'Combo gội 10 lần', 'service_category_id' => $this->cat->id, 'price' => 400000, 'sale_commission_type' => 'amount', 'sale_commission_value' => 0, 'is_active' => true]);
    $this->pkg->items()->create(['service_id' => $this->svc->id, 'quantity' => 10]);
    $this->product = Product::create(['code' => 'SP-F1', 'name' => 'Nước suối', 'category_id' => Category::create(['name' => 'Tạp hóa', 'is_active' => true])->id, 'unit_id' => Unit::where('is_default', true)->value('id'), 'track_stock' => false, 'cost_price' => 3000]);
    ProductPrice::create(['product_id' => $this->product->id, 'price_list_id' => PriceList::where('is_default', true)->value('id'), 'price' => 10000, 'min_qty' => null]);
    $this->withSession(passwordConfirmed()); // lưu Loại cửa hàng hỏi mật khẩu (nhớ 10 phút)
});

function ftUser(?string $role): User
{
    $u = User::factory()->create();
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

/** Khách đã mua một combo 10 lần. */
function ftIssue(): CustomerPackage
{
    $t = test();

    return app(PackageService::class)->issue([
        'customer_id' => $t->customer->id, 'service_package_id' => $t->pkg->id,
        'sold_by' => $t->manager->id, 'created_by' => $t->manager->id, 'payment_method' => 'cash',
    ]);
}

/** @return list<string> */
function ftMenu(User $user): array
{
    return collect(app(ModuleRegistry::class)->navigation($user))->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->all();
}

function ftCart(array $lines, array $over = []): array
{
    return $over + ['lines' => $lines, 'payments' => [['method' => 'cash', 'amount' => 10000000]]];
}

it('mặc định (chưa cài đặt gì) là Spa: bật hết trừ sản phẩm ghép và giao việc; khóa lạ coi như bật', function () {
    expect(Features::storeType())->toBe('spa')
        ->and(Features::all())->toBe(['packages' => true, 'appointments' => true, 'commission' => true, 'assembled' => false, 'tasks' => false])
        ->and(Features::on('khong-co'))->toBeTrue()
        ->and(Features::blockedGroups())->toBe(['assembled_products', 'tasks'])
        ->and(ftMenu($this->manager))->toContain('Dịch vụ', 'Combo', 'Liệu trình', 'Gói của khách', 'Lịch hẹn')->not->toContain('Công việc');
});

it('mẫu Bán lẻ: ẩn combo, liệu trình, gói của khách; giữ Dịch vụ và Lịch hẹn; tắt hoa hồng', function () {
    Features::save('retail');

    expect(Features::storeType())->toBe('retail')
        ->and(Features::all())->toBe(['packages' => false, 'appointments' => true, 'commission' => false, 'assembled' => true, 'tasks' => true]);
    foreach ([$this->admin, $this->manager] as $user) {
        expect(ftMenu($user))->toContain('Dịch vụ', 'Danh mục dịch vụ', 'Lịch hẹn', 'Công việc', 'Nhật ký công việc')
            ->not->toContain('Combo')->not->toContain('Liệu trình')->not->toContain('Gói của khách');
        expect(collect(app(ModuleRegistry::class)->shortcuts($user))->pluck('label'))->toContain('Lịch hẹn')->not->toContain('Gói của khách');
    }

    // Đổi về Spa là có lại như cũ
    Features::save('spa');
    expect(ftMenu($this->manager))->toContain('Combo', 'Liệu trình', 'Gói của khách');
});

it('tính năng đang tắt thì không ai có quyền, kể cả quản trị viên và người có quyền qua vai trò', function () {
    Features::save('retail');

    expect($this->admin->can('customer_packages.view'))->toBeFalse()
        ->and($this->manager->can('customer_packages.view'))->toBeFalse()
        ->and($this->cashier->can('service_packages.view'))->toBeFalse()
        ->and($this->admin->can('appointments.view'))->toBeTrue()
        ->and($this->manager->can('services.view'))->toBeTrue()
        // quyền vẫn nằm trong vai trò, bật lại là có
        ->and(Role::findByName('manager')->hasPermissionTo('customer_packages.view'))->toBeTrue();

    foreach ([$this->admin, $this->manager] as $user) {
        $this->actingAs($user)->get(route('appearance.edit'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('features', ['packages' => false, 'appointments' => true, 'commission' => false, 'assembled' => true, 'tasks' => true])
            ->where('auth.blocked', ['customer_packages', 'service_packages'])
            ->where('auth.user.permissions', fn ($names) => ! collect($names)->contains('customer_packages.view')
                && ! collect($names)->contains('service_packages.view') && collect($names)->contains('appointments.view')));
    }
});

it('đường dẫn của tính năng đang tắt: chuyển về trang Cửa hàng kèm lời nhắn; gọi JSON thì 404', function () {
    Features::save('retail');
    $message = 'Tính năng "Combo & liệu trình" đang tắt. Bật lại ở Hệ thống → Thiết lập cửa hàng → Loại cửa hàng.';

    foreach (['customer_packages.index', 'service_combos.index', 'service_courses.index'] as $name) {
        $this->actingAs($this->admin)->get(route($name))->assertRedirect(route('dashboard'))->assertSessionHas('error', $message);
    }
    $this->actingAs($this->admin)->post(route('customer_packages.store'), [])->assertRedirect(route('dashboard'));
    $this->actingAs($this->cashier)->getJson(route('pos.customer_packages', $this->customer))->assertNotFound()->assertJson(['message' => $message]);

    // Phần khác vẫn mở bình thường
    $this->actingAs($this->cashier)->get(route('appointments.index'))->assertOk();
    $this->actingAs($this->manager)->get(route('services.index'))->assertOk();

    Features::save('custom', ['appointments' => false]);
    $this->actingAs($this->cashier)->get(route('appointments.index'))->assertRedirect(route('dashboard'));

    // Chưa đăng nhập thì về trang đăng nhập như thường
    auth()->logout();
    $this->get(route('appointments.index'))->assertRedirect(route('login'));
});

it('chỉ quản trị viên xem và lưu được Loại cửa hàng', function () {
    $this->manager->givePermissionTo('settings.manage');

    $this->actingAs($this->manager)->get(route('store.edit'))->assertInertia(fn (AssertableInertia $p) => $p->where('features', null));
    $this->actingAs($this->manager)->put(route('store.features'), ['store_type' => 'retail'])->assertForbidden();
    expect(Features::storeType())->toBe('spa');

    $this->actingAs($this->admin)->get(route('store.edit'))->assertInertia(fn (AssertableInertia $p) => $p
        ->where('features.store_type', 'spa')
        ->has('features.types', 3)
        ->where('features.types.1.flags', ['packages' => false, 'appointments' => true, 'commission' => false, 'assembled' => true, 'tasks' => true])
        ->where('features.items', fn ($items) => collect($items)->pluck('key')->all() === ['packages', 'appointments', 'commission', 'assembled', 'tasks']));
    $this->actingAs($this->admin)->put(route('store.features'), ['store_type' => 'retail'])->assertSessionHasNoErrors();
    expect(Features::storeType())->toBe('retail')->and(Features::on('packages'))->toBeFalse();

    $this->actingAs($this->admin)->put(route('store.features'), ['store_type' => 'sieu-thi'])->assertSessionHasErrors('store_type');
});

it('lưu: mẫu có sẵn thì công tắc theo mẫu, Tùy chỉnh thì theo công tắc gửi lên (bỏ khóa lạ)', function () {
    $this->actingAs($this->admin)->put(route('store.features'), ['store_type' => 'retail', 'flags' => ['packages' => true, 'commission' => true]]);
    expect(Features::all())->toBe(['packages' => false, 'appointments' => true, 'commission' => false, 'assembled' => true, 'tasks' => true]);

    $this->actingAs($this->admin)->put(route('store.features'), ['store_type' => 'custom', 'flags' => ['commission' => true, 'appointments' => false, 'la' => false]]);
    expect(Features::storeType())->toBe('custom')
        ->and(Features::all())->toBe(['packages' => false, 'appointments' => false, 'commission' => true, 'assembled' => true, 'tasks' => true]); // không gửi thì giữ như đang có
});

it('trước khi tắt: đếm gói của khách còn hiệu lực và lịch hẹn sắp tới', function () {
    ftIssue();
    ftIssue()->update(['cancelled_at' => now()]);
    ftIssue()->update(['expires_at' => now()->subDay()]);
    ftIssue()->update(['completed_at' => now()->subDay(), 'warranty_until' => now()->addDays(5)]);
    ftIssue()->update(['completed_at' => now()->subDay(), 'warranty_until' => null]);
    app(AppointmentService::class)->create(['customer_id' => $this->customer->id, 'date' => now()->addDay()->toDateString(), 'items' => [['service_id' => $this->svc->id]]], $this->admin->id);

    expect(Features::inUse('packages'))->toBe(['gói của khách còn hiệu lực hoặc bảo hành' => 2])
        ->and(Features::inUse('appointments'))->toBe(['lịch hẹn sắp tới' => 1])
        ->and(Features::inUse('commission'))->toBe([]);
    $this->actingAs($this->admin)->get(route('store.edit'))->assertInertia(fn (AssertableInertia $p) => $p
        ->where('features.items.0.in_use.0.count', 2)->where('features.items.1.in_use.0.count', 1)->where('features.items.2.in_use', []));
});

it('thông báo, việc theo giờ và trang Vai trò bỏ phần của tính năng đang tắt; cài cũ vẫn giữ', function () {
    $config = NotifyChannels::config();
    $config['types'] = ['package.sold' => ['app' => true, 'telegram' => false, 'email' => true]];
    NotifyChannels::save($config);
    Features::save('retail');
    $registry = app(ModuleRegistry::class);

    expect(collect($registry->notificationTypes())->pluck('key'))->not->toContain('package.sold')->toContain('appointment', 'sale.created')
        ->and(collect($registry->notificationTypes(true))->pluck('key'))->toContain('package.sold')
        ->and($registry->schedules())->not->toContain([PackageNotices::class, 'run'])->toContain([AppointmentNotices::class, 'run'], [DailySummary::class, 'run'])
        ->and(collect($registry->permissionGroups())->pluck('key'))->not->toContain('customer_packages')->not->toContain('service_packages')->toContain('services', 'appointments')
        ->and($registry->permissionNames())->toContain('customer_packages.view');

    // Lưu bảng chọn kênh khi đang tắt không làm mất cài đặt của loại đang ẩn
    $this->actingAs($this->admin)->put(route('notify-settings.types'), ['types' => ['sale.created' => ['app' => true]]])->assertSessionHasNoErrors();
    expect(NotifyChannels::config()['types']['package.sold'])->toBe(['app' => true, 'telegram' => false, 'email' => true]);

    // Không gửi thông báo của tính năng đang tắt
    ftIssue();
    expect(AppNotification::where('type', 'package.sold')->count())->toBe(0);
    Features::save('spa');
    ftIssue();
    expect(AppNotification::where('type', 'package.sold')->count())->toBeGreaterThan(0)
        ->and(app(ModuleRegistry::class)->schedules())->toContain([PackageNotices::class, 'run']);
});

it('POS tắt combo: tìm hàng, hàng vừa bán và hồ sơ khách không có gói; vẫn có dịch vụ', function () {
    ftIssue();
    $lookup = fn (array $q) => collect($this->actingAs($this->cashier)->getJson(route('pos.lookup', $q))->assertOk()->json())->pluck('type')->unique()->values()->all();
    $this->actingAs($this->cashier)->post(route('pos.store'), ftCart([['type' => 'package', 'id' => $this->pkg->id, 'qty' => 1]], ['customer_id' => $this->customer->id, 'sold_by' => $this->cashier->id]))->assertSessionHasNoErrors();
    expect($lookup([]))->toContain('package')->and($lookup(['type' => 'combo']))->toBe(['package']);

    Features::save('retail');
    expect($lookup([]))->toContain('product', 'service')->not->toContain('package')
        ->and($lookup(['q' => 'gội']))->toBe(['service'])
        ->and($lookup(['type' => 'combo']))->toBe([])
        ->and($lookup(['type' => 'package']))->toBe([]);
    $this->actingAs($this->cashier)->getJson(route('pos.customer_profile', $this->customer))->assertOk()->assertJsonPath('packages', []);
});

it('POS tắt combo: không bán được dòng gói, dịch vụ vẫn bán; hóa đơn cũ có gói vẫn xem và in được', function () {
    $this->actingAs($this->cashier)->post(route('pos.store'), ftCart([['type' => 'package', 'id' => $this->pkg->id, 'qty' => 1]], ['customer_id' => $this->customer->id, 'sold_by' => $this->cashier->id]))->assertSessionHasNoErrors();
    $old = Sale::sole();

    Features::save('retail');
    $this->actingAs($this->cashier)->post(route('pos.store'), ftCart([['type' => 'package', 'id' => $this->pkg->id, 'qty' => 1]], ['customer_id' => $this->customer->id]))
        ->assertSessionHasErrors(['lines.0.id' => 'Cửa hàng đang tắt Combo & liệu trình. Hãy bỏ dòng này khỏi đơn.']);
    expect(Sale::count())->toBe(1);
    $this->actingAs($this->cashier)->post(route('pos.store'), ftCart([['type' => 'service', 'id' => $this->svc->id, 'qty' => 1]]))->assertSessionHasNoErrors();
    expect(Sale::count())->toBe(2);

    foreach (['sales.show', 'sales.print'] as $name) {
        $this->actingAs($this->cashier)->get(route($name, $old))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('sale.lines.0.name', 'Combo gội 10 lần'));
    }
});

it('tắt hoa hồng: bán không cần chọn nhân viên, người bán là người đang đăng nhập; bật thì vẫn bắt buộc', function () {
    $lines = [['type' => 'product', 'id' => $this->product->id, 'qty' => 2]];
    $this->actingAs($this->cashier)->post(route('pos.store'), ftCart($lines))->assertSessionHasErrors('sold_by');

    Features::save('custom', ['commission' => false]);
    $this->actingAs($this->cashier)->postJson(route('pos.quote'), ['lines' => $lines])->assertOk()->assertJsonPath('sold_by', $this->cashier->id);
    $this->actingAs($this->cashier)->post(route('pos.store'), ftCart($lines, ['sold_by' => $this->manager->id]))->assertSessionHasNoErrors();
    expect(Sale::sole()->sold_by)->toBe($this->cashier->id);
});

it('tắt hoa hồng: hạ giá dưới định mức cũ vẫn lưu được và định mức cũ giữ nguyên', function () {
    $payload = ['name' => 'Gội đầu', 'service_category_id' => $this->cat->id, 'price' => 3000, 'commission_type' => 'amount', 'commission_value' => 5000, 'is_active' => true];
    $this->actingAs($this->manager)->put(route('services.update', $this->svc), $payload)->assertSessionHasErrors('commission_value');

    Features::save('retail');
    $this->actingAs($this->manager)->put(route('services.update', $this->svc), $payload)->assertSessionHasNoErrors();
    expect((float) $this->svc->refresh()->price)->toBe(3000.0)->and((float) $this->svc->commission_value)->toBe(5000.0);
});

it('lịch hẹn khi tắt combo: vẫn cần dịch vụ, không còn chọn từ gói, lịch cũ dùng gói vẫn sửa được giờ', function () {
    $package = ftIssue();
    $item = ['service_id' => $this->svc->id, 'customer_package_id' => $package->id];
    $date = now()->addDays(2)->toDateString();
    $old = app(AppointmentService::class)->create(['customer_id' => $this->customer->id, 'date' => $date, 'time' => '09:00', 'items' => [$item]], $this->manager->id);

    Features::save('retail');
    $this->actingAs($this->cashier)->getJson(route('appointments.customer_options', $this->customer))->assertOk()->assertJsonPath('packages', []);
    $this->actingAs($this->cashier)->post(route('appointments.store'), ['customer_id' => $this->customer->id, 'date' => $date, 'items' => []])->assertSessionHasErrors('items');
    $this->actingAs($this->cashier)->post(route('appointments.store'), ['customer_id' => $this->customer->id, 'date' => $date, 'items' => [$item]])->assertSessionHasErrors('items');
    $this->actingAs($this->cashier)->post(route('appointments.store'), ['customer_id' => $this->customer->id, 'date' => $date, 'items' => [['service_id' => $this->svc->id]]])->assertSessionHasNoErrors();

    $this->actingAs($this->cashier)->put(route('appointments.update', $old), ['customer_id' => $this->customer->id, 'date' => $date, 'time' => '15:00', 'items' => [$item]])->assertSessionHasNoErrors();
    expect($old->refresh()->timeLabel())->toBe('15:00')
        ->and($old->items()->sole()->customer_package_id)->toBe($package->id)
        ->and($old->items()->sole()->package_name)->toBe('Combo gội 10 lần');

    // Gói không có sẵn trong lịch thì vẫn bị chặn
    $other = ftIssue();
    expect(fn () => app(AppointmentService::class)->update($old->id, ['customer_id' => $this->customer->id, 'date' => $date, 'items' => [['service_id' => $this->svc->id, 'customer_package_id' => $other->id]]]))
        ->toThrow(ValidationException::class);
    expect(Appointment::count())->toBe(2);
});

it('trang Cửa hàng và tổng kết ngày bỏ phần gói, lịch hẹn khi tắt; kỳ cũ có bán gói vẫn hiện nhóm này', function () {
    $mix = fn () => collect(app(StoreOverview::class)->report(Period::make('today', null, null), true)['mix'])->pluck('key')->all();
    $summary = fn () => DailySummary::build(CarbonImmutable::now())[1];
    expect($mix())->toBe(['product', 'service', 'package'])->and($summary())->toContain('Ngày mai: chưa có lịch hẹn');

    Features::save('custom', ['packages' => false, 'appointments' => false]);
    $att = app(StoreOverview::class)->attention($this->admin);
    expect($mix())->toBe(['product', 'service'])
        ->and($summary())->not->toContain('lịch hẹn')
        ->and($att['packages'])->toBeNull()->and($att['appointments'])->toBeNull()->and($att['stock'])->not->toBeNull();
    $this->actingAs($this->admin)->get(route('dashboard'))->assertOk();

    ftIssue();
    $report = app(StoreOverview::class)->report(Period::make('today', null, null), true, true);
    expect(collect($report['mix'])->pluck('amount', 'key')->all())->toMatchArray(['package' => 400000.0])
        ->and($report['package_uses'])->toBe(0)
        ->and($summary())->not->toContain('Gói bán riêng');
});
