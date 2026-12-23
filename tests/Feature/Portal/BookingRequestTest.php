<?php

use App\Models\User;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerLogin;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Portal\Models\BookingRequest;
use App\Modules\Portal\Services\BookingRequestService;
use App\Modules\Portal\Support\BookingRequestCounter;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServicePackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->artisan('pos:sync')->assertSuccessful();
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['must_change_password' => false])->save();
    $this->manager = User::factory()->create();
    $this->manager->assignRole('manager');
    $this->cat = ServiceCategory::create(['name' => 'Spa', 'is_active' => true]);
    $this->svc = Service::create(['code' => 'DV-B1', 'name' => 'Gội đầu', 'price' => 50000, 'commission_type' => 'amount', 'commission_value' => 0, 'is_active' => true, 'service_category_id' => $this->cat->id]);
    $this->svc2 = Service::create(['code' => 'DV-B2', 'name' => 'Matxa', 'price' => 200000, 'commission_type' => 'amount', 'commission_value' => 0, 'is_active' => true, 'service_category_id' => $this->cat->id]);
    $this->lan = brCustomer('Lan', '0901234567');
    $this->mai = brCustomer('Mai', '0907654321');
    $this->date = now()->addDays(3)->toDateString();
});

function brCustomer(string $name, string $phone): Customer
{
    static $n = 0;
    $n++;
    $c = Customer::create(['code' => 'KH-B'.$n, 'name' => $name, 'phone' => $phone]);
    app(CustomerLogin::class)->enable($c);
    $c->forceFill(['password' => 'mat-khau-1', 'must_change_password' => false, 'temp_password_expires_at' => null, 'login_stamp' => null])->save();

    return $c;
}

function brPackage(Customer $c, ?int $days = null): int
{
    $t = test();
    $t->actingAs($t->manager, 'web')->post(route('service_packages.store'), [
        'type' => 'combo', 'name' => 'Combo gội '.uniqid(), 'service_category_id' => $t->cat->id, 'price' => 120000,
        'validity_days' => $days, 'warranty_days' => null, 'remind_after_days' => null,
        'sale_commission_type' => 'amount', 'sale_commission_value' => 0,
        'usage_commission_mode' => 'per_item', 'usage_commission_type' => 'amount', 'usage_commission_value' => 0,
        'note' => null, 'is_active' => true,
        'items' => [['service_id' => $t->svc->id, 'quantity' => 3, 'commission_type' => 'amount', 'commission_value' => 0]],
    ])->assertSessionHasNoErrors();

    return app(PackageService::class)->issue([
        'customer_id' => $c->id, 'service_package_id' => ServicePackage::latest('id')->first()->id, 'sold_by' => $t->manager->id,
        'created_by' => $t->manager->id, 'payment_method' => 'cash',
    ])->id;
}

/** Khách gửi yêu cầu qua trang của mình. */
function brSend(Customer $c, array $data)
{
    return test()->actingAs($c, 'customer')->post(route('portal.bookings.store'), $data + ['date' => test()->date]);
}

function brStaff(User $u)
{
    return test()->actingAs($u, 'web')->from(route('booking_requests.index'));
}

it('khách gửi yêu cầu từ gói của mình hoặc chỉ ghi chú; quản trị viên nhận thông báo và thấy số chờ duyệt', function () {
    $pkg = brPackage($this->lan);
    brSend($this->lan, ['time' => '09:30', 'items' => [['service_id' => $this->svc->id, 'customer_package_id' => $pkg]]])
        ->assertSessionHasNoErrors()->assertRedirect(route('portal.bookings'));
    brSend($this->lan, ['note' => 'Em muốn làm nail'])->assertSessionHasNoErrors();

    $b = BookingRequest::with('items')->orderBy('id')->first();
    expect($b->status)->toBe('pending')->and($b->timeLabel())->toBe('09:30')->and($b->items[0]->service_name)->toBe('Gội đầu')
        ->and($b->items[0]->package_name)->toStartWith('Combo gội')
        ->and(Appointment::count())->toBe(0)
        ->and(BookingRequestCounter::pending())->toBe(2);

    // Mặc định chỉ quản trị viên nhận
    $rows = DB::table('app_notifications')->where('type', 'booking_request')->get();
    expect($rows->pluck('user_id')->unique()->values()->all())->toBe([$this->admin->id])->and($rows)->toHaveCount(2)
        ->and($rows[0]->title)->toContain('Lan');

    $this->get(route('portal.bookings'))->assertInertia(fn (Assert $p) => $p->component('Portal/Bookings', false)
        ->has('requests', 2)->has('packages', 1)->where('requests.0.note', 'Em muốn làm nail'));
    $nav = collect(app(ModuleRegistry::class)->navigation($this->admin))->flatMap(fn ($g) => $g['items'])->firstWhere('route', 'booking_requests.index');
    expect($nav['badge'])->toBe(2);
});

it('yêu cầu sai: không dịch vụ không ghi chú, gói của người khác, dịch vụ lẻ, ngày giờ đã qua, sau hạn gói, quá xa', function () {
    $other = brPackage($this->mai);
    $short = brPackage($this->lan, 2);

    brSend($this->lan, [])->assertSessionHasErrors('items');
    brSend($this->lan, ['note' => '   '])->assertSessionHasErrors('items');
    brSend($this->lan, ['items' => [['service_id' => $this->svc->id, 'customer_package_id' => $other]]])->assertSessionHasErrors('items');
    brSend($this->lan, ['items' => [['service_id' => $this->svc2->id]]])->assertSessionHasErrors('items.0.customer_package_id');
    brSend($this->lan, ['items' => [['service_id' => $this->svc2->id, 'customer_package_id' => 0]]])->assertSessionHasErrors('items.0.customer_package_id');
    brSend($this->lan, ['items' => [['service_id' => $this->svc->id, 'customer_package_id' => $short]], 'date' => now()->addDays(5)->toDateString()])->assertSessionHasErrors('date');
    brSend($this->lan, ['note' => 'x', 'date' => now()->subDay()->toDateString()])->assertSessionHasErrors('date');
    brSend($this->lan, ['note' => 'x', 'date' => now()->addDays(BookingRequestService::MAX_DAYS_AHEAD + 1)->toDateString()])->assertSessionHasErrors('date');
    $this->travelTo(now()->setTime(15, 0));
    brSend($this->lan, ['note' => 'x', 'date' => now()->toDateString(), 'time' => '14:00'])->assertSessionHasErrors('time');
    expect(BookingRequest::count())->toBe(0);

    brSend($this->lan, ['note' => 'x', 'date' => now()->toDateString(), 'time' => '16:00'])->assertSessionHasNoErrors();
});

it('mỗi khách tối đa 5 yêu cầu chờ duyệt, rút bớt thì gửi tiếp được', function () {
    foreach (range(1, BookingRequestService::MAX_PENDING) as $i) {
        brSend($this->lan, ['note' => "Lần {$i}"])->assertSessionHasNoErrors();
    }
    brSend($this->lan, ['note' => 'Lần nữa'])->assertSessionHasErrors('items');
    brSend($this->mai, ['note' => 'Khách khác'])->assertSessionHasNoErrors();

    $id = BookingRequest::where('customer_id', $this->lan->id)->value('id');
    // Khách khác không rút được yêu cầu của mình
    $this->actingAs($this->mai, 'customer')->post(route('portal.bookings.cancel', $id))->assertNotFound();
    $this->actingAs($this->lan, 'customer')->post(route('portal.bookings.cancel', $id))->assertSessionHas('success');
    expect(BookingRequest::find($id)->status)->toBe('cancelled');
    brSend($this->lan, ['note' => 'Lần nữa'])->assertSessionHasNoErrors();
});

it('duyệt: chỉnh ngày giờ, dịch vụ rồi thành lịch hẹn nguồn portal; khách thấy ngày giờ cửa hàng chốt', function () {
    $pkg = brPackage($this->lan);
    brSend($this->lan, ['time' => '09:30', 'note' => 'Em đến sớm', 'items' => [['service_id' => $this->svc->id, 'customer_package_id' => $pkg]]]);
    $id = BookingRequest::value('id');
    $day = now()->addDays(4)->toDateString();

    brStaff($this->admin)->get(route('booking_requests.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('BookingRequests/Index', false)
        ->has('pending', 1)->where('pending.0.customer.name', 'Lan')->has('services', 2)->has('handled', 0));
    $this->getJson(route('booking_requests.options', $id))->assertOk()->assertJsonPath('packages.0.id', $pkg)->assertJsonPath('upcoming', []);

    brStaff($this->admin)->post(route('booking_requests.approve', $id), [
        'date' => $day, 'time' => '10:00', 'note' => 'Phòng 2, ghi chú nội bộ',
        'items' => [['service_id' => $this->svc->id, 'customer_package_id' => $pkg], ['service_id' => $this->svc2->id, 'customer_package_id' => null]],
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    $a = Appointment::with('items')->firstOrFail();
    expect($a->source)->toBe('portal')->and($a->customer_id)->toBe($this->lan->id)->and($a->date->toDateString())->toBe($day)
        ->and($a->timeLabel())->toBe('10:00')->and($a->items)->toHaveCount(2)->and($a->created_by)->toBe($this->admin->id)
        ->and(BookingRequest::find($id)->status)->toBe('approved')->and(BookingRequest::find($id)->appointment_id)->toBe($a->id)
        ->and(BookingRequestCounter::pending())->toBe(0);

    // Bấm duyệt lần nữa: không tạo lịch thứ hai
    brStaff($this->admin)->post(route('booking_requests.approve', $id), ['date' => $day, 'items' => [['service_id' => $this->svc2->id]]])->assertSessionHasErrors('booking');
    expect(Appointment::count())->toBe(1);

    $res = $this->actingAs($this->lan, 'customer')->get(route('portal.bookings'))->assertInertia(fn (Assert $p) => $p
        ->where('requests.0.status', 'approved')->where('requests.0.appointment.date', $day)->where('requests.0.appointment.time', '10:00')
        ->has('appointments', 1)->where('appointments.0.services', 'Gội đầu, Matxa'));
    expect(json_encode($res->viewData('page')['props'], JSON_UNESCAPED_UNICODE))->not->toContain('nội bộ');
});

it('yêu cầu chỉ có ghi chú thì phải chọn dịch vụ mới duyệt được; lỗi thì yêu cầu vẫn chờ', function () {
    brSend($this->lan, ['note' => 'Em muốn làm nail']);
    $id = BookingRequest::value('id');

    brStaff($this->admin)->post(route('booking_requests.approve', $id), ['date' => $this->date, 'items' => []])->assertSessionHasErrors('items');
    brStaff($this->admin)->post(route('booking_requests.approve', $id), ['date' => now()->subDay()->toDateString(), 'items' => [['service_id' => $this->svc2->id]]])->assertSessionHasErrors('date');
    expect(BookingRequest::find($id)->status)->toBe('pending')->and(Appointment::count())->toBe(0);
});

it('từ chối phải có lý do, khách đọc được lý do', function () {
    brSend($this->lan, ['note' => 'Em muốn làm nail']);
    $id = BookingRequest::value('id');

    brStaff($this->admin)->post(route('booking_requests.reject', $id), ['reason' => ''])->assertSessionHasErrors('reason');
    brStaff($this->admin)->post(route('booking_requests.reject', $id), ['reason' => 'Hôm đó tiệm nghỉ'])->assertSessionHas('success');
    brStaff($this->admin)->post(route('booking_requests.approve', $id), ['date' => $this->date, 'items' => [['service_id' => $this->svc2->id]]])->assertSessionHasErrors('booking');

    $this->actingAs($this->lan, 'customer')->get(route('portal.bookings'))
        ->assertInertia(fn (Assert $p) => $p->where('requests.0.status', 'rejected')->where('requests.0.reject_reason', 'Hôm đó tiệm nghỉ'));
    $this->post(route('portal.bookings.cancel', $id))->assertSessionHas('error');
});

it('mặc định chỉ quản trị viên duyệt; tắt Lịch hẹn thì trang duyệt cũng tắt', function () {
    brSend($this->lan, ['note' => 'Em muốn làm nail']);
    $id = BookingRequest::value('id');
    brStaff($this->manager)->get(route('booking_requests.index'))->assertForbidden();
    brStaff($this->manager)->post(route('booking_requests.reject', $id), ['reason' => 'x'])->assertForbidden();

    $this->manager->givePermissionTo('booking_requests.manage');
    brStaff($this->manager)->get(route('booking_requests.index'))->assertOk();

    Features::save('custom', ['appointments' => false]);
    brStaff($this->admin)->get(route('booking_requests.index'))->assertRedirect(route('dashboard'));
});
