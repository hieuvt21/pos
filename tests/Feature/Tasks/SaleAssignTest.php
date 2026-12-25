<?php

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Support\Features;
use App\Modules\Customers\Models\Customer;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Support\TaskNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-28 08:00:00');
    $this->artisan('pos:sync');
    Features::save('retail');
    SalesSettings::put(['assign_staff' => true]);
    foreach (['manager' => 'Hà', 'cashier' => 'Ánh', 'warehouse' => 'An', 'technician' => 'Tuấn'] as $role => $name) {
        $this->{$role} = User::factory()->create(['name' => $name]);
        $this->{$role}->assignRole($role);
    }
    $this->customer = Customer::create(['code' => 'KH-CD', 'name' => 'Chị Lan', 'phone' => '0901234567', 'address' => '12 Lê Lợi, Huế']);
    $this->product = Product::create(['code' => 'CD-1', 'name' => 'Máy lọc nước', 'category_id' => Category::create(['name' => 'Máy', 'is_active' => true])->id,
        'unit_id' => Unit::where('is_default', true)->value('id'), 'track_stock' => false, 'cost_price' => 1000, 'commission_type' => 'percent', 'commission_value' => 10]);
    ProductPrice::create(['product_id' => $this->product->id, 'price_list_id' => PriceList::where('is_default', true)->value('id'), 'price' => 100000, 'min_qty' => null]);
});

/** Thanh toán ở màn Bán hàng; `$staff` null = không gửi phần giao việc. */
function cgPay(User $by, ?array $staff = null, array $task = [], array $over = []): TestResponse
{
    $t = test();

    return $t->actingAs($by)->post(route('pos.store'), $over + [
        'customer_id' => $t->customer->id, 'sold_by' => $by->id,
        'lines' => [['type' => 'product', 'id' => $t->product->id, 'qty' => 1]],
        'payments' => [['method' => 'cash', 'amount' => 100000]],
        'task' => $staff === null ? null : $task + ['staff' => array_map(fn (User $u) => $u->id, $staff), 'title' => 'Lắp đặt', 'date' => '2026-12-29', 'time' => '09:30', 'address' => '5 Hùng Vương', 'note' => 'Gọi trước'],
    ]);
}

it('chọn người thực hiện: thanh toán xong có một việc của hóa đơn, báo người được giao, màn bán báo đã giao cho ai', function () {
    cgPay($this->cashier, [$this->technician, $this->warehouse])->assertSessionHasNoErrors()->assertRedirect(route('pos.index'));

    $sale = Sale::sole();
    $task = Task::with('staff')->sole();
    expect($task->only(['title', 'status', 'time', 'customer_name', 'customer_phone', 'address', 'note', 'sale_id', 'created_by']))->toBe([
        'title' => 'Lắp đặt', 'status' => Task::PENDING, 'time' => '09:30:00', 'customer_name' => 'Chị Lan', 'customer_phone' => '0901234567',
        'address' => '5 Hùng Vương', 'note' => 'Gọi trước', 'sale_id' => $sale->id, 'created_by' => $this->cashier->id,
    ])->and($task->date->toDateString())->toBe('2026-12-29')->and($task->customer_id)->toBe($this->customer->id)
        ->and($task->staff->pluck('user_name')->sort()->values()->all())->toBe(['An', 'Tuấn'])
        ->and(session('last_sale')['task'])->toMatchArray(['id' => $task->id, 'code' => $task->code])
        ->and(AppNotification::where('type', TaskNotices::STAFF)->pluck('user_id')->sort()->values()->all())->toBe(collect([$this->technician->id, $this->warehouse->id])->sort()->values()->all());
});

it('hoa hồng và người bán không đổi khi có người thực hiện', function () {
    cgPay($this->cashier, [$this->technician]);
    cgPay($this->cashier);
    [$a, $b] = Sale::with('lines')->orderBy('id')->get()->all();
    expect($a->sold_by)->toBe($this->cashier->id)->and($a->lines[0]->staff_id)->toBe($b->lines[0]->staff_id)
        ->and($a->lines[0]->commission_amount)->toBe($b->lines[0]->commission_amount);
});

it('để trống người thực hiện thì chỉ có hóa đơn', function (?array $task) {
    cgPay($this->cashier, null, [], ['task' => $task])->assertSessionHasNoErrors();
    expect(Sale::count())->toBe(1)->and(Task::count())->toBe(0)->and(session('last_sale')['task'])->toBeNull();
})->with([[null], [['staff' => [], 'title' => 'Lắp đặt', 'date' => '2026-12-29']]]);

it('gửi trùng: vẫn một hóa đơn, một việc, báo lại đúng việc đó', function () {
    cgPay($this->cashier, [$this->technician], [], ['idempotency_key' => 'k1']);
    $first = session('last_sale')['task'];
    cgPay($this->cashier, [$this->technician], [], ['idempotency_key' => 'k1'])->assertSessionHasNoErrors();
    expect(Sale::count())->toBe(1)->and(Task::count())->toBe(1)->and(session('last_sale')['task'])->toBe($first)
        ->and(AppNotification::where('type', TaskNotices::STAFF)->count())->toBe(1);
});

it('dữ liệu giao việc sai thì không lập hóa đơn, lỗi nói rõ ở đâu', function (array $task, string $key) {
    cgPay($this->cashier, [$this->technician], $task)->assertSessionHasErrors($key);
    expect(Sale::count())->toBe(0)->and(Task::count())->toBe(0);
})->with([
    'thiếu việc' => [['title' => ''], 'task.title'],
    'ngày đã qua' => [['date' => '2026-12-27'], 'task.date'],
    'ngày quá xa' => [['date' => '2030-01-01'], 'task.date'],
    'giờ sai' => [['time' => '25:00'], 'task.time'],
    'người không tồn tại' => [['staff' => [999999]], 'task.staff'],
    'quá nhiều người' => [['staff' => range(1, 21)], 'task.staff'],
    'địa chỉ quá dài' => [['address' => str_repeat('a', 256)], 'task.address'],
]);

it('tạo việc hỏng giữa chừng thì hóa đơn cũng không được lưu', function () {
    Task::creating(fn () => throw new RuntimeException('hỏng'));
    expect(fn () => $this->withoutExceptionHandling() && cgPay($this->cashier, [$this->technician]))->toThrow(RuntimeException::class);
    expect(Sale::count())->toBe(0)->and(DB::table('sale_payments')->count())->toBe(0)->and(AppNotification::count())->toBe(0);
});

it('người không có quyền giao việc: không thấy ô, tự gửi lên cũng bị chặn', function () {
    $this->cashier->roles->first()->revokePermissionTo('tasks.assign');
    $cashier = $this->cashier->fresh();
    $this->actingAs($cashier)->get(route('pos.index'))->assertInertia(fn (Assert $p) => $p->where('performers', null)->where('settings.assign_staff', true));
    cgPay($cashier, [$this->technician])->assertSessionHasErrors('task.staff');
    expect(Sale::count())->toBe(0);
    cgPay($cashier)->assertSessionHasNoErrors(); // vẫn bán bình thường
    expect(Sale::count())->toBe(1);
});

it('tắt nút (mặc định): không có ô, gửi lên bị chặn; tắt cả Hoa hồng thì người bán là người đang đăng nhập', function () {
    SalesSettings::put(['assign_staff' => false]);
    Features::save('custom', ['tasks' => true, 'commission' => false]);
    $this->actingAs($this->cashier)->get(route('pos.index'))->assertInertia(fn (Assert $p) => $p->where('performers', null)->where('settings.assign_staff', false));
    cgPay($this->cashier, [$this->technician])->assertSessionHasErrors('task.staff');
    cgPay($this->cashier, null, [], ['sold_by' => $this->manager->id])->assertSessionHasNoErrors();
    expect(Sale::sole()->sold_by)->toBe($this->cashier->id);
});

it('bật nút mà tắt Hoa hồng: vẫn chọn được nhân viên bán, chọn sai bị chặn', function () {
    Features::save('custom', ['tasks' => true, 'commission' => false]);
    cgPay($this->cashier, null, [], ['sold_by' => $this->manager->id])->assertSessionHasNoErrors();
    expect(Sale::sole()->sold_by)->toBe($this->manager->id);
    cgPay($this->cashier, null, [], ['sold_by' => 999999])->assertSessionHasErrors('sold_by');
    cgPay($this->cashier, null, [], ['sold_by' => null])->assertSessionHasErrors('sold_by');
});

it('danh sách người thực hiện: Kỹ thuật đứng đầu, kể cả vai trò Kỹ thuật tự tạo; hộp Giao việc cũng vậy', function () {
    $own = User::factory()->create(['name' => 'Zung']);
    $own->assignRole(Role::create(['name' => 'Kỹ Thuật', 'guard_name' => 'web'])->givePermissionTo('tasks.work'));

    $this->actingAs($this->cashier)->get(route('pos.index'))->assertInertia(fn (Assert $p) => $p
        ->where('performers.staff.0.name', 'Tuấn')->where('performers.staff.1.name', 'Zung')->where('performers.staff.1.technician', true)
        ->where('performers.staff.2.technician', false)->where('performers.titles.0', 'Lắp đặt')->where('performers.max_staff', 20));
    expect(array_slice(array_column($this->getJson(route('tasks.form'))->assertOk()->json('staff'), 'name'), 0, 2))->toBe(['Tuấn', 'Zung']);
});

it('Cài đặt bán hàng: khóa nút khi tắt Giao việc, bật lại Giao việc thì lựa chọn cũ còn nguyên', function () {
    $form = ['default_tab' => 'all', 'show_out_of_stock' => true, 'layout' => 'cards', 'sort' => 'name', 'payment_method' => 'cash', 'auto_print' => false, 'beep' => true, 'edit_price' => false, 'default_gender' => 'none'];
    $this->actingAs($this->manager)->get(route('sales-settings.edit'))->assertInertia(fn (Assert $p) => $p->where('canAssignStaff', true)->where('settings.assign_staff', true));

    Features::save('custom', ['tasks' => false, 'commission' => true]);
    $this->get(route('sales-settings.edit'))->assertInertia(fn (Assert $p) => $p->where('canAssignStaff', false)->where('settings.assign_staff', false));
    $this->put(route('sales-settings.update'), $form + ['assign_staff' => false])->assertSessionHasNoErrors(); // lưu cài đặt khác khi nút đang khóa
    $this->actingAs($this->cashier)->get(route('pos.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('performers', null));

    Features::save('retail');
    expect(SalesSettings::get()['assign_staff'])->toBeTrue();
    $this->actingAs($this->manager)->put(route('sales-settings.update'), $form + ['assign_staff' => false])->assertSessionHasNoErrors();
    expect(SalesSettings::get()['assign_staff'])->toBeFalse();
});
