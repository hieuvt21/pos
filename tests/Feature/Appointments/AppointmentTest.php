<?php

use App\Models\User;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Appointments\Support\AppointmentCounter;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Customers\Models\Customer;
use App\Modules\Packages\Services\PackageService;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServicePackage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->manager = lhUser('manager');
    $this->cashier = lhUser('cashier');
    $this->customer = Customer::create(['code' => 'KH-L1', 'name' => 'Lan', 'phone' => '0901234567']);
    $this->other = Customer::create(['code' => 'KH-L2', 'name' => 'Mai', 'phone' => '0907654321']);
    $this->cat = ServiceCategory::create(['name' => 'Spa', 'is_active' => true]);
    $this->svc = Service::create(['code' => 'DV-L1', 'name' => 'Gội đầu', 'price' => 50000, 'commission_type' => 'amount', 'commission_value' => 0, 'is_active' => true, 'service_category_id' => $this->cat->id]);
    $this->svc2 = Service::create(['code' => 'DV-L2', 'name' => 'Matxa', 'price' => 200000, 'commission_type' => 'amount', 'commission_value' => 0, 'is_active' => true, 'service_category_id' => $this->cat->id]);
});

function lhUser(?string $role): User
{
    $u = User::factory()->create();
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

/** Bán một combo 3 lần gội cho khách (qua route quản lý mẫu gói để dữ liệu giống thật). */
function lhPackage(int $customerId, array $over = []): int
{
    static $n = 0;
    $n++;
    $t = test();
    $t->actingAs($t->manager)->post(route('service_packages.store'), array_merge([
        'type' => 'combo', 'name' => 'Combo gội '.$n, 'service_category_id' => $t->cat->id, 'price' => 120000,
        'validity_days' => null, 'warranty_days' => null, 'remind_after_days' => 10,
        'sale_commission_type' => 'amount', 'sale_commission_value' => 0,
        'usage_commission_mode' => 'per_item', 'usage_commission_type' => 'amount', 'usage_commission_value' => 0,
        'note' => null, 'is_active' => true,
        'items' => [['service_id' => $t->svc->id, 'quantity' => 3, 'commission_type' => 'amount', 'commission_value' => 0]],
    ], $over))->assertSessionHasNoErrors();
    $tpl = ServicePackage::latest('id')->firstOrFail();

    return app(PackageService::class)->issue([
        'customer_id' => $customerId, 'service_package_id' => $tpl->id, 'sold_by' => $t->manager->id,
        'created_by' => $t->manager->id, 'payment_method' => 'cash',
    ])->id;
}

function lhBook(array $over = []): Appointment
{
    $t = test();

    return app(AppointmentService::class)->create($over + [
        'customer_id' => $t->customer->id,
        'date' => now()->addDays(2)->toDateString(),
        'time' => '09:30',
        'items' => [['service_id' => $t->svc->id]],
    ], $t->manager->id);
}

it('đặt lịch qua route: mã LH, chụp tên dịch vụ, về đúng ngày trên trang Lịch hẹn', function () {
    $date = now()->addDays(3)->toDateString();

    $this->actingAs($this->cashier)->post(route('appointments.store'), [
        'customer_id' => $this->customer->id, 'date' => $date, 'time' => '14:00', 'note' => 'Khách quen',
        'items' => [['service_id' => $this->svc->id], ['service_id' => $this->svc2->id]],
        'source' => 'staff', 'redirect' => 'index',
    ])->assertSessionHasNoErrors()->assertRedirect(route('appointments.index', ['date' => $date]));

    $a = Appointment::with('items')->firstOrFail();
    expect($a->code)->toStartWith('LH-')
        ->and($a->date->toDateString())->toBe($date)
        ->and($a->timeLabel())->toBe('14:00')
        ->and($a->status)->toBe('booked')
        ->and($a->created_by)->toBe($this->cashier->id)
        ->and($a->items->pluck('service_name')->all())->toBe(['Gội đầu', 'Matxa']);
});

it('không đặt được ngày quá khứ, thiếu dịch vụ hoặc dịch vụ ngừng bán', function () {
    expect(fn () => lhBook(['date' => now()->subDay()->toDateString()]))->toThrow(ValidationException::class);
    expect(fn () => lhBook(['items' => []]))->toThrow(ValidationException::class);

    $this->svc2->update(['is_active' => false]);
    expect(fn () => lhBook(['items' => [['service_id' => $this->svc2->id]]]))->toThrow(ValidationException::class);

    // Hôm nay và không hẹn giờ thì được
    $a = lhBook(['date' => now()->toDateString(), 'time' => null]);
    expect($a->timeLabel())->toBeNull();
});

it('chọn dịch vụ từ gói: đúng gói của khách và còn buổi, chụp tên gói', function () {
    $packageId = lhPackage($this->customer->id);
    $otherPackage = lhPackage($this->other->id);

    $a = lhBook(['items' => [['service_id' => $this->svc->id, 'customer_package_id' => $packageId]]]);
    expect($a->items[0]->customer_package_id)->toBe($packageId)
        ->and($a->items[0]->package_name)->toStartWith('Combo gội');

    // Gói của khách khác
    expect(fn () => lhBook(['items' => [['service_id' => $this->svc->id, 'customer_package_id' => $otherPackage]]]))->toThrow(ValidationException::class);
    // Dịch vụ không có trong gói
    expect(fn () => lhBook(['items' => [['service_id' => $this->svc2->id, 'customer_package_id' => $packageId]]]))->toThrow(ValidationException::class);

    // Dùng hết buổi thì không chọn được nữa
    $item = app(PackageService::class)->forCustomer($this->customer->id)[0]['items'][0];
    app(PackageService::class)->consume($packageId, $item['id'], $this->manager->id, 3, $this->manager->id);
    expect(fn () => lhBook(['items' => [['service_id' => $this->svc->id, 'customer_package_id' => $packageId]]]))->toThrow(ValidationException::class);
});

it('gói của khách có thời gian nhắc lại lấy từ mẫu combo / liệu trình', function () {
    lhPackage($this->customer->id);

    $options = app(AppointmentService::class)->packageOptions($this->customer->id);
    expect($options)->toHaveCount(1)
        ->and($options[0]['remind'])->toBe(['qty' => 10, 'unit' => 'day'])
        ->and($options[0]['items'][0]['service_id'])->toBe($this->svc->id)
        ->and(app(PackageService::class)->forCustomer($this->customer->id)[0]['remind'])->toBe(['qty' => 10, 'unit' => 'day']);

    $this->actingAs($this->manager)->getJson(route('appointments.customer_options', $this->customer->id))
        ->assertOk()->assertJsonPath('packages.0.remind.qty', 10)->assertJsonPath('packages.0.remind.unit', 'day')->assertJsonPath('upcoming', []);
});

it('nhắc lại theo tháng: mẫu lưu số tháng, gói của khách nhận { qty, unit: month }', function () {
    lhPackage($this->customer->id, ['remind_after_days' => null, 'remind_after_months' => 1]);

    $tpl = ServicePackage::latest('id')->first();
    expect($tpl->remind_after_months)->toBe(1)->and($tpl->remind_after_days)->toBeNull()
        ->and(app(AppointmentService::class)->packageOptions($this->customer->id)[0]['remind'])->toBe(['qty' => 1, 'unit' => 'month']);

    // Mẫu không đặt nhắc lại thì không có gợi ý
    lhPackage($this->other->id, ['remind_after_days' => null]);
    expect(app(PackageService::class)->forCustomer($this->other->id)[0]['remind'])->toBeNull();
});

it('mẫu gói: nhắc lại tối đa 365 ngày hoặc 12 tháng, không nhận cả tháng lẫn ngày', function () {
    $base = [
        'type' => 'combo', 'name' => 'Combo sai', 'service_category_id' => $this->cat->id, 'price' => 100000,
        'sale_commission_type' => 'amount', 'sale_commission_value' => 0,
        'usage_commission_mode' => 'per_item', 'usage_commission_type' => 'amount', 'usage_commission_value' => 0,
        'is_active' => true,
        'items' => [['service_id' => $this->svc->id, 'quantity' => 3, 'commission_type' => 'amount', 'commission_value' => 0]],
    ];
    $this->actingAs($this->manager)->post(route('service_packages.store'), $base + ['remind_after_days' => 400])->assertSessionHasErrors('remind_after_days');
    $this->actingAs($this->manager)->post(route('service_packages.store'), $base + ['remind_after_months' => 13])->assertSessionHasErrors('remind_after_months');
    $this->actingAs($this->manager)->post(route('service_packages.store'), $base + ['remind_after_months' => 1, 'remind_after_days' => 7])
        ->assertSessionHasErrors(['remind_after_months' => 'Chỉ chọn nhắc lại theo tháng hoặc theo ngày, không chọn cả hai.']);
});

it('đã đến, hủy (bắt buộc lý do), mở lại; lịch đã đến không sửa được', function () {
    $a = lhBook();

    $this->actingAs($this->cashier)->post(route('appointments.arrive', $a))->assertSessionHas('success');
    expect($a->fresh()->status)->toBe('arrived')->and($a->fresh()->arrived_by)->toBe($this->cashier->id);

    // Đã đến thì không sửa được
    $this->actingAs($this->cashier)->put(route('appointments.update', $a), [
        'customer_id' => $this->customer->id, 'date' => $a->date->toDateString(), 'items' => [['service_id' => $this->svc->id]],
    ])->assertSessionHasErrors('date');

    $this->actingAs($this->cashier)->post(route('appointments.reopen', $a))->assertSessionHas('success');
    expect($a->fresh()->status)->toBe('booked')->and($a->fresh()->arrived_at)->toBeNull();

    $this->actingAs($this->cashier)->post(route('appointments.cancel', $a), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->cashier)->post(route('appointments.cancel', $a), ['reason' => 'Khách bận'])->assertSessionHas('success');
    expect($a->fresh()->status)->toBe('cancelled')->and($a->fresh()->cancel_reason)->toBe('Khách bận');

    // Đã hủy thì không bấm "Đã đến" được
    $this->actingAs($this->cashier)->post(route('appointments.arrive', $a))->assertSessionHas('error');
});

it('sửa lịch: đổi ngày giờ, dịch vụ; ngày cũ đã qua thì giữ được nhưng không đổi sang ngày quá khứ khác', function () {
    $a = lhBook();
    $newDate = now()->addDays(5)->toDateString();

    $this->actingAs($this->manager)->put(route('appointments.update', $a), [
        'customer_id' => $this->customer->id, 'date' => $newDate, 'time' => null, 'note' => 'Đổi lịch',
        'items' => [['service_id' => $this->svc2->id]],
    ])->assertSessionHasNoErrors();

    $a->refresh()->load('items');
    expect($a->date->toDateString())->toBe($newDate)->and($a->time)->toBeNull()
        ->and($a->items->pluck('service_name')->all())->toBe(['Matxa'])->and($a->note)->toBe('Đổi lịch');

    // Lịch đã qua (lỡ hẹn): giữ nguyên ngày thì sửa ghi chú được
    $this->travel(10)->days();
    expect(app(AppointmentService::class)->forDate(now()->subDays(5))[0]['status'])->toBe('missed');
    $this->actingAs($this->manager)->put(route('appointments.update', $a), [
        'customer_id' => $this->customer->id, 'date' => $newDate, 'items' => [['service_id' => $this->svc2->id]], 'note' => 'Gọi lại',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->put(route('appointments.update', $a), [
        'customer_id' => $this->customer->id, 'date' => now()->subDay()->toDateString(), 'items' => [['service_id' => $this->svc2->id]],
    ])->assertSessionHasErrors('date');
});

it('trang Lịch hẹn: mặc định hôm nay, đếm theo tháng không tính lịch hủy', function () {
    $today = now()->toDateString();
    lhBook(['date' => $today, 'time' => '10:00']);
    lhBook(['date' => $today, 'time' => null]);
    $cancelled = lhBook(['date' => $today, 'time' => '08:00']);
    app(AppointmentService::class)->cancel($cancelled->id, 'Bận', $this->manager->id);

    $this->actingAs($this->cashier)->get(route('appointments.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Appointments/Index', false)
            ->where('date', $today)
            ->has('appointments', 3)
            ->where('appointments.0.time', '08:00')
            ->where('appointments.2.time', null) // chưa hẹn giờ xếp cuối
            ->where("monthCounts.{$today}", 2)
            ->has('services', 2)
            ->where('appointments.1.customer.phone', '0901234567'));

    expect(AppointmentCounter::today())->toBe(2);
});

it('quyền: không có quyền thì không xem, không đặt được', function () {
    $nobody = lhUser(null);
    $this->actingAs($nobody)->get(route('appointments.index'))->assertForbidden();
    $this->actingAs($nobody)->post(route('appointments.store'), [])->assertForbidden();
});

it('thêm nhanh khách trong form đặt lịch: bắt buộc SĐT 10 số, không trùng', function () {
    $this->actingAs($this->manager)->postJson(route('appointments.customers.store'), ['name' => 'Hoa', 'phone' => '0912.345.678'])
        ->assertCreated()->assertJsonPath('name', 'Hoa')->assertJsonPath('phone', '0912345678');
    expect(Customer::where('phone', '0912345678')->value('code'))->toStartWith('KH');

    $this->actingAs($this->manager)->postJson(route('appointments.customers.store'), ['name' => 'Hoa 2', 'phone' => '0912345678'])
        ->assertStatus(422)->assertJsonValidationErrors('phone');
    $this->actingAs($this->manager)->postJson(route('appointments.customers.store'), ['name' => 'Không số', 'phone' => ''])
        ->assertStatus(422)->assertJsonValidationErrors('phone');
});

it('lịch sắp tới của khách để cảnh báo trùng, bỏ qua lịch đang sửa', function () {
    $a = lhBook();
    $b = lhBook(['date' => now()->addDays(4)->toDateString()]);

    $upcoming = app(AppointmentService::class)->upcomingForCustomer($this->customer->id, $a->id);
    expect(collect($upcoming)->pluck('id')->all())->toBe([$b->id]);
});

it('nút tắt trên thanh trên: POS, Gói của khách, Lịch hẹn (kèm số lịch hôm nay), Chấm công theo quyền', function () {
    lhBook(['date' => now()->toDateString()]);

    $shortcuts = collect(app(ModuleRegistry::class)->shortcuts($this->cashier));
    expect($shortcuts->pluck('route')->all())->toBe(['pos.index', 'customer_packages.index', 'appointments.index', 'attendance.index'])
        ->and($shortcuts->firstWhere('route', 'appointments.index')['badge'])->toBe(1)
        ->and($shortcuts->firstWhere('route', 'pos.index')['dark'])->toBeTrue();

    expect(app(ModuleRegistry::class)->shortcuts(lhUser(null)))->toBe([]);
});

it('menu: Lịch hẹn nằm ngay sau Gói của khách trong nhóm Dịch vụ', function () {
    $items = collect(app(ModuleRegistry::class)->navigation($this->cashier))->firstWhere('label', 'Dịch vụ')['items'];

    expect(array_slice(array_column($items, 'route'), 0, 2))->toBe(['customer_packages.index', 'appointments.index']);
});

it('lịch dùng gói phải hẹn trong hạn gói: ngày sau ngày hết hạn bị chặn khi đặt và khi sửa', function () {
    $this->travelTo(Carbon::parse('2026-12-16 10:00:00'));
    $pkgId = lhPackage($this->customer->id, ['validity_months' => 1]); // dùng được đến hết 16/01/2027
    $items = [['service_id' => $this->svc->id, 'customer_package_id' => $pkgId]];
    $svc = app(AppointmentService::class);

    expect($svc->packageOptions($this->customer->id)[0]['expires_on'])->toBe('2027-01-16')
        ->and(fn () => lhBook(['date' => '2027-01-17', 'items' => $items]))->toThrow(ValidationException::class, 'hết hạn ngày 16/01/2027');

    $a = lhBook(['date' => '2027-01-16', 'items' => $items]); // đúng ngày cuối vẫn được
    expect($a->items)->toHaveCount(1);
    expect(fn () => $svc->update($a->id, ['customer_id' => $this->customer->id, 'date' => '2027-01-20', 'time' => null, 'note' => null, 'items' => $items]))
        ->toThrow(ValidationException::class);

    // dịch vụ lẻ không bị ảnh hưởng bởi hạn gói
    expect(lhBook(['date' => '2027-01-20'])->exists)->toBeTrue();

    // qua route: lỗi hiện ở ô Ngày hẹn
    $this->actingAs($this->cashier)->post(route('appointments.store'), [
        'customer_id' => $this->customer->id, 'date' => '2027-02-01', 'items' => $items, 'source' => 'staff', 'redirect' => 'index',
    ])->assertSessionHasErrors('date');
});
