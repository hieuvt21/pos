<?php

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Core\Support\Period;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Inventory\Support\StockAlerts;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Reports\Services\StoreOverview;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleReturnService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServicePackage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11 10:15:00'));
    $this->artisan('pos:sync');
    $this->manager = chUser('manager');
    $this->cashier = chUser('cashier');
    $this->staff = chUser(null);
    $this->customer = Customer::create(['code' => 'KH-C1', 'name' => 'Lan', 'phone' => '0901234567']);
    $this->category = Category::create(['name' => 'Gạo', 'is_active' => true]);
    $svcCat = ServiceCategory::create(['name' => 'Tóc', 'is_active' => true]);
    $this->svc = Service::create([
        'code' => 'DV-C1', 'name' => 'Gội đầu', 'price' => 50000, 'commission_type' => 'amount', 'commission_value' => 5000,
        'is_active' => true, 'service_category_id' => $svcCat->id,
    ]);
    $this->rice = chProduct(20000, 10);
});

function chUser(?string $role): User
{
    $u = User::factory()->create();
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

function chProduct(float $price, ?float $stock = null, array $over = []): Product
{
    static $n = 0;
    $n++;
    $t = test();
    $product = Product::create($over + [
        'code' => 'CH'.$n, 'name' => 'Gạo '.$n, 'category_id' => $t->category->id,
        'unit_id' => Unit::where('is_default', true)->value('id'), 'track_stock' => $stock !== null, 'cost_price' => 12000,
    ]);
    ProductPrice::create(['product_id' => $product->id, 'price_list_id' => PriceList::where('is_default', true)->value('id'), 'price' => $price, 'min_qty' => null]);
    if ($stock > 0) {
        app(StockService::class)->receive($product->id, $stock, null, 'opening');
    }

    return $product;
}

function chSell(array $lines, array $over = []): Sale
{
    $data = $over + ['sold_by' => test()->cashier->id, 'lines' => $lines, 'payments' => [['method' => 'cash', 'amount' => 10000000]]];

    return app(SaleService::class)->checkout($data, test()->cashier->id, ['allow_discount' => true, 'allow_debt' => true, 'allow_backdate' => true]);
}

/**
 * Hôm qua: 1 gạo (20.000) cho khách. Hôm nay: 2 gạo + 1 gội (90.000) cho khách, trả lại 1 gạo (20.000),
 * bán trực tiếp 1 gói 300.000 (thu 100.000 chuyển khoản, nợ 200.000).
 */
function chScenario(): void
{
    $t = test();
    chSell([['type' => 'product', 'id' => $t->rice->id, 'qty' => 1]], ['customer_id' => $t->customer->id, 'sold_at' => '2026-12-10T15:00']);
    $sale = chSell([
        ['type' => 'product', 'id' => $t->rice->id, 'qty' => 2],
        ['type' => 'service', 'id' => $t->svc->id, 'qty' => 1, 'staff_id' => $t->staff->id],
    ], ['customer_id' => $t->customer->id]);
    app(SaleReturnService::class)->create($sale, [['line_id' => $sale->lines->firstWhere('type', 'product')->id, 'quantity' => 1]], 'cash', null, $t->manager->id);

    $tpl = ServicePackage::create([
        'code' => 'GOI-C1', 'type' => 'combo', 'name' => 'Combo gội', 'price' => 300000,
        'sale_commission_type' => 'amount', 'sale_commission_value' => 15000, 'is_active' => true,
    ]);
    $tpl->items()->create(['service_id' => $t->svc->id, 'quantity' => 10]);
    app(PackageService::class)->issue([
        'customer_id' => $t->customer->id, 'service_package_id' => $tpl->id, 'sold_by' => $t->manager->id,
        'paid_amount' => 100000, 'payment_method' => 'transfer', 'created_by' => $t->manager->id,
    ]);
}

it('kỳ báo cáo: các mốc có sẵn, kỳ so sánh và tự sửa tham số sai', function () {
    $now = CarbonImmutable::parse('2026-03-31 09:00');
    $p = fn (...$a) => Period::make(...[...$a, ...array_fill(0, 3 - count($a), null), $now])->toArray();

    expect($p('today'))->toMatchArray(['key' => 'today', 'from' => '2026-03-31', 'to' => '2026-03-31', 'prev_from' => '2026-03-30', 'bucket' => 'hour'])
        ->and($p('yesterday'))->toMatchArray(['key' => 'yesterday', 'from' => '2026-03-30', 'to' => '2026-03-30', 'prev_from' => '2026-03-29', 'prev_to' => '2026-03-29', 'bucket' => 'hour'])
        ->and($p('7d'))->toMatchArray(['from' => '2026-03-25', 'to' => '2026-03-31', 'prev_from' => '2026-03-18', 'prev_to' => '2026-03-24', 'bucket' => 'day'])
        // Tháng này (31 ngày) so với tháng 2 (chỉ có 28 ngày)
        ->and($p('month'))->toMatchArray(['from' => '2026-03-01', 'to' => '2026-03-31', 'prev_from' => '2026-02-01', 'prev_to' => '2026-02-28'])
        ->and($p('last_month'))->toMatchArray(['from' => '2026-02-01', 'to' => '2026-02-28', 'prev_from' => '2026-01-01', 'prev_to' => '2026-01-31'])
        // Ngày đảo ngược thì đổi chỗ; kỳ trước có cùng số ngày
        ->and($p('custom', '2026-03-10', '2026-03-01'))->toMatchArray(['from' => '2026-03-01', 'to' => '2026-03-10', 'prev_from' => '2026-02-19', 'prev_to' => '2026-02-28', 'days' => 10])
        // Không quá hôm nay, tối đa 366 ngày, dài thì nhóm theo tháng
        ->and($p('custom', '2026-03-20', '2026-05-01'))->toMatchArray(['from' => '2026-03-20', 'to' => '2026-03-31'])
        ->and($p('custom', '2020-01-01', '2026-03-31'))->toMatchArray(['from' => '2025-03-31', 'days' => 366, 'bucket' => 'month'])
        // Sai định dạng thì về hôm nay
        ->and($p('custom', '2026-02-30', '2026-03-01'))->toMatchArray(['key' => 'today'])
        ->and($p('bất kỳ'))->toMatchArray(['key' => 'today']);
});

it('tổng hợp doanh thu thuần, lãi gộp, trả hàng, gói bán trực tiếp và so sánh với hôm qua', function () {
    chScenario();
    $r = app(StoreOverview::class)->report(Period::make('today'), true);

    expect($r['kpis']['revenue'])->toEqual(['value' => 370000, 'prev' => 20000])   // 90.000 + 300.000 - 20.000
        ->and($r['kpis']['orders'])->toEqual(['value' => 2, 'prev' => 1])
        ->and($r['kpis']['avg']['value'])->toEqual(195000)                          // (90.000 + 300.000) / 2
        ->and($r['kpis']['profit']['value'])->toEqual(358000)                       // 370.000 - giá vốn (24.000 - 12.000)
        ->and($r['kpis']['profit']['prev'])->toEqual(8000)
        ->and($r['kpis']['returns']['value'])->toEqual(20000)
        ->and($r['gross'])->toEqual(390000);

    expect(collect($r['mix'])->pluck('amount', 'key')->all())->toEqual(['product' => 20000, 'service' => 50000, 'package' => 300000])
        ->and(collect($r['payments']['methods'])->pluck('amount', 'key')->all())->toEqual(['transfer' => 100000, 'cash' => 90000, 'debt' => 200000])
        ->and($r['payments']['refunds'])->toEqual(20000);

    expect($r['top_products'])->toHaveCount(1)
        ->and($r['top_products'][0])->toMatchArray(['name' => $this->rice->name, 'qty' => 1.0, 'revenue' => 20000.0, 'profit' => 8000.0])
        ->and($r['top_services'][0])->toMatchArray(['name' => 'Gội đầu', 'revenue' => 50000.0])
        ->and(collect($r['top_categories'])->pluck('revenue', 'name')->all())->toEqual(['Tóc' => 50000, 'Gạo' => 20000]);

    $staff = collect($r['staff'])->keyBy('id');
    expect($staff[$this->manager->id])->toMatchArray(['revenue' => 300000.0, 'orders' => 1, 'commission' => 15000.0])
        ->and($staff[$this->staff->id])->toMatchArray(['revenue' => 50000.0, 'commission' => 5000.0])
        ->and($staff[$this->cashier->id]['revenue'])->toEqual(20000);

    expect($r['customers'])->toMatchArray(['new' => 1, 'buyers' => 1, 'returning' => 1, 'walkin_orders' => 0])
        ->and($r['customers']['top'][0])->toMatchArray(['id' => $this->customer->id, 'amount' => 370000.0]);

    // Biểu đồ theo giờ (7h-21h), phát sinh rơi vào 10h
    $series = $r['series'];
    expect($series['bucket'])->toBe('hour')
        ->and($series['labels'][0])->toBe('7h')
        ->and(end($series['labels']))->toBe('21h')
        ->and($series['revenue'][array_search('10h', $series['labels'])])->toEqual(370000)
        ->and($series['profit'][array_search('10h', $series['labels'])])->toEqual(358000);
});

it('không có quyền xem giá vốn thì không gửi lãi gộp', function () {
    chScenario();
    $r = app(StoreOverview::class)->report(Period::make('today'), false);

    expect($r['kpis'])->not->toHaveKey('profit')
        ->and($r['series']['profit'])->toBeNull()
        ->and($r['top_products'][0]['profit'])->toBeNull();
});

it('số liệu kỳ được cache, làm mới thì tính lại', function () {
    $overview = app(StoreOverview::class);
    chSell([['type' => 'product', 'id' => $this->rice->id, 'qty' => 1]]);
    expect($overview->report(Period::make('today'), true)['kpis']['revenue']['value'])->toEqual(20000);

    chSell([['type' => 'product', 'id' => $this->rice->id, 'qty' => 1]]);
    expect($overview->report(Period::make('today'), true)['kpis']['revenue']['value'])->toEqual(20000)
        ->and($overview->report(Period::make('today'), true, fresh: true)['kpis']['revenue']['value'])->toEqual(40000);
});

it('quản lý xem bản đầy đủ theo kỳ; thu ngân xem bản rút gọn của chính mình', function () {
    chScenario();

    $this->actingAs($this->manager)->get(route('dashboard', ['period' => '7d']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Reports/Store', false)
            ->where('mode', 'full')
            ->where('period.key', '7d')
            ->where('report.kpis.revenue.value', 390000)   // 7 ngày gồm cả hóa đơn hôm qua
            ->has('report.kpis.profit')
            ->has('recent', 2)
            ->has('attention.stock')
            ->has('attention.debt')
            ->missing('mine'));

    $this->actingAs($this->cashier)->get(route('dashboard'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Reports/Store', false)
            ->where('mode', 'basic')
            ->where('mine.count', 1)                          // chỉ hóa đơn hôm nay do thu ngân bán
            ->where('mine.total', 90000)
            ->missing('report')
            ->missing('period'));

    // Nút làm mới gửi header thay vì tham số trên địa chỉ
    chSell([['type' => 'product', 'id' => $this->rice->id, 'qty' => 1]]);
    $this->actingAs($this->manager)->get(route('dashboard', ['period' => '7d']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('report.kpis.revenue.value', 390000));
    $this->actingAs($this->manager)->get(route('dashboard', ['period' => '7d']), ['X-Report-Fresh' => '1'])
        ->assertInertia(fn (AssertableInertia $page) => $page->where('report.kpis.revenue.value', 410000));

    $this->actingAs(chUser(null))->get(route('dashboard'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'basic')
            ->where('recent', null)
            ->where('attention.stock', null)
            ->where('attention.debt', null));
});

it('cần chú ý: hàng hết trước, rồi sắp hết; công nợ khách nhiều nhất trước', function () {
    chProduct(10000, 5, ['name' => 'Đường', 'min_stock' => 10]);
    chProduct(10000, 0, ['name' => 'Muối']);
    chProduct(10000, 50, ['name' => 'Nước mắm', 'min_stock' => 10]);
    StockAlerts::forget();

    expect(collect(StockAlerts::items())->pluck('status', 'name')->all())->toBe(['Muối' => 'out', 'Đường' => 'low']);

    Customer::create(['code' => 'KH-C2', 'name' => 'Mai', 'phone' => '0907654321'])->forceFill(['debt_balance' => 50000])->save();
    Customer::create(['code' => 'KH-C3', 'name' => 'Hoa', 'phone' => '0907654322'])->forceFill(['debt_balance' => 120000])->save();
    $att = app(StoreOverview::class)->attention($this->manager);

    expect($att['debt']['total'])->toEqual(170000)
        ->and($att['debt']['count'])->toBe(2)
        ->and(collect($att['debt']['items'])->pluck('name')->all())->toBe(['Hoa', 'Mai'])
        ->and($att['appointments']['counts']['total'])->toBe(0);
});
