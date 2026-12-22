<?php

use App\Models\User;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\Features;
use App\Modules\Customers\Models\Customer;
use App\Modules\Packages\Models\CustomerPackage;
use App\Modules\Packages\Models\CustomerPackageUse;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleSearch;
use App\Modules\Sales\Services\SaleService;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServicePackage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00:00'));
    $this->artisan('pos:sync');
    $this->manager = paUser('manager', 'Quản lý');
    $this->cashier = paUser('cashier', 'Thu ngân');
    $this->thao = paUser(null, 'Thảo');
    $this->hoa = Customer::create(['code' => 'KH-P1', 'name' => 'Hoa', 'phone' => '0901234567']);
    $this->mai = Customer::create(['code' => 'KH-P2', 'name' => 'Mai', 'phone' => '0907654321']);
    $cat = ServiceCategory::create(['name' => 'Spa', 'is_active' => true]);
    $svc = fn (string $code, string $name, int $price) => Service::create([
        'code' => $code, 'name' => $name, 'price' => $price, 'commission_type' => 'amount', 'commission_value' => 0, 'is_active' => true, 'service_category_id' => $cat->id,
    ]);
    $this->wash = $svc('DV-P1', 'Gội đầu', 50000);
    $this->acne = $svc('DV-P2', 'Lấy nhân mụn', 200000);
    $this->combo = paTemplate('combo', 'Combo gội đầu', 500000, [[$this->wash->id, 10]]);
    $this->course = paTemplate('course', 'Trị mụn', 900000, [[$this->acne->id, 1], [$this->wash->id, 1]], ['warranty_days' => 30]);
    $this->svc = app(PackageService::class);
});

function paUser(?string $role, string $name): User
{
    $u = User::factory()->create(['name' => $name]);
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

function paTemplate(string $type, string $name, int $price, array $items, array $over = []): ServicePackage
{
    static $n = 0;
    $n++;
    $p = ServicePackage::create($over + [
        'code' => 'GOI-P'.$n, 'type' => $type, 'name' => $name, 'price' => $price,
        'sale_commission_type' => 'percent', 'sale_commission_value' => 10, 'is_active' => true,
    ]);
    foreach ($items as [$id, $qty]) {
        $p->items()->create(['service_id' => $id, 'quantity' => $qty]);
    }

    return $p;
}

/** Gói bán trực tiếp kiểu cũ (không có hóa đơn). */
function paDirect(ServicePackage $tpl, Customer $customer, array $over = []): CustomerPackage
{
    return test()->svc->issue($over + [
        'customer_id' => $customer->id, 'service_package_id' => $tpl->id, 'sold_by' => test()->cashier->id, 'payment_method' => 'cash',
    ]);
}

function paInvoice(array $lines, ?Customer $customer): Sale
{
    return app(SaleService::class)->checkout([
        'customer_id' => $customer?->id, 'sold_by' => test()->cashier->id, 'lines' => $lines, 'payments' => [['method' => 'cash', 'amount' => 10000000]],
    ], test()->cashier->id, ['allow_discount' => true]);
}

function paUse(CustomerPackage $p, int $item = 0, int $qty = 1): CustomerPackageUse
{
    test()->travel(1)->minutes();

    return test()->svc->consume($p->id, $p->items[$item]->id, test()->thao->id, $qty, test()->cashier->id);
}

/** Các dòng của trang Hóa đơn: [tiêu đề hoặc mã]. */
function paTitles(array $input): array
{
    return app(SaleSearch::class)->list(SaleSearch::normalize($input + ['period' => 'all']), 50)->getCollection()
        ->map(fn (array $r) => $r['kind'] === 'invoice' ? $r['code'] : $r['title'])->all();
}

it('danh sách Hóa đơn có lượt sử dụng, bảo hành kèm số lần; hoàn tác thì bỏ và đếm lại', function () {
    $sale = paInvoice([['type' => 'package', 'id' => $this->combo->id, 'qty' => 1]], $this->hoa);
    $p = CustomerPackage::with('items')->firstOrFail();
    $first = paUse($p);
    paUse($p);
    paUse($p, 0, 2);

    expect(paTitles([]))->toBe(['Sử dụng Combo gội đầu lần 3-4', 'Sử dụng Combo gội đầu lần 2', 'Sử dụng Combo gội đầu lần 1', $sale->code]);

    $row = app(SaleSearch::class)->list(SaleSearch::normalize([]), 50)->items()[1];
    expect($row)->toMatchArray([
        'kind' => 'use', 'code' => $p->code, 'tag' => 'combo', 'customer_name' => 'Hoa', 'staff' => 'Thảo', 'amount' => 0.0,
        'left_text' => 'Còn 8/10 buổi', 'package_id' => $p->id, 'sale_id' => $sale->id,
    ]);

    $this->svc->undo($first->id, $this->manager->id, true);
    expect(paTitles([]))->toBe(['Sử dụng Combo gội đầu lần 2-3', 'Sử dụng Combo gội đầu lần 1', $sale->code]);

    // Số tổng vẫn chỉ tính hóa đơn thật
    $f = SaleSearch::normalize(['period' => 'all']);
    expect(app(SaleSearch::class)->summary($f))->toMatchArray(['count' => 1, 'total' => 500000.0])
        ->and(app(SaleSearch::class)->extras($f))->toBe(['uses' => 2, 'sold' => 0, 'sold_total' => 0.0]);
});

it('gói nhiều dịch vụ: đếm riêng từng dịch vụ, tên gói thiếu chữ Liệu trình thì thêm vào; bảo hành đếm riêng', function () {
    $p = paDirect($this->course, $this->hoa);
    paUse($p, 0);
    paUse($p, 1);
    $this->travel(1)->minutes();
    $this->svc->useWarranty($p->id, $p->items[0]->id, $this->thao->id, $this->cashier->id);
    $this->travel(1)->minutes();
    $this->svc->useWarranty($p->id, $p->items[0]->id, $this->thao->id, $this->cashier->id);

    expect(paTitles([]))->toBe([
        'Bảo hành Liệu trình Trị mụn: Lấy nhân mụn lần 2',
        'Bảo hành Liệu trình Trị mụn: Lấy nhân mụn lần 1',
        'Sử dụng Liệu trình Trị mụn: Gội đầu lần 1',
        'Sử dụng Liệu trình Trị mụn: Lấy nhân mụn lần 1',
        'Mua Liệu trình Trị mụn',
    ]);
});

it('gói bán trước đây không qua hóa đơn: hiện trong danh sách theo mã GK, không tính vào số tổng', function () {
    $p = paDirect($this->combo, $this->hoa, ['paid_amount' => 200000]);
    $f = SaleSearch::normalize(['period' => 'all']);
    $search = app(SaleSearch::class);

    expect($search->list($f, 15)->items()[0])->toMatchArray([
        'kind' => 'sold', 'code' => $p->code, 'title' => 'Mua Combo gội đầu', 'amount' => 500000.0, 'debt_amount' => 300000.0,
        'method' => ['key' => 'cash', 'label' => 'Tiền mặt'], 'staff' => 'Thu ngân',
    ])
        ->and($search->summary($f)['count'])->toBe(0)
        ->and($search->extras($f))->toBe(['uses' => 0, 'sold' => 1, 'sold_total' => 500000.0]);
});

it('bộ lọc áp dụng cho cả lượt sử dụng: khách, tìm kiếm, nhân viên, loại, loại phiếu, thanh toán, kỳ', function () {
    $sale = paInvoice([['type' => 'service', 'id' => $this->wash->id, 'qty' => 1]], $this->mai);
    $a = paDirect($this->combo, $this->hoa);
    $b = paDirect($this->course, $this->mai, ['payment_method' => 'transfer']);
    paUse($a);
    paUse($b);
    $useA = 'Sử dụng Combo gội đầu lần 1';
    $useB = 'Sử dụng Liệu trình Trị mụn: Lấy nhân mụn lần 1';
    $buyA = 'Mua Combo gội đầu';
    $buyB = 'Mua Liệu trình Trị mụn';

    expect(paTitles(['customer' => $this->hoa->id]))->toBe([$useA, $buyA])
        ->and(paTitles(['customer' => 'walkin']))->toBe([])
        ->and(paTitles(['q' => 'mai']))->toEqualCanonicalizing([$useB, $buyB, $sale->code])
        ->and(paTitles(['q' => '4567']))->toBe([$useA, $buyA])
        ->and(paTitles(['q' => $a->code]))->toBe([$useA, $buyA])
        ->and(paTitles(['seller' => $this->thao->id]))->toBe([$useB, $useA])
        ->and(paTitles(['type' => 'combo']))->toBe([$useA, $buyA])
        ->and(paTitles(['type' => 'course']))->toBe([$useB, $buyB])
        ->and(paTitles(['type' => 'package']))->toHaveCount(4)
        ->and(paTitles(['type' => 'service']))->toBe([$sale->code])
        ->and(paTitles(['item' => 'package:'.$this->combo->id]))->toBe([$useA, $buyA])
        ->and(paTitles(['kind' => 'use']))->toBe([$useB, $useA])
        ->and(paTitles(['kind' => 'warranty']))->toBe([])
        ->and(paTitles(['kind' => 'sale']))->toEqualCanonicalizing([$buyA, $buyB, $sale->code])
        ->and(paTitles(['method' => 'transfer']))->toBe([$buyB])
        ->and(paTitles(['status' => 'returned']))->toBe([])
        ->and(paTitles(['sort' => 'total']))->toBe([$buyB, $buyA, $sale->code, $useB, $useA])
        ->and(paTitles(['period' => 'yesterday']))->toBe([]);

    Features::save('custom', ['packages' => false, 'appointments' => true, 'commission' => true]);
    app()->forgetScopedInstances();
    expect(paTitles([]))->toBe([$sale->code]);
});

it('nhãn loại hàng: combo và liệu trình ghi đúng loại ở danh sách, chi tiết, tab mặt hàng và ô gợi ý', function () {
    $sale = paInvoice([
        ['type' => 'service', 'id' => $this->wash->id, 'qty' => 1],
        ['type' => 'package', 'id' => $this->combo->id, 'qty' => 1],
        ['type' => 'package', 'id' => $this->course->id, 'qty' => 1],
    ], $this->hoa);
    $p = CustomerPackage::with('items')->where('type', 'combo')->firstOrFail();
    paUse($p);

    $search = app(SaleSearch::class);
    expect(collect($search->list(SaleSearch::normalize([]), 15)->items())->firstWhere('kind', 'invoice')['tags'])->toBe(['service', 'combo', 'course'])
        ->and(collect($search->items(SaleSearch::normalize([]), false))->pluck('tag', 'name')->all())
        ->toEqual(['Gội đầu' => 'service', 'Combo gội đầu' => 'combo', 'Trị mụn' => 'course'])
        ->and(collect($search->items(SaleSearch::normalize(['type' => 'combo']), false))->pluck('name')->all())->toBe(['Combo gội đầu'])
        ->and($search->itemOptions('gội đầu'))->toHaveCount(2)
        ->and(collect($search->itemOptions('combo'))->first()['tag'])->toBe('combo');

    // Chi tiết hóa đơn: nhãn từng dòng và các lượt đã dùng của gói
    $this->actingAs($this->cashier)->get(route('sales.show', $sale))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sale.lines.0.tag', 'service')->where('sale.lines.0.package', null)
            ->where('sale.lines.1.tag', 'combo')->where('sale.lines.1.package.code', $p->code)
            ->has('sale.lines.1.package.uses', 1)
            ->where('sale.lines.1.package.uses.0.title', 'Sử dụng Combo gội đầu lần 1')
            ->where('sale.lines.2.tag', 'course')->has('sale.lines.2.package.uses', 0));
});

it('xem nhanh một gói từ trang Hóa đơn: cần quyền xem hóa đơn', function () {
    $p = paDirect($this->combo, $this->hoa);
    paUse($p);

    $this->actingAs($this->cashier)->getJson(route('sales.package', $p->id))->assertOk()
        ->assertJsonPath('package.code', $p->code)->assertJsonPath('package.method_label', 'Tiền mặt')
        ->assertJsonPath('customer.name', 'Hoa')->assertJsonPath('uses.0.staff', 'Thảo');
    $this->actingAs($this->cashier)->getJson(route('sales.package', 99999))->assertNotFound();
    $this->actingAs(paUser(null, 'Người lạ'))->getJson(route('sales.package', $p->id))->assertForbidden();
});

it('trang Hóa đơn: gửi số lượt ngoài hóa đơn và bộ lọc loại phiếu; tab Mặt hàng bỏ qua loại phiếu', function () {
    paUse(paDirect($this->combo, $this->hoa));

    $this->actingAs($this->manager)->get(route('sales.index', ['kind' => 'use']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filters.kind', 'use')->where('extras.uses', 1)->where('extras.sold', 0)
            ->where('summary.count', 0)->has('sales.data', 1)->where('sales.data.0.kind', 'use'));
    $this->actingAs($this->manager)->get(route('sales.index', ['kind' => 'use', 'tab' => 'items']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filters.kind', null)->where('extras', null));
});

it('bán gói ở trang Gói của khách ra hóa đơn HD: giảm giá, ghi nợ, chi tiêu, gửi lại không lập hai lần', function () {
    $payload = [
        'customer_id' => $this->hoa->id, 'service_package_id' => $this->combo->id, 'sold_by' => $this->thao->id,
        'discount_type' => 'percent', 'discount_value' => 10, 'paid_amount' => 300000, 'payment_method' => 'transfer',
        'note' => 'Khách quen', 'idempotency_key' => 'k-1',
    ];
    $post = fn (array $over = []) => $this->actingAs($this->manager)->post(route('customer_packages.store'), $over + $payload);

    $post()->assertSessionHasNoErrors()->assertRedirect(route('customer_packages.index', ['customer' => $this->hoa->id]));
    $post()->assertSessionHasNoErrors();

    $sale = Sale::with(['lines', 'payments'])->sole();
    $p = CustomerPackage::sole();
    expect($sale->total)->toBe(450000.0)->and($sale->debt_amount)->toBe(150000.0)->and($sale->note)->toBe('Khách quen')
        ->and($sale->sold_by)->toBe($this->thao->id)->and($sale->created_by)->toBe($this->manager->id)
        ->and($sale->payments->pluck('amount', 'method')->all())->toEqual(['transfer' => 300000])
        ->and($p->sale_id)->toBe($sale->id)->and($p->price)->toBe(450000.0)->and($p->sale_commission)->toBe(45000.0)
        ->and((float) $this->hoa->fresh()->total_spent)->toBe(450000.0)
        ->and((float) $this->hoa->fresh()->debt_balance)->toBe(150000.0);

    // Lỗi hiện đúng ô trên hộp Bán gói
    $post(['idempotency_key' => 'k-2', 'paid_amount' => 460000])->assertSessionHasErrors('paid_amount');
    $post(['idempotency_key' => 'k-3', 'payment_method' => null])->assertSessionHasErrors('payment_method');
    $post(['idempotency_key' => 'k-4', 'discount_value' => 120])->assertSessionHasErrors('discount_value');
    $post(['idempotency_key' => 'k-5', 'sold_by' => 99999])->assertSessionHasErrors('sold_by');
    $this->combo->update(['is_active' => false]);
    $post(['idempotency_key' => 'k-6'])->assertSessionHasErrors('service_package_id');
    expect(Sale::count())->toBe(1);
});

it('bán gói: không tự giảm theo hạng; tổng tiền làm tròn theo cài đặt cửa hàng, để trống số đã thu là thu đủ', function () {
    $this->hoa->forceFill(['total_spent' => 900000000])->save();
    Setting::putJson('finance', array_replace(Setting::finance(), ['rounding_step' => 1000]));
    $tpl = paTemplate('combo', 'Combo lẻ', 499600, [[$this->wash->id, 5]]);

    $this->actingAs($this->cashier)->post(route('customer_packages.store'), [
        'customer_id' => $this->hoa->id, 'service_package_id' => $tpl->id, 'sold_by' => $this->thao->id, 'payment_method' => 'cash',
    ])->assertSessionHasNoErrors();

    $sale = Sale::sole();
    expect($sale->tier_discount)->toBe(0.0)->and($sale->debt_amount)->toBe(0.0)->and($sale->total)->toBe(500000.0)->and($sale->paid_total)->toBe(500000.0);
});

it('tìm khách ở trang Gói của khách: trả số combo, liệu trình đang có và số gói đã kết thúc', function () {
    paDirect($this->combo, $this->hoa);
    paDirect($this->combo, $this->hoa);
    paDirect($this->course, $this->hoa);
    $this->svc->cancel(paDirect($this->combo, $this->hoa)->id, 0, null, 'Khách đổi ý', $this->manager->id);

    $this->actingAs($this->cashier)->getJson(route('customer_packages.customers', ['q' => 'Hoa']))
        ->assertOk()->assertJsonPath('0.packages', ['combo' => 2, 'course' => 1, 'ended' => 1]);
    $this->actingAs($this->cashier)->getJson(route('customer_packages.customers', ['q' => 'Mai']))
        ->assertJsonPath('0.packages', ['combo' => 0, 'course' => 0, 'ended' => 0]);
});
