<?php

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Core\Models\Setting;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Packages\Models\CustomerPackage;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleReturn;
use App\Modules\Sales\Services\SaleReturnService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServicePackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->cashier = bhUser('cashier');
    $this->manager = bhUser('manager');
    $this->staff = bhUser(null);
    $this->retail = PriceList::where('is_default', true)->first();
    $this->category = Category::create(['name' => 'Tạp hóa', 'is_active' => true]);
    $this->unit = Unit::where('is_default', true)->first();
    $this->customer = Customer::create(['code' => 'KH-B1', 'name' => 'Lan', 'phone' => '0901234567']);
    $svcCat = ServiceCategory::create(['name' => 'Spa', 'is_active' => true]);
    $this->svc = Service::create([
        'code' => 'DV-B1', 'name' => 'Gội đầu', 'price' => 50000, 'commission_type' => 'percent', 'commission_value' => 10,
        'is_active' => true, 'service_category_id' => $svcCat->id,
    ]);
});

function bhUser(?string $role): User
{
    $user = User::factory()->create();
    if ($role) {
        $user->assignRole($role);
    }

    return $user;
}

/** Sản phẩm có giá bán lẻ; $stock = null thì không quản lý tồn. */
function bhProduct(float $price, ?float $stock = null, array $over = []): Product
{
    static $n = 0;
    $n++;
    $t = test();

    $product = Product::create(array_merge([
        'code' => 'BH'.$n,
        'name' => 'Hàng '.$n,
        'category_id' => $t->category->id,
        'unit_id' => $t->unit->id,
        'track_stock' => $stock !== null,
        'cost_price' => 12000,
    ], $over));
    ProductPrice::create(['product_id' => $product->id, 'price_list_id' => $t->retail->id, 'price' => $price, 'min_qty' => null]);

    if ($stock !== null) {
        app(StockService::class)->receive($product->id, $stock, null, 'opening');
    }

    return $product;
}

function bhCart(array $lines, array $over = []): array
{
    return $over + ['sold_by' => test()->cashier->id, 'lines' => $lines, 'payments' => [['method' => 'cash', 'amount' => 10000000]]];
}

function bhSell(array $data, array $options = ['allow_discount' => true, 'allow_debt' => true]): Sale
{
    return app(SaleService::class)->checkout($data, test()->cashier->id, $options);
}

function bhStock(Product $p): float
{
    return app(StockService::class)->onHand($p->id);
}

it('chặn khách chưa đăng nhập và người không có quyền', function () {
    $this->get(route('pos.index'))->assertRedirect(route('login'));
    $this->actingAs(bhUser(null))->get(route('pos.index'))->assertForbidden();
    $this->actingAs(bhUser(null))->get(route('sales.index'))->assertForbidden();
    $this->actingAs($this->cashier)->get(route('pos.index'))->assertOk();
});

it('lập hóa đơn: trừ kho, chụp giá vốn, tính hoa hồng, trả tiền thừa', function () {
    $gao = bhProduct(20000, 10, ['commission_type' => 'amount', 'commission_value' => 1000]);

    $sale = bhSell(bhCart(
        [
            ['type' => 'product', 'id' => $gao->id, 'qty' => 2],
            ['type' => 'service', 'id' => $this->svc->id, 'qty' => 1, 'staff_id' => $this->staff->id],
        ],
        ['payments' => [['method' => 'cash', 'amount' => 100000]]],
    ));

    expect($sale->code)->toStartWith('HD-')
        ->and($sale->total)->toEqual(90000)
        ->and($sale->paid_total)->toEqual(90000)
        ->and($sale->change_amount)->toEqual(10000)
        ->and($sale->debt_amount)->toEqual(0)
        ->and(bhStock($gao))->toEqual(8.0);

    $product = $sale->lines->firstWhere('type', 'product');
    expect($product->unit_price)->toEqual(20000)
        ->and($product->line_total)->toEqual(40000)
        ->and($product->cost_price)->toEqual(12000)
        ->and($product->staff_id)->toBe($this->cashier->id)   // sản phẩm mặc định hưởng hoa hồng cho nhân viên bán
        ->and($product->commission_amount)->toEqual(2000);

    $service = $sale->lines->firstWhere('type', 'service');
    expect($service->staff_id)->toBe($this->staff->id)
        ->and($service->commission_amount)->toEqual(5000)
        ->and($service->cost_price)->toEqual(0);

    // Tiền mặt đã trừ tiền thừa
    expect($sale->payments)->toHaveCount(1)->and($sale->payments[0]->amount)->toEqual(90000);
});

it('giảm giá theo dòng (% hoặc số tiền) và theo cả hóa đơn, chia đúng cho từng dòng', function () {
    $a = bhProduct(100000);
    $b = bhProduct(50000);

    $sale = bhSell(bhCart(
        [
            ['type' => 'product', 'id' => $a->id, 'qty' => 1, 'discount_type' => 'percent', 'discount_value' => 10],
            ['type' => 'product', 'id' => $b->id, 'qty' => 2, 'discount_type' => 'amount', 'discount_value' => 5000],
        ],
        ['discount_type' => 'percent', 'discount_value' => 10],
    ));

    // Dòng 1: 100.000 - 10% = 90.000. Dòng 2: 100.000 - 5.000 = 95.000. Tạm tính 185.000, giảm 10% = 18.500.
    expect($sale->gross_total)->toEqual(200000)
        ->and($sale->line_discount_total)->toEqual(15000)
        ->and($sale->subtotal)->toEqual(185000)
        ->and($sale->discount_amount)->toEqual(18500)
        ->and($sale->total)->toEqual(166500)
        ->and($sale->lines[0]->invoice_discount)->toEqual(9000)
        ->and($sale->lines[1]->invoice_discount)->toEqual(9500)
        ->and($sale->lines[0]->line_total + $sale->lines[1]->line_total)->toEqual(166500);
});

it('chia giảm giá hóa đơn không bị lệch khi không chia hết', function () {
    $lines = [];
    foreach (range(1, 3) as $_) {
        $lines[] = ['type' => 'product', 'id' => bhProduct(10000)->id, 'qty' => 1];
    }

    $sale = bhSell(bhCart($lines, ['discount_type' => 'amount', 'discount_value' => 10]));

    expect($sale->lines->sum('invoice_discount'))->toEqual(10)
        ->and($sale->total)->toEqual(29990);
});

it('giảm theo hạng thành viên tự áp dụng và tắt được; chi tiêu khách tăng theo tổng hóa đơn', function () {
    $this->customer->update(['total_spent' => 2500000]); // hạng Bạc giảm 1%
    $p = bhProduct(100000);

    $with = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]], ['customer_id' => $this->customer->id]));
    expect($with->tier_name)->toBe('Bạc')
        ->and($with->tier_discount)->toEqual(1000)
        ->and($with->total)->toEqual(99000)
        ->and((float) $this->customer->fresh()->total_spent)->toEqual(2599000.0);

    $without = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]], ['customer_id' => $this->customer->id, 'apply_tier' => false]));
    expect($without->tier_discount)->toEqual(0)->and($without->total)->toEqual(100000);
});

it('bán nợ ghi công nợ cho khách; không có khách hoặc không có quyền thì từ chối', function () {
    $p = bhProduct(100000);
    $lines = [['type' => 'product', 'id' => $p->id, 'qty' => 1]];

    $sale = bhSell(bhCart($lines, ['customer_id' => $this->customer->id, 'payments' => [['method' => 'cash', 'amount' => 30000]]]));
    expect($sale->paid_total)->toEqual(30000)
        ->and($sale->debt_amount)->toEqual(70000)
        ->and((float) $this->customer->fresh()->debt_balance)->toEqual(70000.0);

    expect(fn () => bhSell(bhCart($lines, ['payments' => [['method' => 'cash', 'amount' => 30000]]])))
        ->toThrow(ValidationException::class, 'khách hàng');

    expect(fn () => bhSell(bhCart($lines, ['customer_id' => $this->customer->id, 'payments' => []]), ['allow_discount' => true, 'allow_debt' => false]))
        ->toThrow(ValidationException::class, 'ghi nợ');
});

it('không đủ tồn thì không lập hóa đơn và không trừ kho', function () {
    $p = bhProduct(10000, 1);

    expect(fn () => bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 2]])))->toThrow(ValidationException::class, 'Không đủ tồn kho');

    expect(Sale::count())->toBe(0)->and(bhStock($p))->toEqual(1.0);
});

it('cùng idempotency_key chỉ ra một hóa đơn', function () {
    $p = bhProduct(10000, 10);
    $data = bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 2]], ['idempotency_key' => 'khoa-1']);

    $first = bhSell($data);
    $second = bhSell($data);

    expect($second->id)->toBe($first->id)->and(Sale::count())->toBe(1)->and(bhStock($p))->toEqual(8.0);
});

it('dịch vụ không chọn nhân viên thì tính cho nhân viên bán; số lượng dịch vụ là số nguyên', function () {
    $sale = bhSell(bhCart([['type' => 'service', 'id' => $this->svc->id, 'qty' => 1]]));
    expect($sale->lines->first()->staff_id)->toBe($this->cashier->id);

    expect(fn () => bhSell(bhCart([['type' => 'service', 'id' => $this->svc->id, 'qty' => 1.5, 'staff_id' => $this->staff->id]])))
        ->toThrow(ValidationException::class, 'số nguyên');
});

it('không có quyền giảm giá thì không giảm được', function () {
    $p = bhProduct(10000);

    expect(fn () => bhSell(
        bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1, 'discount_type' => 'percent', 'discount_value' => 5]]),
        ['allow_discount' => false, 'allow_debt' => true],
    ))->toThrow(ValidationException::class, 'quyền giảm giá');
});

it('giảm giá không được vượt thành tiền, % tối đa 100', function () {
    $p = bhProduct(10000);

    expect(fn () => bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1, 'discount_type' => 'amount', 'discount_value' => 10001]])))
        ->toThrow(ValidationException::class);
    expect(fn () => bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]], ['discount_type' => 'percent', 'discount_value' => 101])))
        ->toThrow(ValidationException::class, 'tối đa 100%');
});

it('giá theo số lượng: chỉ áp dụng khi đủ số lượng tối thiểu, nếu không dùng giá bán lẻ', function () {
    $wholesale = PriceList::create(['name' => 'Giá sỉ', 'is_default' => false, 'is_active' => true]);
    $p = bhProduct(10000, null, ['qty_pricing' => true]);
    ProductPrice::create(['product_id' => $p->id, 'price_list_id' => $wholesale->id, 'price' => 8000, 'min_qty' => 10]);

    $enough = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 10, 'price_list_id' => $wholesale->id]]));
    $few = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 5, 'price_list_id' => $wholesale->id]]));

    expect($enough->lines[0]->unit_price)->toEqual(8000)->and($enough->total)->toEqual(80000)
        ->and($few->lines[0]->unit_price)->toEqual(10000)->and($few->total)->toEqual(50000);
});

it('làm tròn tổng tiền theo cài đặt cửa hàng và ghi phần làm tròn', function () {
    Setting::putJson('finance', array_replace(Setting::finance(), ['rounding_step' => 1000, 'rounding_mode' => 'nearest']));
    $p = bhProduct(99600);

    $sale = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]]));

    expect($sale->total)->toEqual(100000)->and($sale->rounding_amount)->toEqual(400);
});

it('tính thuế khi bật thuế: giá đã gồm thuế thì tách thuế ra khỏi giá', function () {
    Setting::putJson('finance', array_replace(Setting::finance(), ['tax_enabled' => true, 'prices_include_tax' => true]));
    $p = bhProduct(110000, null, ['tax_rate' => 10]);

    $sale = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]]));

    expect($sale->tax_total)->toEqual(10000)->and($sale->total)->toEqual(110000);

    Setting::putJson('finance', array_replace(Setting::finance(), ['prices_include_tax' => false]));
    $excl = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]]));
    expect($excl->tax_total)->toEqual(11000)->and($excl->total)->toEqual(121000);
});

it('sản phẩm ngừng bán hoặc chưa có giá thì không bán được', function () {
    $off = bhProduct(10000, null, ['is_active' => false]);
    $noPrice = Product::create(['code' => 'NP1', 'name' => 'Chưa giá', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'track_stock' => false]);

    expect(fn () => bhSell(bhCart([['type' => 'product', 'id' => $off->id, 'qty' => 1]])))->toThrow(ValidationException::class, 'không còn bán');
    expect(fn () => bhSell(bhCart([['type' => 'product', 'id' => $noPrice->id, 'qty' => 1]])))->toThrow(ValidationException::class, 'chưa có giá');
});

it('POS: tính tiền thử (quote) không ghi gì, thanh toán qua route tạo hóa đơn', function () {
    $p = bhProduct(20000, 10);
    $payload = bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 3]], ['payments' => [['method' => 'cash', 'amount' => 100000]]]);

    $quote = $this->actingAs($this->cashier)->postJson(route('pos.quote'), $payload)->assertOk();
    expect($quote->json('totals.total'))->toEqual(60000)->and(Sale::count())->toBe(0)->and(bhStock($p))->toEqual(10.0);

    $this->actingAs($this->cashier)->post(route('pos.store'), $payload + ['expected_total' => 60000, 'idempotency_key' => 'k-http'])
        ->assertRedirect(route('pos.index'))
        ->assertSessionHas('last_sale');

    $sale = Sale::firstOrFail();
    expect($sale->created_by)->toBe($this->cashier->id)->and($sale->change_amount)->toEqual(40000)->and(bhStock($p))->toEqual(7.0);

    // Tổng tiền trên màn hình lệch với server: không lập hóa đơn
    $this->actingAs($this->cashier)->from(route('pos.index'))->post(route('pos.store'), $payload + ['expected_total' => 1])
        ->assertSessionHasErrors('expected_total');
    expect(Sale::count())->toBe(1);
});

it('POS: tìm hàng, quét mã vạch, danh sách và xem hóa đơn', function () {
    $p = bhProduct(15000, 4, ['barcode' => '8930001']);
    $sale = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]]));

    $scan = $this->actingAs($this->cashier)->getJson(route('pos.scan', ['code' => '8930001']))->assertOk()->json();
    expect($scan['found'])->toBeTrue()->and($scan['item']['id'])->toBe($p->id)->and($scan['item']['on_hand'])->toEqual(3);
    $this->actingAs($this->cashier)->getJson(route('pos.scan', ['code' => 'khong-co']))->assertOk()->assertJsonPath('found', false);

    $names = collect($this->actingAs($this->cashier)->getJson(route('pos.lookup', ['q' => 'Gội']))->assertOk()->json())->pluck('name');
    expect($names)->toContain('Gội đầu');

    $this->actingAs($this->manager)->get(route('sales.index'))->assertOk();
    $this->actingAs($this->manager)->get(route('sales.show', $sale))->assertOk();
    $this->actingAs($this->manager)->get(route('sales.print', $sale))->assertOk();
});

/* ---------- S2: trả hàng ---------- */

function bhReturn(Sale $sale, array $items, string $method = 'cash'): SaleReturn
{
    return app(SaleReturnService::class)->create($sale, $items, $method, null, test()->manager->id);
}

it('trả một phần: nhập lại kho, hoàn tiền theo tỷ lệ và giảm chi tiêu khách', function () {
    $p = bhProduct(10000, 20);
    $sale = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 4]], ['customer_id' => $this->customer->id]));
    $this->customer->refresh();
    $spent = (float) $this->customer->total_spent;

    $return = bhReturn($sale, [['line_id' => $sale->lines->first()->id, 'quantity' => 1]]);

    expect($return->refund_total)->toBe(10000.0)
        ->and($return->cash_refund)->toBe(10000.0)
        ->and(bhStock($p))->toBe(17.0)
        ->and($sale->fresh()->status)->toBe(Sale::PARTIAL_RETURN)
        ->and($sale->fresh()->returned_total)->toBe(10000.0)
        ->and((float) $this->customer->fresh()->total_spent)->toBe($spent - 10000);
});

it('trả hết các lần: dòng cuối nhận phần dư và hóa đơn thành đã trả', function () {
    $p = bhProduct(10000, 20);
    $sale = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 3]], ['discount_type' => 'amount', 'discount_value' => 1000]));
    $line = $sale->lines->first();

    bhReturn($sale, [['line_id' => $line->id, 'quantity' => 1]]);
    bhReturn($sale->fresh(), [['line_id' => $line->id, 'quantity' => 2]]);

    expect($sale->fresh()->returned_total)->toBe($line->line_total)
        ->and($sale->fresh()->status)->toBe(Sale::RETURNED)
        ->and(bhStock($p))->toBe(20.0);
});

it('không cho trả quá số lượng đã bán', function () {
    $p = bhProduct(10000, 20);
    $sale = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 2]]));
    $id = $sale->lines->first()->id;

    bhReturn($sale, [['line_id' => $id, 'quantity' => 2]]);

    expect(fn () => bhReturn($sale->fresh(), [['line_id' => $id, 'quantity' => 1]]))->toThrow(ValidationException::class);
});

it('hóa đơn còn nợ: trả hàng trừ vào công nợ trước', function () {
    $p = bhProduct(10000, 20);
    $sale = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 3]], [
        'customer_id' => $this->customer->id, 'payments' => [['method' => 'cash', 'amount' => 10000]],
    ]));
    expect($sale->debt_amount)->toBe(20000.0);

    $return = bhReturn($sale, [['line_id' => $sale->lines->first()->id, 'quantity' => 3]]);

    expect($return->debt_offset)->toBe(20000.0)
        ->and($return->cash_refund)->toBe(10000.0)
        ->and(app(CustomerService::class)->debtBalance($this->customer->id))->toBe(0.0);
});

it('chỉ người có quyền trả hàng mới vào được màn trả', function () {
    $p = bhProduct(10000, 5);
    $sale = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]]));

    $this->actingAs($this->cashier)->get(route('sales.return', $sale))->assertForbidden();
    $this->actingAs($this->manager)->get(route('sales.return', $sale))->assertOk();
});

it('gửi lại cùng idempotency_key không tạo phiếu trả thứ hai', function () {
    $p = bhProduct(10000, 5);
    $sale = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 2]]));
    $body = ['items' => [['line_id' => $sale->lines->first()->id, 'quantity' => 1]], 'method' => 'cash', 'idempotency_key' => 'abc-123'];

    $this->actingAs($this->manager)->post(route('sales.return.store', $sale), $body)->assertRedirect();
    $this->actingAs($this->manager)->post(route('sales.return.store', $sale), $body)->assertRedirect();

    expect(SaleReturn::count())->toBe(1)->and(bhStock($p))->toBe(4.0);
});

/* ---------- S3: bán gói trong giỏ ---------- */

function bhPackage(float $price = 600000, array $over = []): ServicePackage
{
    $pkg = ServicePackage::create($over + [
        'code' => 'GOI-B'.random_int(100, 99999), 'type' => 'course', 'name' => 'Liệu trình gội 10 buổi', 'price' => $price,
        'sale_commission_type' => 'percent', 'sale_commission_value' => 5, 'is_active' => true,
    ]);
    $pkg->items()->create(['service_id' => test()->svc->id, 'quantity' => 10]);

    return $pkg;
}

it('bán gói trong hóa đơn: cấp gói cho khách, chi tiêu chỉ tính một lần theo hóa đơn', function () {
    $pkg = bhPackage(600000);
    $sale = bhSell(bhCart([['type' => 'package', 'id' => $pkg->id, 'qty' => 1]], [
        'customer_id' => $this->customer->id, 'payments' => [['method' => 'cash', 'amount' => 400000]],
    ]));

    $line = $sale->lines->first();
    $owned = CustomerPackage::where('customer_id', $this->customer->id)->get();

    expect($owned)->toHaveCount(1)
        ->and($owned->first()->sale_id)->toBe($sale->id)
        ->and($line->customer_package_id)->toBe($owned->first()->id)
        ->and($sale->debt_amount)->toBe(200000.0)
        ->and($owned->first()->debt_amount)->toBe(0.0)
        ->and((float) $this->customer->fresh()->total_spent)->toBe(600000.0)
        ->and((float) $this->customer->fresh()->debt_balance)->toBe(200000.0);
});

it('giảm giá hóa đơn được tính vào giá gói đã cấp', function () {
    $pkg = bhPackage(600000);
    $sale = bhSell(bhCart([['type' => 'package', 'id' => $pkg->id, 'qty' => 1]], [
        'customer_id' => $this->customer->id, 'discount_type' => 'amount', 'discount_value' => 100000,
    ]));

    expect((float) CustomerPackage::first()->price)->toBe(500000.0)
        ->and($sale->total)->toBe(500000.0);
});

it('bán gói cần có khách và mỗi dòng chỉ một gói', function () {
    $pkg = bhPackage();

    expect(fn () => bhSell(bhCart([['type' => 'package', 'id' => $pkg->id, 'qty' => 1]])))->toThrow(ValidationException::class);
    expect(fn () => bhSell(bhCart([['type' => 'package', 'id' => $pkg->id, 'qty' => 2]], ['customer_id' => $this->customer->id])))->toThrow(ValidationException::class);
});

it('gói bán qua hóa đơn: dòng gói không trả hàng được; hủy ở trang Gói của khách, hóa đơn giữ nguyên', function () {
    $pkg = bhPackage(600000);
    $sale = bhSell(bhCart([['type' => 'package', 'id' => $pkg->id, 'qty' => 1]], ['customer_id' => $this->customer->id]));
    $owned = CustomerPackage::first();
    expect(fn () => bhReturn($sale, [['line_id' => $sale->lines->first()->id, 'quantity' => 1]]))->toThrow(ValidationException::class);

    $svc = app(PackageService::class);
    $svc->consume($owned->id, $owned->items[0]->id, $this->manager->id, 2, $this->manager->id);
    $svc->cancel($owned->id, 400000, 'cash', 'Khách chuyển nhà, hoàn phần chưa dùng', $this->manager->id);

    $owned->refresh();
    $sale->refresh();
    expect($owned->status())->toBe(CustomerPackage::CANCELLED)
        ->and($owned->refund_amount)->toBe(400000.0)
        ->and((float) $this->customer->fresh()->total_spent)->toBe(0.0)   // hóa đơn cộng 600.000, hủy gói trừ đúng giá gói
        ->and($sale->total)->toBe(600000.0)->and($sale->status)->toBe('completed')
        ->and(fn () => $svc->cancel($owned->id, 0, null, 'Lần hai', $this->manager->id))->toThrow(ValidationException::class);
});

it('gói bán trong hóa đơn lùi ngày: ngày mua và hạn dùng tính theo ngày hóa đơn', function () {
    $pkg = bhPackage(600000, ['validity_days' => 30]);
    $soldAt = now()->subDays(10)->setTime(9, 0);
    bhSell(bhCart([['type' => 'package', 'id' => $pkg->id, 'qty' => 1]], [
        'customer_id' => $this->customer->id, 'sold_at' => $soldAt->format('Y-m-d\\TH:i'),
    ]), ['allow_discount' => true, 'allow_debt' => true, 'allow_backdate' => true]);

    $owned = CustomerPackage::first();
    expect($owned->purchased_at->format('Y-m-d H:i'))->toBe($soldAt->format('Y-m-d H:i'))
        ->and($owned->expires_at->format('Y-m-d'))->toBe($soldAt->copy()->addDays(30)->format('Y-m-d'));
});

it('gợi ý gói khách đang có khi chọn khách ở POS', function () {
    $pkg = bhPackage();
    bhSell(bhCart([['type' => 'package', 'id' => $pkg->id, 'qty' => 1]], ['customer_id' => $this->customer->id]));

    $this->actingAs($this->cashier)->getJson(route('pos.customer_packages', $this->customer))
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Liệu trình gội 10 buổi')
        ->assertJsonPath('0.days_left', null)->assertJsonPath('0.remaining', 10);
    $this->actingAs($this->cashier)->getJson(route('pos.lookup', ['type' => 'package']))->assertOk()->assertJsonPath('0.type', 'package')
        ->assertJsonPath('0.validity_label', null);
});

it('POS: thẻ gói có nhãn hạn dùng; hồ sơ khách có hạn và số buổi còn của từng gói', function () {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(10, 0));
    $pkg = bhPackage(600000, ['validity_months' => 1]);
    bhSell(bhCart([['type' => 'package', 'id' => $pkg->id, 'qty' => 1]], ['customer_id' => $this->customer->id]));

    $this->actingAs($this->cashier)->getJson(route('pos.lookup', ['type' => 'package']))->assertOk()->assertJsonPath('0.validity_label', '1 tháng');
    $this->actingAs($this->cashier)->getJson(route('pos.customer_profile', $this->customer))->assertOk()
        ->assertJsonPath('packages.0.expires_on', '2027-01-16')
        ->assertJsonPath('packages.0.days_left', 31)
        ->assertJsonPath('packages.0.remaining', 10);
});

/* ---------- Giao diện POS mới (12/2026) ---------- */

it('đổi ngày giờ hóa đơn: cần quyền, không cho tương lai', function () {
    $p = bhProduct(10000);
    $yesterday = now()->subDay()->setTime(15, 30)->format('Y-m-d\\TH:i');

    expect(fn () => bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]], ['sold_at' => $yesterday])))
        ->toThrow(ValidationException::class, 'không có quyền');

    $sale = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]], ['sold_at' => $yesterday]), ['allow_backdate' => true]);
    expect($sale->sold_at->format('Y-m-d H:i'))->toBe(now()->subDay()->format('Y-m-d').' 15:30');

    expect(fn () => bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]], ['sold_at' => now()->addDay()->format('Y-m-d\\TH:i')]), ['allow_backdate' => true]))
        ->toThrow(ValidationException::class, 'tương lai');

    // Gửi đúng giờ hiện tại thì không cần quyền
    $now = bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]], ['sold_at' => now()->format('Y-m-d\\TH:i')]));
    expect($now->exists)->toBeTrue();
});

it('tab Tất cả khi chưa gõ: mặt hàng vừa bán đứng đầu', function () {
    bhProduct(10000);
    $p = bhProduct(20000);
    bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 1]]));
    bhSell(bhCart([['type' => 'service', 'id' => $this->svc->id, 'qty' => 1]]));

    $rows = $this->actingAs($this->cashier)->getJson(route('pos.lookup', ['type' => 'all']))->assertOk()->json();
    expect($rows[0]['type'])->toBe('service')
        ->and($rows[1]['id'])->toBe($p->id)
        ->and($rows[1])->toHaveKey('prices');
});

it('lọc riêng combo và liệu trình', function () {
    bhPackage(); // liệu trình
    bhPackage(300000, ['type' => 'combo', 'name' => 'Combo gội 5 lần']);

    $this->actingAs($this->cashier)->getJson(route('pos.lookup', ['type' => 'combo']))->assertOk()
        ->assertJsonCount(1)->assertJsonPath('0.kind', 'combo');
    $this->actingAs($this->cashier)->getJson(route('pos.lookup', ['type' => 'course']))->assertOk()
        ->assertJsonCount(1)->assertJsonPath('0.kind', 'course');
});

it('hồ sơ khách ở POS có hóa đơn gần đây', function () {
    $p = bhProduct(10000);
    bhSell(bhCart([['type' => 'product', 'id' => $p->id, 'qty' => 2]], ['customer_id' => $this->customer->id]));

    $this->actingAs($this->cashier)->getJson(route('pos.customer_profile', $this->customer))->assertOk()
        ->assertJsonPath('customer.name', 'Lan')
        ->assertJsonPath('orders_count', 1)
        ->assertJsonCount(1, 'sales');
});

it('tìm khách theo 4 số cuối điện thoại: khách có SĐT kết thúc bằng số đó lên đầu', function () {
    Customer::create(['code' => 'KH-B2', 'name' => 'An', 'phone' => '0945671234']);

    $this->actingAs($this->cashier)->getJson(route('pos.customers', ['q' => '4567']))->assertOk()
        ->assertJsonCount(2)->assertJsonPath('0.name', 'Lan');
});

it('thêm khách ở ô tìm khách: trả về như một dòng gợi ý để chọn luôn vào đơn, SĐT không bắt buộc nhưng đúng 10 số và không trùng', function () {
    $row = $this->actingAs($this->cashier)->postJson(route('pos.customers.store'), ['name' => 'Nguyễn Hoa', 'phone' => '0912.345.678'])
        ->assertCreated()->assertJsonPath('name', 'Nguyễn Hoa')->assertJsonPath('phone', '0912345678')->json();

    // Cùng dạng dữ liệu với kết quả tìm khách, có đủ hạng để tính giảm giá
    $found = $this->getJson(route('pos.customers', ['q' => '0912345678']))->assertOk()->assertJsonCount(1)->json('0');
    expect($found)->toBe($row)->and($row['tier']['name'])->not->toBeEmpty();

    // Bán được ngay cho khách vừa thêm
    $sale = bhSell(bhCart([['type' => 'product', 'id' => bhProduct(10000)->id, 'qty' => 1]], ['customer_id' => $row['id']]));
    expect($sale->customer_id)->toBe($row['id']);

    $this->postJson(route('pos.customers.store'), ['name' => 'Hoa 2', 'phone' => '0912345678'])->assertStatus(422)->assertJsonValidationErrors('phone');
    $this->postJson(route('pos.customers.store'), ['name' => 'Thiếu số', 'phone' => '09123'])->assertStatus(422)->assertJsonValidationErrors('phone');
    $this->postJson(route('pos.customers.store'), ['name' => ' ', 'phone' => '0912345679'])->assertStatus(422)->assertJsonValidationErrors('name');
    expect(Customer::count())->toBe(2);

    $this->postJson(route('pos.customers.store'), ['name' => 'Không số', 'phone' => ''])->assertCreated()->assertJsonPath('phone', null);
});

it('thêm khách ở trang Bán hàng lưu đủ thông tin và ảnh như trang Khách hàng', function () {
    $this->actingAs($this->cashier)->post(route('pos.customers.store'), [
        'name' => 'Nguyễn Hoa', 'gender' => 'female', 'phone' => '0912345678', 'birth_year' => '1990', 'occupation' => 'Giáo viên',
        'address' => '12 Lê Lợi', 'note' => 'Da nhạy cảm', 'avatar_preset' => 'a03', 'remove_avatar' => '0',
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('name', 'Nguyễn Hoa');

    $c = Customer::where('phone', '0912345678')->firstOrFail();
    expect($c->only(['gender', 'occupation', 'address', 'note', 'avatar']))->toBe([
        'gender' => 'female', 'occupation' => 'Giáo viên', 'address' => '12 Lê Lợi', 'note' => 'Da nhạy cảm', 'avatar' => 'preset:a03',
    ])->and((int) $c->birth_year)->toBe(1990)->and($c->code)->toStartWith('KH-');

    $this->postJson(route('pos.customers.store'), ['name' => 'Bé', 'birth_date' => now()->addDay()->toDateString()])
        ->assertStatus(422)->assertJsonValidationErrors('birth_date');
});

it('thêm nhanh khách cần cả quyền bán hàng và quyền thêm khách', function () {
    $data = ['name' => 'Hoa', 'phone' => '0912345678'];
    $this->actingAs($this->cashier)->get(route('pos.index'))->assertInertia(fn ($page) => $page->has('customerForm.avatarPresets')->has('customerForm.occupations')->where('customerForm.defaultGender', null));

    $seller = bhUser(null)->givePermissionTo('sales.pos'); // chỉ bán hàng
    $this->actingAs($seller)->get(route('pos.index'))->assertInertia(fn ($page) => $page->where('customerForm', null));
    $this->actingAs($seller)->postJson(route('pos.customers.store'), $data)->assertForbidden();

    $receptionist = bhUser(null)->givePermissionTo('customers.create'); // chỉ thêm khách
    $this->actingAs($receptionist)->postJson(route('pos.customers.store'), $data)->assertForbidden();
    expect(Customer::where('phone', '0912345678')->exists())->toBeFalse();
});

it('màn Bán hàng: mỗi nhóm thao tác đếm giới hạn riêng, quét và tìm nhiều không chặn nút Thanh toán', function () {
    $limits = collect(app('router')->getRoutes()->getRoutesByName())
        ->filter(fn ($route, $name) => str_starts_with($name, 'pos.') && $name !== 'pos.index')
        ->map(fn ($route) => collect($route->gatherMiddleware())->first(fn ($m) => str_starts_with((string) $m, 'throttle:')));

    expect($limits)->not->toBeEmpty();
    $limits->each(fn ($limit, $name) => expect($limit)->toMatch('/^throttle:\d+,1,pos-[a-z-]+$/', $name));
    expect($limits->reject(fn ($limit, $name) => $name === 'pos.store')->all())->not->toContain($limits['pos.store']);
});

/* ---------- Sửa giá khi bán ---------- */

function bhAllowPrice(): void
{
    SalesSettings::put(['edit_price' => true]);
}

it('sửa giá: phải bật ở Cài đặt bán hàng và có quyền giảm giá', function () {
    $cart = ['sold_by' => $this->cashier->id, 'lines' => [['type' => 'service', 'id' => $this->svc->id, 'qty' => 1, 'price' => 40000]]];

    // Đang tắt: không nhận giá sửa, kể cả thanh toán
    $this->actingAs($this->cashier)->get(route('pos.index'))->assertInertia(fn ($page) => $page->where('canEditPrice', false));
    $this->postJson(route('pos.quote'), $cart)->assertStatus(422)->assertJsonValidationErrors('lines.0.price');
    $this->post(route('pos.store'), $cart + ['payments' => [['method' => 'cash', 'amount' => 40000]]])->assertSessionHasErrors('lines.0.price');
    expect(Sale::count())->toBe(0);

    bhAllowPrice();
    $this->get(route('pos.index'))->assertInertia(fn ($page) => $page->where('canEditPrice', true));
    $this->postJson(route('pos.quote'), $cart)->assertOk()
        ->assertJsonPath('lines.0.unit_price', 40000)->assertJsonPath('lines.0.list_price', 50000)->assertJsonPath('totals.total', 40000);

    // Bật rồi nhưng không có quyền giảm giá
    $seller = bhUser(null)->givePermissionTo('sales.pos');
    $this->actingAs($seller)->get(route('pos.index'))->assertInertia(fn ($page) => $page->where('canEditPrice', false));
    $this->postJson(route('pos.quote'), $cart)->assertStatus(422)->assertJsonValidationErrors('lines.0.price');
    // Gửi đúng giá gốc thì không phải là sửa giá
    $cart['lines'][0]['price'] = 50000;
    $this->postJson(route('pos.quote'), $cart)->assertOk()->assertJsonPath('lines.0.list_price', null);
});

it('sửa giá: hóa đơn ghi giá bán và giá gốc, danh mục giữ nguyên, hoa hồng và giảm giá tính trên giá mới', function () {
    bhAllowPrice();
    $p = bhProduct(20000, 10);

    $this->actingAs($this->cashier)->post(route('pos.store'), [
        'sold_by' => $this->cashier->id,
        'lines' => [
            ['type' => 'product', 'id' => $p->id, 'qty' => 2, 'price' => 15000, 'discount_type' => 'percent', 'discount_value' => 10],
            ['type' => 'service', 'id' => $this->svc->id, 'qty' => 1, 'price' => 80000],
            ['type' => 'service', 'id' => $this->svc->id, 'qty' => 1],
        ],
        'payments' => [['method' => 'cash', 'amount' => 157000]],
        'expected_total' => 157000,
    ])->assertSessionDoesntHaveErrors();

    $sale = Sale::with('lines')->firstOrFail();
    [$a, $b, $c] = $sale->lines->all();
    expect($sale->total)->toBe(157000.0)
        ->and([$a->unit_price, $a->list_price, $a->line_total])->toBe([15000.0, 20000.0, 27000.0])
        ->and([$b->unit_price, $b->list_price, $b->commission_amount])->toBe([80000.0, 50000.0, 8000.0])
        ->and([$c->unit_price, $c->list_price])->toBe([50000.0, null])
        ->and((float) ProductPrice::where('product_id', $p->id)->value('price'))->toBe(20000.0)
        ->and((float) $this->svc->refresh()->price)->toBe(50000.0);

    $detail = app(SaleService::class)->detail($sale);
    expect(array_column($detail['lines'], 'list_price'))->toBe([20000.0, 50000.0, null]);

    // Trả hàng hoàn theo số tiền khách đã trả
    expect(bhReturn($sale, [['line_id' => $a->id, 'quantity' => 1]])->refund_total)->toBe(13500.0);
});

it('sửa giá gói: gói của khách ghi đúng số khách trả, cả khi cao hơn giá gói', function (float $price, float $list, float $discount) {
    bhAllowPrice();
    $this->actingAs($this->cashier)->post(route('pos.store'), [
        'sold_by' => $this->cashier->id, 'customer_id' => $this->customer->id, 'apply_tier' => false,
        'lines' => [['type' => 'package', 'id' => bhPackage(600000)->id, 'qty' => 1, 'price' => $price]],
        'payments' => [['method' => 'cash', 'amount' => $price]],
    ])->assertSessionDoesntHaveErrors();

    $owned = CustomerPackage::firstOrFail();
    expect([(float) $owned->price, (float) $owned->list_price, (float) $owned->discount_amount])->toBe([$price, $list, $discount])
        ->and((float) $this->customer->refresh()->total_spent)->toBe($price);
})->with([
    'thấp hơn' => [500000.0, 600000.0, 100000.0],
    'cao hơn' => [700000.0, 700000.0, 0.0],
]);

it('sửa giá: không nhận giá âm hoặc chữ', function (mixed $price) {
    bhAllowPrice();
    $this->actingAs($this->cashier)->postJson(route('pos.quote'), [
        'sold_by' => $this->cashier->id, 'lines' => [['type' => 'service', 'id' => $this->svc->id, 'qty' => 1, 'price' => $price]],
    ])->assertStatus(422)->assertJsonValidationErrors('lines.0.price');
})->with([-1, 'abc']);

it('tính tiền: đơn nhiều dòng không thêm truy vấn', function () {
    $line = fn (string $type, int $id) => ['type' => $type, 'id' => $id, 'qty' => 1, 'staff_id' => $this->staff->id];
    $count = function (array $lines): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(SaleService::class)->quote(bhCart($lines, ['customer_id' => $this->customer->id]));
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $one = [$line('product', bhProduct(1000)->id), $line('service', $this->svc->id), $line('package', bhPackage(600000)->id)];
    $many = [...$one, ...array_map(fn () => $line('product', bhProduct(1000)->id), range(1, 10)), $line('service', $this->svc->id), $line('package', bhPackage(500000)->id)];

    $count($one); // lần đầu nạp cài đặt vào bộ nhớ đệm
    expect($count($many))->toBe($count($one));
});

it('tên sản phẩm dài hơn cột trên hóa đơn vẫn bán được', function () {
    $sale = bhSell(bhCart([['type' => 'product', 'id' => bhProduct(1000, null, ['name' => str_repeat('Á', 200)])->id, 'qty' => 1]]));
    expect(mb_strlen($sale->lines->first()->item_name))->toBe(150);
});
