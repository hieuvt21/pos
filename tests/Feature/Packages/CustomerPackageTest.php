<?php

use App\Models\User;
use App\Modules\Core\Support\DocumentNumber;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Core\Support\Validity;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Packages\Models\CustomerPackage;
use App\Modules\Packages\Models\CustomerPackageUse;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Packages\Support\PackageAlerts;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServicePackage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->manager = gkUser('manager');
    $this->cashier = gkUser('cashier');
    $this->staff = gkUser(null);
    $this->customer = Customer::create(['code' => 'KH-G1', 'name' => 'Lan', 'phone' => '0901234567']);
    $cat = ServiceCategory::create(['name' => 'Spa', 'is_active' => true]);
    $this->svc = Service::create(['code' => 'DV-G1', 'name' => 'Gội đầu', 'price' => 50000, 'commission_type' => 'amount', 'commission_value' => 5000, 'is_active' => true, 'service_category_id' => $cat->id]);
    $this->svc2 = Service::create(['code' => 'DV-G2', 'name' => 'Matxa', 'price' => 200000, 'commission_type' => 'percent', 'commission_value' => 10, 'is_active' => true, 'service_category_id' => $cat->id]);
    $this->cat = $cat;
});

function gkUser(?string $role): User
{
    $u = User::factory()->create();
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

/** Tạo mẫu gói qua đúng route quản lý để dữ liệu giống thật. */
function gkTemplate(array $over = [], ?array $items = null): ServicePackage
{
    static $n = 0;
    $n++;
    $t = test();
    $payload = array_merge([
        'type' => 'combo', 'name' => 'Combo gội 10 lần '.$n, 'service_category_id' => $t->cat->id, 'price' => 400000,
        'validity_days' => null, 'warranty_days' => null,
        'sale_commission_type' => 'percent', 'sale_commission_value' => 10,
        'usage_commission_mode' => 'per_item', 'usage_commission_type' => 'amount', 'usage_commission_value' => 0,
        'note' => null, 'is_active' => true,
        'items' => $items ?? [['service_id' => $t->svc->id, 'quantity' => 10, 'commission_type' => 'amount', 'commission_value' => 5000]],
    ], $over);
    $t->actingAs($t->manager)->post(route('service_packages.store'), $payload)->assertSessionHasNoErrors();

    return ServicePackage::latest('id')->firstOrFail();
}

function gkSell(array $over = []): CustomerPackage
{
    $t = test();
    $tpl = $over['_tpl'] ?? gkTemplate();
    unset($over['_tpl']);

    return app(PackageService::class)->issue($over + [
        'customer_id' => $t->customer->id, 'service_package_id' => $tpl->id, 'sold_by' => $t->staff->id,
        'created_by' => $t->cashier->id, 'payment_method' => 'cash',
    ]);
}

it('bán gói: chụp dịch vụ, cộng chi tiêu, thu đủ thì không ghi nợ', function () {
    $p = gkSell();

    expect($p->code)->toStartWith('GK-')
        ->and((float) $p->price)->toBe(400000.0)->and((float) $p->debt_amount)->toBe(0.0)
        ->and((float) $p->sale_commission)->toBe(40000.0)
        ->and($p->items)->toHaveCount(1)->and($p->items[0]->total_qty)->toBe(10)
        ->and((float) $this->customer->fresh()->total_spent)->toBe(400000.0)
        ->and((float) $this->customer->fresh()->debt_balance)->toBe(0.0);
});

it('bán gói có giảm giá và còn nợ: hoa hồng bán tính trên giá sau giảm, phần chưa thu thành công nợ', function () {
    $p = gkSell(['discount_type' => 'percent', 'discount_value' => 10, 'paid_amount' => 100000]);

    expect((float) $p->discount_amount)->toBe(40000.0)->and((float) $p->price)->toBe(360000.0)
        ->and((float) $p->sale_commission)->toBe(36000.0)
        ->and((float) $p->debt_amount)->toBe(260000.0)
        ->and((float) $this->customer->fresh()->total_spent)->toBe(360000.0)
        ->and((float) $this->customer->fresh()->debt_balance)->toBe(260000.0);
});

it('bán gói: chặn trả quá giá, giảm quá giá, thiếu phương thức hoặc nhân viên bán', function () {
    $tpl = gkTemplate();
    $try = fn (array $o) => fn () => gkSell($o + ['_tpl' => $tpl]);

    expect($try(['paid_amount' => 500000]))->toThrow(ValidationException::class)
        ->and($try(['discount_type' => 'amount', 'discount_value' => 500000]))->toThrow(ValidationException::class)
        ->and($try(['discount_type' => 'percent', 'discount_value' => 150]))->toThrow(ValidationException::class)
        ->and($try(['payment_method' => null]))->toThrow(ValidationException::class)
        ->and($try(['sold_by' => 999999]))->toThrow(ValidationException::class)
        ->and(CustomerPackage::count())->toBe(0);
});

it('bán gói: gửi lại cùng idempotency_key không bán hai lần', function () {
    $tpl = gkTemplate();
    $a = gkSell(['_tpl' => $tpl, 'idempotency_key' => 'abc']);
    $b = gkSell(['_tpl' => $tpl, 'idempotency_key' => 'abc']);

    expect($b->id)->toBe($a->id)->and(CustomerPackage::count())->toBe(1)
        ->and((float) $this->customer->fresh()->total_spent)->toBe(400000.0);
});

it('không bán mẫu đã ngừng hoặc đã xóa', function () {
    $tpl = gkTemplate();
    $tpl->update(['is_active' => false]);

    expect(fn () => gkSell(['_tpl' => $tpl]))->toThrow(ValidationException::class);
});

it('hạn dùng tính từ ngày mua, dùng được đến hết ngày cuối', function () {
    $p = gkSell(['_tpl' => gkTemplate(['validity_days' => 30]), 'purchased_at' => '2026-11-18 15:00:00']);

    expect($p->expires_at->format('Y-m-d H:i:s'))->toBe('2026-12-18 23:59:59');
});

it('trừ buổi: giảm số còn lại, ghi nhân viên và hoa hồng, không vượt số buổi', function () {
    $p = gkSell();
    $item = $p->items[0];
    $svc = app(PackageService::class);

    $use = $svc->consume($p->id, $item->id, $this->staff->id, 3, $this->cashier->id);

    expect($item->fresh()->used_qty)->toBe(3)->and((float) $use->commission)->toBe(15000.0)
        ->and($use->staff_id)->toBe($this->staff->id);
    expect(fn () => $svc->consume($p->id, $item->id, $this->staff->id, 8, $this->cashier->id))->toThrow(ValidationException::class);
    expect($item->fresh()->used_qty)->toBe(3);
});

it('trừ buổi: bắt buộc nhân viên hợp lệ, gói hết hạn không dùng được', function () {
    $p = gkSell(['_tpl' => gkTemplate(['validity_days' => 1]), 'purchased_at' => now()->subDays(5)]);
    $svc = app(PackageService::class);

    expect(fn () => $svc->consume($p->id, $p->items[0]->id, 999999, 1, $this->cashier->id))->toThrow(ValidationException::class)
        ->and(fn () => $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id))->toThrow(ValidationException::class)
        ->and(CustomerPackageUse::count())->toBe(0);
});

it('trừ buổi: bấm đúp cùng idempotency_key chỉ trừ một lần', function () {
    $p = gkSell();
    $svc = app(PackageService::class);

    $a = $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id, null, 'k1');
    $b = $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id, null, 'k1');

    expect($b->id)->toBe($a->id)->and($p->items[0]->fresh()->used_qty)->toBe(1);
});

it('dùng hết buổi thì gói kết thúc và mở bảo hành; hoàn tác thì mở lại', function () {
    $p = gkSell(['_tpl' => gkTemplate(['warranty_days' => 30], [['service_id' => $this->svc->id, 'quantity' => 2, 'commission_type' => 'amount', 'commission_value' => 0]])]);
    $svc = app(PackageService::class);

    $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id);
    expect($p->fresh()->status())->toBe(CustomerPackage::ACTIVE);

    $last = $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id);
    expect($p->fresh()->status())->toBe(CustomerPackage::WARRANTY)->and($p->fresh()->warranty_until)->not->toBeNull();

    $svc->undo($last->id, $this->cashier->id, false);
    expect($p->fresh()->status())->toBe(CustomerPackage::ACTIVE)->and($p->fresh()->completed_at)->toBeNull();
});

it('không bảo hành thì dùng hết là đóng hẳn', function () {
    $p = gkSell(['_tpl' => gkTemplate([], [['service_id' => $this->svc->id, 'quantity' => 1, 'commission_type' => 'amount', 'commission_value' => 0]])]);
    app(PackageService::class)->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id);

    expect($p->fresh()->status())->toBe(CustomerPackage::CLOSED);
});

it('hoàn tác: người bấm trong 10 phút được, quá hạn hoặc người khác thì chỉ quản lý', function () {
    $p = gkSell();
    $svc = app(PackageService::class);
    $item = $p->items[0];

    $u1 = $svc->consume($p->id, $item->id, $this->staff->id, 2, $this->cashier->id);
    expect(fn () => $svc->undo($u1->id, $this->staff->id, false))->toThrow(ValidationException::class);

    $svc->undo($u1->id, $this->cashier->id, false);
    expect($item->fresh()->used_qty)->toBe(0);
    expect(fn () => $svc->undo($u1->id, $this->manager->id, true))->toThrow(ValidationException::class); // đã hoàn rồi

    $u2 = $svc->consume($p->id, $item->id, $this->staff->id, 1, $this->cashier->id);
    $this->travel(11)->minutes();
    expect(fn () => $svc->undo($u2->id, $this->cashier->id, false))->toThrow(ValidationException::class);
    $svc->undo($u2->id, $this->manager->id, true);
    expect($item->fresh()->used_qty)->toBe(0);

    $rev = CustomerPackageUse::where('type', CustomerPackageUse::TYPE_REVERSE)->where('reverses_id', $u2->id)->first();
    expect((float) $rev->commission)->toBe(-5000.0);
});

it('lịch sử đánh dấu lượt đã hoàn và nút hoàn tác theo người xem', function () {
    $p = gkSell();
    $svc = app(PackageService::class);
    $a = $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id);
    $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id);
    $svc->undo($a->id, $this->cashier->id, false);

    $rows = collect($svc->history($p->id, $this->cashier->id, false));
    $use = $rows->where('type', 'use');

    expect($use->firstWhere('id', $a->id)['reversed'])->toBeTrue()
        ->and($use->firstWhere('id', $a->id)['can_undo'])->toBeFalse()
        ->and($use->where('reversed', false)->first()['can_undo'])->toBeTrue()
        ->and(collect($svc->history($p->id, $this->staff->id, false))->where('type', 'use')->where('can_undo', true))->toHaveCount(0);
});

it('trang: tìm khách, xem gói theo khách, JSON gợi ý', function () {
    gkSell();
    $this->actingAs($this->cashier)->get(route('customer_packages.index'))->assertOk();
    $this->actingAs($this->cashier)->get(route('customer_packages.index', ['customer' => $this->customer->id]))->assertOk();
    $this->actingAs($this->cashier)->getJson(route('customer_packages.customers', ['q' => '0901']))
        ->assertOk()->assertJsonPath('0.name', 'Lan');
    expect(app(PackageService::class)->forCustomer($this->customer->id))->toHaveCount(1);
});

it('quyền: không có quyền xem thì bị chặn; thu ngân bán được nhưng không được giảm giá', function () {
    $tpl = gkTemplate();
    $none = gkUser(null);
    $this->actingAs($none)->get(route('customer_packages.index'))->assertForbidden();

    $payload = ['customer_id' => $this->customer->id, 'service_package_id' => $tpl->id, 'sold_by' => $this->staff->id, 'payment_method' => 'cash'];
    $this->actingAs($this->cashier)->post(route('customer_packages.store'), $payload + ['discount_type' => 'amount', 'discount_value' => 1000])
        ->assertSessionHasErrors('discount_value');
    expect(CustomerPackage::count())->toBe(0);

    $this->actingAs($this->cashier)->post(route('customer_packages.store'), $payload)->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->post(route('customer_packages.store'), $payload + ['discount_type' => 'amount', 'discount_value' => 1000])->assertSessionHasNoErrors();
    expect(CustomerPackage::count())->toBe(2);
});

it('route trừ buổi và hoàn tác: thu ngân dùng được, lỗi nghiệp vụ hiện qua flash', function () {
    $p = gkSell();
    $item = $p->items[0];

    $this->actingAs($this->cashier)->post(route('customer_packages.use', $p), ['item_id' => $item->id, 'staff_id' => $this->staff->id, 'quantity' => 2])
        ->assertSessionHasNoErrors()->assertSessionHas('success');
    $this->actingAs($this->cashier)->post(route('customer_packages.use', $p), ['item_id' => $item->id, 'quantity' => 1])
        ->assertSessionHasErrors('staff_id');
    $this->actingAs($this->cashier)->post(route('customer_packages.use', $p), ['item_id' => $item->id, 'staff_id' => $this->staff->id, 'quantity' => 50])
        ->assertSessionHasErrors();

    $use = CustomerPackageUse::where('type', 'use')->first();
    $this->actingAs($this->staff)->post(route('customer_packages.undo', $use))->assertForbidden(); // không có quyền use
    $this->actingAs($this->cashier)->post(route('customer_packages.undo', $use))->assertSessionHas('success');
    expect($item->fresh()->used_qty)->toBe(0);
});

it('thu nợ: giảm công nợ, ghi sổ, không thu quá số nợ; thu ngân có quyền, người khác không', function () {
    gkSell(['paid_amount' => 100000]); // nợ 300000
    $url = route('customers.debt.store', $this->customer);

    $this->actingAs($this->cashier)->post($url, ['amount' => 100000, 'payment_method' => 'transfer'])->assertSessionHasNoErrors();
    expect((float) $this->customer->fresh()->debt_balance)->toBe(200000.0);

    $this->actingAs($this->cashier)->post($url, ['amount' => 999999, 'payment_method' => 'cash'])->assertSessionHasErrors('amount');
    $this->actingAs($this->cashier)->post($url, ['amount' => 10, 'payment_method' => 'bitcoin'])->assertSessionHasErrors('payment_method');
    $this->actingAs(gkUser(null))->post($url, ['amount' => 10, 'payment_method' => 'cash'])->assertForbidden();

    $entries = app(CustomerService::class)->debtEntries($this->customer->id);
    expect($entries)->toHaveCount(2)->and($entries[0]['type'])->toBe('payment')->and((float) $entries[0]['balance_after'])->toBe(200000.0);
});

it('khách còn nợ hoặc đã mua thì không xóa được', function () {
    $debtor = Customer::create(['code' => 'KH-G2', 'name' => 'No']);
    app(CustomerService::class)->addDebt($debtor->id, 1000, 'test', 1, $this->manager->id);

    $this->actingAs($this->manager)->delete(route('customers.destroy', $debtor));
    expect(Customer::find($debtor->id))->not->toBeNull();
});

it('cấp mã GK và menu Gói của khách cho thu ngân', function () {
    expect(DocumentNumber::next('customer_package'))->toStartWith('GK-');
    $items = collect(app(ModuleRegistry::class)->navigation($this->cashier))->firstWhere('label', 'Dịch vụ')['items'];
    expect(collect($items)->pluck('route')->all())->toContain('customer_packages.index');
});

/** Gói 1 dịch vụ x1 buổi, bảo hành 30 ngày, đã dùng hết. */
function gkFinished(int $warranty = 30): CustomerPackage
{
    $t = test();
    $p = gkSell(['_tpl' => gkTemplate(['warranty_days' => $warranty], [['service_id' => $t->svc->id, 'quantity' => 1, 'commission_type' => 'amount', 'commission_value' => 5000]])]);
    app(PackageService::class)->consume($p->id, $p->items[0]->id, $t->staff->id, 1, $t->cashier->id);

    return $p->fresh('items');
}

it('bảo hành: chỉ khi dùng hết và còn hạn, không trừ buổi, không hoa hồng, hoàn tác được', function () {
    $svc = app(PackageService::class);
    $fresh = gkSell();
    expect(fn () => $svc->useWarranty($fresh->id, $fresh->items[0]->id, $this->staff->id, $this->cashier->id))->toThrow(ValidationException::class);

    $p = gkFinished();
    $w = $svc->useWarranty($p->id, $p->items[0]->id, $this->staff->id, $this->cashier->id, 'Làm lại', 'w1');
    $again = $svc->useWarranty($p->id, $p->items[0]->id, $this->staff->id, $this->cashier->id, 'Làm lại', 'w1');

    expect($again->id)->toBe($w->id)->and($w->type)->toBe('warranty')->and((float) $w->commission)->toBe(0.0)
        ->and($p->items[0]->fresh()->used_qty)->toBe(1);
    expect(fn () => $svc->useWarranty($p->id, $p->items[0]->id, 999999, $this->cashier->id))->toThrow(ValidationException::class);

    $svc->undo($w->id, $this->cashier->id, false);
    expect($p->items[0]->fresh()->used_qty)->toBe(1)->and($p->fresh()->status())->toBe(CustomerPackage::WARRANTY);

    $this->travel(31)->days();
    expect(fn () => $svc->useWarranty($p->id, $p->items[0]->id, $this->staff->id, $this->cashier->id))->toThrow(ValidationException::class);
});

it('gia hạn: cần lý do, cộng từ hạn cũ; gói quá hạn dùng lại được', function () {
    $svc = app(PackageService::class);
    $p = gkSell(['_tpl' => gkTemplate(['validity_days' => 10]), 'purchased_at' => now()->subDays(20)]);
    expect($p->fresh()->status())->toBe(CustomerPackage::EXPIRED);
    expect(fn () => $svc->extend($p->id, 5, '  ', $this->manager->id))->toThrow(ValidationException::class)
        ->and(fn () => $svc->extend($p->id, 0, 'Khách ốm', $this->manager->id))->toThrow(ValidationException::class);

    $svc->extend($p->id, 5, 'Khách ốm', $this->manager->id);
    $q = $p->fresh();
    expect($q->status())->toBe(CustomerPackage::ACTIVE)->and($q->expires_at->isSameDay(now()->addDays(5)))->toBeTrue();

    $noExpiry = gkSell();
    expect(fn () => $svc->extend($noExpiry->id, 5, 'Lý do', $this->manager->id))->toThrow(ValidationException::class);
});

it('tặng buổi: cộng số buổi, mở lại gói đã dùng hết, không áp dụng cho dịch vụ không giới hạn', function () {
    $svc = app(PackageService::class);
    $p = gkFinished();
    expect($p->status())->toBe(CustomerPackage::WARRANTY);

    $svc->grant($p->id, $p->items[0]->id, 2, 'Đền bù', $this->manager->id);
    $q = $p->fresh('items');
    expect($q->items[0]->total_qty)->toBe(3)->and($q->status())->toBe(CustomerPackage::ACTIVE)->and($q->completed_at)->toBeNull();
    expect(fn () => $svc->grant($p->id, $p->items[0]->id, 1, '', $this->manager->id))->toThrow(ValidationException::class);

    $unlimited = gkSell(['_tpl' => gkTemplate(['validity_days' => 30], [['service_id' => $this->svc2->id, 'quantity' => null, 'commission_type' => 'amount', 'commission_value' => 0]])]);
    expect(fn () => $svc->grant($unlimited->id, $unlimited->items[0]->id, 1, 'Lý do', $this->manager->id))->toThrow(ValidationException::class);
});

it('hủy gói: hoàn tiền tự nhập, giảm chi tiêu, khóa dùng buổi và hoàn tác, không hủy hai lần', function () {
    $svc = app(PackageService::class);
    $p = gkSell(); // 400000
    $use = $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id);

    expect(fn () => $svc->cancel($p->id, 500000, 'cash', 'Khách đổi ý', $this->manager->id))->toThrow(ValidationException::class)
        ->and(fn () => $svc->cancel($p->id, 100000, null, 'Khách đổi ý', $this->manager->id))->toThrow(ValidationException::class)
        ->and(fn () => $svc->cancel($p->id, 100000, 'cash', '', $this->manager->id))->toThrow(ValidationException::class);

    $svc->cancel($p->id, 250000, 'transfer', 'Khách đổi ý', $this->manager->id);
    $q = $p->fresh();
    expect($q->status())->toBe(CustomerPackage::CANCELLED)->and($q->refund_amount)->toBe(250000.0)
        ->and((float) $this->customer->fresh()->total_spent)->toBe(0.0);
    expect(fn () => $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id))->toThrow(ValidationException::class)
        ->and(fn () => $svc->undo($use->id, $this->manager->id, true))->toThrow(ValidationException::class)
        ->and(fn () => $svc->cancel($p->id, 0, null, 'Lần hai', $this->manager->id))->toThrow(ValidationException::class);

    $types = collect($svc->history($p->id, $this->manager->id, true))->pluck('type')->all();
    expect($types)->toContain('cancel');
});

it('route B2: chỉ quản lý được gia hạn, tặng buổi, hủy; thu ngân ghi được bảo hành', function () {
    $p = gkFinished();
    $item = $p->items[0];

    $this->actingAs($this->cashier)->post(route('customer_packages.extend', $p), ['quantity' => 1, 'unit' => 'month', 'reason' => 'abc'])->assertForbidden();
    $this->actingAs($this->cashier)->post(route('customer_packages.grant', $p), ['item_id' => $item->id, 'quantity' => 1, 'reason' => 'abc'])->assertForbidden();
    $this->actingAs($this->cashier)->post(route('customer_packages.cancel', $p), ['refund_amount' => 0, 'reason' => 'abc'])->assertForbidden();

    $this->actingAs($this->cashier)->post(route('customer_packages.warranty', $p), ['item_id' => $item->id, 'staff_id' => $this->staff->id])
        ->assertSessionHasNoErrors()->assertSessionHas('success');

    $this->actingAs($this->manager)->post(route('customer_packages.grant', $p), ['item_id' => $item->id, 'quantity' => 1])->assertSessionHasErrors('reason');
    $this->actingAs($this->manager)->post(route('customer_packages.grant', $p), ['item_id' => $item->id, 'quantity' => 1, 'reason' => 'Tặng khách'])->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->post(route('customer_packages.cancel', $p), ['refund_amount' => 1000, 'reason' => 'Đổi ý'])->assertSessionHasErrors('refund_method');
    $this->actingAs($this->manager)->post(route('customer_packages.cancel', $p), ['refund_amount' => 1000, 'refund_method' => 'cash', 'reason' => 'Đổi ý'])->assertSessionHasNoErrors();
    expect($p->fresh()->status())->toBe(CustomerPackage::CANCELLED);
});

it('huy hiệu menu: đếm gói sắp hết hạn hoặc sắp hết buổi, bỏ gói đã hủy và gói đã dùng hết', function () {
    Cache::flush();
    $svc = app(PackageService::class);
    expect(PackageAlerts::badge())->toBe(0);

    gkSell(); // 10 buổi, không hạn: không cần chú ý
    $soon = gkSell(['_tpl' => gkTemplate(['validity_days' => 30]), 'purchased_at' => now()->subDays(25)]); // còn ~5 ngày
    $low = gkSell(['_tpl' => gkTemplate([], [['service_id' => $this->svc->id, 'quantity' => 3, 'commission_type' => 'amount', 'commission_value' => 0]])]);
    $svc->consume($low->id, $low->items[0]->id, $this->staff->id, 1, $this->cashier->id); // còn 2 buổi
    gkSell(['_tpl' => gkTemplate(['validity_days' => 30]), 'purchased_at' => now()->subDays(60)]); // đã quá hạn: không tính

    expect(PackageAlerts::badge())->toBe(2);

    $svc->cancel($soon->id, 0, null, 'Khách đổi ý', $this->manager->id); // forget cache khi đổi
    expect(PackageAlerts::badge())->toBe(1);

    $list = PackageAlerts::list();
    expect($list)->toHaveCount(1)->and($list[0]['customer_name'])->toBe('Lan')->and($list[0]['low_items'][0])->toContain('còn 2');

    $nav = collect(app(ModuleRegistry::class)->navigation($this->cashier))->firstWhere('label', 'Dịch vụ')['items'];
    expect(collect($nav)->firstWhere('route', 'customer_packages.index')['badge'])->toBe(1);
});

it('trang Gói của khách chưa chọn khách thì có danh sách cần chú ý; JSON gói đang dùng của khách', function () {
    $low = gkSell(['_tpl' => gkTemplate([], [['service_id' => $this->svc->id, 'quantity' => 2, 'commission_type' => 'amount', 'commission_value' => 0]])]);
    $this->actingAs($this->cashier)->get(route('customer_packages.index'))->assertOk()->assertInertia(fn ($page) => $page->has('attention', 1)->where('attention.0.customer_name', 'Lan'));

    $this->actingAs($this->cashier)->getJson(route('customer_packages.for_customer', $this->customer))
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.items.0.remaining', 2)->assertJsonMissingPath('0.price');
    $this->actingAs(gkUser(null))->getJson(route('customer_packages.for_customer', $this->customer))->assertForbidden();
});

/* ---------- Hạn sử dụng theo tháng (Core\Support\Validity) ---------- */

it('hạn theo tháng: combo 10 lần gội hạn 1 tháng, dùng hết 10 lần hoặc hết tháng là kết thúc', function () {
    $this->travelTo(Carbon::parse('2026-12-16 10:00:00'));
    $svc = app(PackageService::class);
    $tpl = gkTemplate(['validity_months' => 1]);
    expect($tpl->validity_months)->toBe(1)->and($tpl->validity_days)->toBeNull();

    // Dùng đủ 10 lần trong tháng: Đã dùng hết, không trừ thêm được
    $a = gkSell(['_tpl' => $tpl]);
    expect($a->expires_at->format('Y-m-d H:i:s'))->toBe('2027-01-16 23:59:59')
        ->and($a->validity_months)->toBe(1)->and($a->validity_days)->toBeNull();
    $svc->consume($a->id, $a->items[0]->id, $this->staff->id, 10, $this->cashier->id);
    expect($a->fresh()->status())->toBe(CustomerPackage::CLOSED)
        ->and(fn () => $svc->consume($a->id, $a->items[0]->id, $this->staff->id, 1, $this->cashier->id))->toThrow(ValidationException::class, 'Gói đã dùng hết.');

    // Mới dùng 3 lần mà hết tháng: Hết hạn, còn 7 buổi nhưng không dùng được
    $b = gkSell(['_tpl' => $tpl]);
    $svc->consume($b->id, $b->items[0]->id, $this->staff->id, 3, $this->cashier->id);
    $this->travelTo(Carbon::parse('2027-01-16 23:59:00'));
    expect($b->fresh()->status())->toBe(CustomerPackage::ACTIVE)
        ->and($svc->packageArray($b->fresh('items'))['days_left'])->toBe(0);
    $this->travelTo(Carbon::parse('2027-01-17 00:00:00'));
    $arr = $svc->packageArray($b->fresh('items'));
    expect($arr['status'])->toBe('expired')->and($arr['items'][0]['remaining'])->toBe(7)
        ->and($arr['validity_label'])->toBe('1 tháng')->and($arr['expires_on'])->toBe('2027-01-16')
        ->and(fn () => $svc->consume($b->id, $b->items[0]->id, $this->staff->id, 1, $this->cashier->id))->toThrow(ValidationException::class, 'Gói đã hết hạn.');
});

it('hạn theo tháng không tràn sang tháng sau: 31/01 + 1 tháng = 28/02, năm nhuận 29/02', function () {
    $month = gkTemplate(['validity_months' => 1]);
    $year = gkTemplate(['validity_months' => 12]);
    $until = fn (ServicePackage $tpl, string $at) => gkSell(['_tpl' => $tpl, 'purchased_at' => $at])->expires_at->format('Y-m-d H:i:s');

    expect($until($month, '2026-01-31 09:00:00'))->toBe('2026-02-28 23:59:59')
        ->and($until($month, '2024-01-31 09:00:00'))->toBe('2024-02-29 23:59:59')
        ->and($until($month, '2026-03-31 09:00:00'))->toBe('2026-04-30 23:59:59')
        ->and($until($year, '2024-02-29 09:00:00'))->toBe('2025-02-28 23:59:59');
});

it('gói cũ tính theo ngày vẫn giữ nguyên cách tính và nhãn', function () {
    $p = gkSell(['_tpl' => gkTemplate(['validity_days' => 30]), 'purchased_at' => '2026-11-18 15:00:00']);
    $arr = app(PackageService::class)->packageArray($p->fresh('items'));
    expect($p->expires_at->toDateString())->toBe('2026-12-18')->and($p->validity_months)->toBeNull()
        ->and($arr['validity_label'])->toBe('30 ngày');
});

it('gia hạn theo tháng: cộng từ hạn cũ không tràn cuối tháng; quá hạn thì tính từ hôm nay; lịch sử ghi đơn vị', function () {
    $this->travelTo(Carbon::parse('2026-01-10 10:00:00'));
    $svc = app(PackageService::class);
    $p = gkSell(['_tpl' => gkTemplate(['validity_months' => 1]), 'purchased_at' => '2025-12-31 09:00:00']); // hạn 31/01/2026
    expect($p->expires_at->toDateString())->toBe('2026-01-31');

    $svc->extend($p->id, 1, 'Khách đi công tác', $this->manager->id, Validity::MONTH);
    expect($p->fresh()->expires_at->format('Y-m-d H:i:s'))->toBe('2026-02-28 23:59:59');

    $this->travelTo(Carbon::parse('2026-03-05 10:00:00'));
    expect($p->fresh()->status())->toBe(CustomerPackage::EXPIRED);
    $svc->extend($p->id, 2, 'Khách ốm', $this->manager->id, Validity::MONTH);
    expect($p->fresh()->expires_at->toDateString())->toBe('2026-05-05')->and($p->fresh()->status())->toBe(CustomerPackage::ACTIVE);

    $svc->extend($p->id, 10, 'Bù ngày nghỉ', $this->manager->id); // mặc định theo ngày
    expect($p->fresh()->expires_at->toDateString())->toBe('2026-05-15');

    expect(fn () => $svc->extend($p->id, 121, 'Quá dài', $this->manager->id, Validity::MONTH))->toThrow(ValidationException::class, '120')
        ->and(fn () => $svc->extend($p->id, 1, 'Sai đơn vị', $this->manager->id, 'year'))->toThrow(ValidationException::class);

    $ext = collect($svc->history($p->id, $this->manager->id, true))->where('type', 'extend')->sortBy('key')->values();
    expect($ext)->toHaveCount(3)->and($ext->pluck('unit')->sort()->values()->all())->toBe(['day', 'month', 'month']);
});

it('route gia hạn: nhận số + đơn vị, báo hạn mới; lỗi hiện đúng ô', function () {
    $this->travelTo(Carbon::parse('2026-12-16 10:00:00'));
    $p = gkSell(['_tpl' => gkTemplate(['validity_months' => 1])]); // hạn 16/01/2027

    $this->actingAs($this->manager)->post(route('customer_packages.extend', $p), ['quantity' => 1, 'unit' => 'month', 'reason' => 'Khách ốm'])
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'Đã gia hạn gói đến hết ngày 16/02/2027.');
    $this->actingAs($this->manager)->post(route('customer_packages.extend', $p), ['quantity' => 200, 'unit' => 'month', 'reason' => 'Khách ốm'])->assertSessionHasErrors('quantity');
    $this->actingAs($this->manager)->post(route('customer_packages.extend', $p), ['quantity' => 1, 'unit' => 'year', 'reason' => 'Khách ốm'])->assertSessionHasErrors('unit');
    $this->actingAs($this->manager)->post(route('customer_packages.extend', $p), ['reason' => 'Khách ốm'])->assertSessionHasErrors('quantity');
    expect($p->fresh()->expires_at->toDateString())->toBe('2027-02-16');
});

it('tặng buổi cho gói đã dùng hết và đã quá hạn: gói thành Hết hạn, gia hạn xong mới dùng lại được', function () {
    $this->travelTo(Carbon::parse('2026-12-16 10:00:00'));
    $svc = app(PackageService::class);
    $p = gkSell(['_tpl' => gkTemplate(['validity_months' => 1])]);
    $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 10, $this->cashier->id);

    $this->travelTo(Carbon::parse('2027-02-01 10:00:00'));
    expect($p->fresh()->status())->toBe(CustomerPackage::CLOSED);
    $svc->grant($p->id, $p->items[0]->id, 1, 'Đền bù', $this->manager->id);
    expect($p->fresh()->status())->toBe(CustomerPackage::EXPIRED);

    $svc->extend($p->id, 1, 'Cho khách dùng buổi tặng', $this->manager->id, Validity::MONTH);
    expect($p->fresh()->status())->toBe(CustomerPackage::ACTIVE)->and($p->fresh()->expires_at->toDateString())->toBe('2027-03-01');
});

it('trang Gói của khách: mẫu để bán có nhãn hạn dùng; gói có sale_id và ngày hết hạn', function () {
    $tpl = gkTemplate(['validity_months' => 3]);
    gkSell(['_tpl' => $tpl]);

    $this->actingAs($this->cashier)->get(route('customer_packages.index', ['customer' => $this->customer->id]))->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('templates.0.validity_label', '3 tháng')
            ->where('packages.0.validity_label', '3 tháng')
            ->where('packages.0.sale_id', null)
            ->where('packages.0.expires_on', now()->addMonthsNoOverflow(3)->toDateString()));
});

it('bảo hành theo tháng: tính từ ngày dùng hết, cộng tháng không tràn; hết bảo hành thì đóng hẳn', function () {
    $this->travelTo(Carbon::parse('2027-01-31 15:00:00'));
    $svc = app(PackageService::class);
    $tpl = gkTemplate(['warranty_months' => 1], [['service_id' => $this->svc->id, 'quantity' => 1, 'commission_type' => 'amount', 'commission_value' => 5000]]);
    expect($tpl->warranty_months)->toBe(1)->and($tpl->warranty_days)->toBeNull();

    $p = gkSell(['_tpl' => $tpl]);
    expect($p->warranty_months)->toBe(1)->and($p->warranty_days)->toBeNull()
        ->and($svc->packageArray($p->fresh('items'))['warranty_label'])->toBe('1 tháng');

    // Dùng hết ngày 31/01: bảo hành 1 tháng đến hết 28/02 (không tràn sang 03/03)
    $svc->consume($p->id, $p->items[0]->id, $this->staff->id, 1, $this->cashier->id);
    expect($p->fresh()->warranty_until->format('Y-m-d H:i:s'))->toBe('2027-02-28 23:59:59')
        ->and($p->fresh()->status())->toBe(CustomerPackage::WARRANTY);

    $this->travelTo(Carbon::parse('2027-02-28 23:59:00'));
    expect($svc->packageArray($p->fresh('items'))['warranty_left_days'])->toBe(0);
    $this->travelTo(Carbon::parse('2027-03-01 00:00:00'));
    expect($p->fresh()->status())->toBe(CustomerPackage::CLOSED);
});

it('bảo hành theo ngày (gói cũ) giữ nguyên; mẫu không nhận cả tháng lẫn ngày, tối đa 120 tháng', function () {
    $p = gkFinished(10);
    expect($p->warranty_days)->toBe(10)->and($p->warranty_months)->toBeNull()
        ->and($p->warranty_until->toDateString())->toBe(now()->addDays(10)->toDateString())
        ->and(app(PackageService::class)->packageArray($p)['warranty_label'])->toBe('10 ngày');

    $base = [
        'type' => 'combo', 'name' => 'Combo sai', 'service_category_id' => $this->cat->id, 'price' => 100000,
        'sale_commission_type' => 'amount', 'sale_commission_value' => 0,
        'usage_commission_mode' => 'per_item', 'usage_commission_type' => 'amount', 'usage_commission_value' => 0,
        'is_active' => true,
        'items' => [['service_id' => $this->svc->id, 'quantity' => 3, 'commission_type' => 'amount', 'commission_value' => 0]],
    ];
    $this->actingAs($this->manager)->post(route('service_packages.store'), $base + ['warranty_months' => 2, 'warranty_days' => 10])
        ->assertSessionHasErrors(['warranty_months' => 'Chỉ chọn bảo hành theo tháng hoặc theo ngày, không chọn cả hai.']);
    $this->actingAs($this->manager)->post(route('service_packages.store'), $base + ['warranty_months' => 121])->assertSessionHasErrors('warranty_months');
});

it('trang Gói của khách: mẫu để bán có nhãn bảo hành', function () {
    gkTemplate(['warranty_months' => 3]);

    $this->actingAs($this->cashier)->get(route('customer_packages.index', ['customer' => $this->customer->id]))->assertOk()
        ->assertInertia(fn ($page) => $page->where('templates.0.warranty_label', '3 tháng'));
});
