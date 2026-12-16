<?php

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Customers\Models\Customer;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleReturnService;
use App\Modules\Sales\Services\SaleSearch;
use App\Modules\Sales\Services\SaleService;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00'));
    $this->artisan('pos:sync');
    $this->manager = ssUser('manager');
    $this->cashier = ssUser('cashier');
    $this->lan = ssUser(null, 'Lan');
    $this->mai = Customer::create(['code' => 'KH-S1', 'name' => 'Mai', 'phone' => '0901234567']);
    $this->hoa = Customer::create(['code' => 'KH-S2', 'name' => 'Hoa', 'phone' => '0907654321']);
    $cat = Category::create(['name' => 'Tạp hóa', 'is_active' => true]);
    $this->rice = ssProduct('Gạo ST25', 20000, $cat->id);
    $this->soap = ssProduct('Xà phòng', 15000, $cat->id);
    $svcCat = ServiceCategory::create(['name' => 'Tóc', 'is_active' => true]);
    $this->svc = Service::create([
        'code' => 'DV-S1', 'name' => 'Gội đầu', 'price' => 50000, 'commission_type' => 'amount', 'commission_value' => 0,
        'is_active' => true, 'service_category_id' => $svcCat->id,
    ]);

    // Hôm qua: Lan bán gạo cho Mai (chuyển khoản)
    $this->s1 = ssSell($this->lan, [['type' => 'product', 'id' => $this->rice->id, 'qty' => 2]], [
        'customer_id' => $this->mai->id, 'sold_at' => '2026-12-11T09:00', 'payments' => [['method' => 'transfer', 'amount' => 40000]],
    ]);
    // Hôm nay: thu ngân bán gạo + gội cho Hoa, nợ 30.000
    $this->s2 = ssSell($this->cashier, [
        ['type' => 'product', 'id' => $this->rice->id, 'qty' => 1],
        ['type' => 'service', 'id' => $this->svc->id, 'qty' => 1],
    ], ['customer_id' => $this->hoa->id, 'payments' => [['method' => 'cash', 'amount' => 40000]]]);
    // Hôm nay: Lan bán xà phòng cho khách lẻ, rồi khách trả 1
    $this->s3 = ssSell($this->lan, [['type' => 'product', 'id' => $this->soap->id, 'qty' => 3]]);
    app(SaleReturnService::class)->create($this->s3, [['line_id' => $this->s3->lines->first()->id, 'quantity' => 1]], 'cash', null, $this->manager->id);
});

function ssUser(?string $role, string $name = 'NV'): User
{
    $u = User::factory()->create(['name' => $name]);
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

function ssProduct(string $name, float $price, int $categoryId): Product
{
    static $n = 0;
    $n++;
    $p = Product::create([
        'code' => 'SS'.$n, 'name' => $name, 'category_id' => $categoryId,
        'unit_id' => Unit::where('is_default', true)->value('id'), 'track_stock' => false, 'cost_price' => 10000,
    ]);
    ProductPrice::create(['product_id' => $p->id, 'price_list_id' => PriceList::where('is_default', true)->value('id'), 'price' => $price, 'min_qty' => null]);

    return $p;
}

function ssSell(User $seller, array $lines, array $over = []): Sale
{
    $data = $over + ['sold_by' => $seller->id, 'lines' => $lines, 'payments' => [['method' => 'cash', 'amount' => 10000000]]];

    return app(SaleService::class)->checkout($data, $seller->id, ['allow_discount' => true, 'allow_debt' => true, 'allow_backdate' => true]);
}

/** Mã hóa đơn khớp bộ lọc (tham số như trên địa chỉ trang). */
function ssCodes(array $input): array
{
    $search = app(SaleSearch::class);

    return $search->query(SaleSearch::normalize($input))->orderBy('id')->pluck('code')->all();
}

it('chuẩn hóa tham số: giá trị sai bị bỏ qua, mặc định là hôm nay', function () {
    $f = SaleSearch::normalize(['period' => 'xyz', 'seller' => 'abc', 'customer' => '-1', 'item' => 'product:x', 'type' => 'gift', 'method' => 'bitcoin', 'status' => 'lost', 'sort' => 'name', 'q' => ['mảng']]);

    expect($f['period_key'])->toBe('today')
        ->and([$f['seller'], $f['customer'], $f['item'], $f['type'], $f['method'], $f['status'], $f['q']])->toBe([null, null, null, null, null, null, ''])
        ->and($f['sort'])->toBe('new');

    $f = SaleSearch::normalize(['period' => 'all', 'customer' => 'walkin', 'item' => 'service:7', 'seller' => '3']);
    expect($f['period'])->toBeNull()->and($f['customer'])->toBe('walkin')->and($f['item'])->toBe(['type' => 'service', 'id' => 7])->and($f['seller'])->toBe(3);
});

it('lọc theo kỳ, nhân viên, khách, khách lẻ, mặt hàng, loại, thanh toán, trạng thái và tìm theo mã / SĐT', function () {
    [$a, $b, $c] = [$this->s1->code, $this->s2->code, $this->s3->code];

    expect(ssCodes([]))->toBe([$b, $c])                                         // mặc định hôm nay
        ->and(ssCodes(['period' => 'yesterday']))->toBe([$a])
        ->and(ssCodes(['period' => 'all']))->toBe([$a, $b, $c])
        ->and(ssCodes(['period' => 'all', 'seller' => $this->lan->id]))->toBe([$a, $c])
        ->and(ssCodes(['period' => 'all', 'customer' => $this->mai->id]))->toBe([$a])
        ->and(ssCodes(['period' => 'all', 'customer' => 'walkin']))->toBe([$c])
        ->and(ssCodes(['period' => 'all', 'item' => 'product:'.$this->rice->id]))->toBe([$a, $b])
        ->and(ssCodes(['period' => 'all', 'type' => 'service']))->toBe([$b])
        ->and(ssCodes(['period' => 'all', 'method' => 'transfer']))->toBe([$a])
        ->and(ssCodes(['period' => 'all', 'status' => 'debt']))->toBe([$b])
        ->and(ssCodes(['period' => 'all', 'status' => 'returned']))->toBe([$c])
        ->and(ssCodes(['period' => 'all', 'q' => $b]))->toBe([$b])
        ->and(ssCodes(['period' => 'all', 'q' => '4321']))->toBe([$b])           // 4 số cuối SĐT của Hoa
        ->and(ssCodes(['period' => 'all', 'seller' => $this->lan->id, 'item' => 'product:'.$this->soap->id]))->toBe([$c]);
});

it('số tổng và mặt hàng đã bán theo bộ lọc, đã trừ hàng trả; lãi chỉ khi có quyền giá vốn', function () {
    $search = app(SaleSearch::class);
    $today = SaleSearch::normalize([]);

    expect($search->summary($today))->toEqual(['count' => 2, 'total' => 115000.0, 'paid' => 85000.0, 'debt' => 30000.0, 'returned' => 15000.0]);

    $items = collect($search->items(SaleSearch::normalize(['period' => 'all']), true))->keyBy('name');
    expect($items['Gạo ST25'])->toMatchArray(['qty' => 3.0, 'invoices' => 2, 'revenue' => 60000.0, 'profit' => 30000.0])
        ->and($items['Xà phòng'])->toMatchArray(['qty' => 2.0, 'invoices' => 1, 'revenue' => 30000.0, 'profit' => 10000.0])
        ->and($items['Gội đầu'])->toMatchArray(['qty' => 1.0, 'revenue' => 50000.0, 'profit' => 50000.0])
        ->and($items->keys()->all())->toBe(['Gạo ST25', 'Gội đầu', 'Xà phòng']);   // doanh thu cao nhất trước

    // Lan bán được gì (mọi ngày): chỉ dòng của Lan
    $lan = collect($search->items(SaleSearch::normalize(['period' => 'all', 'seller' => (string) $this->lan->id]), false));
    expect($lan->pluck('qty', 'name')->all())->toEqual(['Gạo ST25' => 2, 'Xà phòng' => 2])
        ->and($lan->first()['profit'])->toBeNull();
});

it('trang Hóa đơn: quản lý xem tab Mặt hàng và lọc nhân viên; thu ngân thì không', function () {
    $this->actingAs($this->manager)->get(route('sales.index', ['period' => 'all', 'seller' => $this->lan->id, 'customer' => $this->mai->id, 'tab' => 'items']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Sales/Index', false)
            ->where('tab', 'items')
            ->where('filters.seller', $this->lan->id)
            ->where('labels.seller', 'Lan')
            ->where('labels.customer.name', 'Mai')
            ->where('summary.count', 1)
            ->has('items.data', 1)
            ->where('items.data.0.name', 'Gạo ST25')
            ->where('sales', null)
            ->has('options.staff'));

    $this->actingAs($this->manager)->get(route('sales.index', ['period' => 'all', 'item' => 'product:'.$this->soap->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('labels.item', 'Xà phòng')
            ->has('sales.data', 1)
            ->where('sales.data.0.items', ['Xà phòng'])
            ->where('sales.data.0.methods.0.label', 'Tiền mặt'));

    // Thu ngân: không có tab Mặt hàng, bỏ qua lọc nhân viên
    $this->actingAs($this->cashier)->get(route('sales.index', ['period' => 'all', 'seller' => $this->lan->id, 'tab' => 'items']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'invoices')
            ->where('filters.seller', null)
            ->where('can.report', false)
            ->where('options.staff', [])
            ->has('sales.data', 3)
            ->where('items', null));
});

it('gợi ý ô lọc và xem nhanh hóa đơn; người không có quyền thì bị chặn', function () {
    $this->actingAs($this->cashier)->getJson(route('sales.lookup', ['kind' => 'customer', 'q' => 'Mai']))
        ->assertOk()->assertJsonPath('0.name', 'Mai');
    $this->actingAs($this->cashier)->getJson(route('sales.lookup', ['kind' => 'item', 'q' => 'gạo']))
        ->assertOk()->assertJsonPath('0.key', 'product:'.$this->rice->id);
    $this->actingAs($this->cashier)->getJson(route('sales.lookup', ['kind' => 'item', 'q' => '']))->assertOk()->assertExactJson([]);

    $this->actingAs($this->cashier)->getJson(route('sales.preview', $this->s3))
        ->assertOk()
        ->assertJsonPath('sale.code', $this->s3->code)
        ->assertJsonPath('can_return', false)
        ->assertJsonCount(1, 'returns');
    $this->actingAs($this->manager)->getJson(route('sales.preview', $this->s3))->assertJsonPath('can_return', true);

    $nobody = ssUser(null);
    $this->actingAs($nobody)->getJson(route('sales.lookup', ['kind' => 'item', 'q' => 'gạo']))->assertForbidden();
    $this->actingAs($nobody)->getJson(route('sales.preview', $this->s1))->assertForbidden();
});
