<?php

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Services\AssemblyForm;
use App\Modules\Core\Support\Features;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLineComponent;
use App\Modules\Sales\Services\CustomerPurchases;
use App\Modules\Sales\Services\SaleReturnService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Sales\Services\SalesReport;
use App\Modules\Sales\Support\SalesSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    Features::save('custom', ['assembled' => true]);
    $this->cashier = User::factory()->create();
    $this->cashier->assignRole('cashier');
    $this->manager = User::factory()->create();
    $this->manager->assignRole('manager');
    $this->retail = PriceList::where('is_default', true)->first();
    $this->category = Category::create(['name' => 'Lọc nước', 'is_active' => true]);
    $this->unit = Unit::where('is_default', true)->first();

    $this->composite = gbProduct('Cột composite', 3000000, 2000000, 5);
    $this->inox = gbProduct('Cột inox', 4500000, 3000000, 1);
    $this->valve = gbProduct('Van cơ', 900000, 500000, 10);
    $this->sand = gbProduct('Bao cát lọc', 200000, 100000, 20);
    $this->frame = gbProduct('Khung đỡ', 900000, 600000, 3);

    // Giá 9.000.000: 2 bao cát + 1 van; cột composite (+0) hoặc inox (+1.500.000); khung đỡ (+900.000) kèm 1 van dự phòng
    $this->dn = gbProduct('Hệ thống lọc DN01', 9000000, 0, null, ['is_assembled' => true, 'code' => 'DN01', 'commission_type' => 'percent', 'commission_value' => 10]);
    gbRecipe($this->dn);
    $groups = $this->dn->optionGroups()->with('options')->get();
    [$this->optComposite, $this->optInox] = $groups[0]->options->pluck('id')->all();
    [$this->optFrame, $this->optInstall] = $groups[1]->options->pluck('id')->all();
});

function gbProduct(string $name, float $price, float $cost, ?float $stock, array $over = []): Product
{
    static $n = 0;
    $n++;
    $p = Product::create($over + [
        'code' => "GB$n", 'name' => $name, 'category_id' => test()->category->id, 'unit_id' => test()->unit->id,
        'track_stock' => $stock !== null, 'cost_price' => $cost,
    ]);
    ProductPrice::create(['product_id' => $p->id, 'price_list_id' => test()->retail->id, 'price' => $price]);
    if ($stock) {
        app(StockService::class)->receive($p->id, $stock, null, 'opening');
    }

    return $p;
}

function gbRecipe(Product $dn): void
{
    $t = test();
    $form = app(AssemblyForm::class);
    [$recipe, $errors] = $form->check([
        'components' => [['product_id' => $t->sand->id, 'qty' => 2], ['product_id' => $t->valve->id, 'qty' => 1]],
        'groups' => [
            ['name' => 'Loại cột', 'required' => true, 'options' => [
                ['name' => 'Composite', 'price' => 0, 'is_default' => true, 'components' => [['product_id' => $t->composite->id, 'qty' => 1]]],
                ['name' => 'Inox', 'price' => 1500000, 'components' => [['product_id' => $t->inox->id, 'qty' => 1]]],
            ]],
            ['name' => 'Phụ kiện', 'multiple' => true, 'options' => [
                ['name' => 'Khung đỡ', 'price' => 900000, 'components' => [['product_id' => $t->frame->id, 'qty' => 1], ['product_id' => $t->valve->id, 'qty' => 1]]],
                ['name' => 'Lắp đặt', 'price' => 300000],
            ]],
        ],
    ], $dn);
    expect($errors)->toBe([]);
    $form->save($dn, $recipe);
}

function gbLine(array $options, float $qty = 1, array $over = []): array
{
    return $over + ['type' => 'product', 'id' => test()->dn->id, 'qty' => $qty, 'options' => $options];
}

function gbSell(array $lines, array $over = [], array $options = ['allow_discount' => true, 'allow_price' => true]): Sale
{
    return app(SaleService::class)->checkout(
        $over + ['sold_by' => test()->cashier->id, 'lines' => $lines, 'payments' => [['method' => 'cash', 'amount' => 500000000]]],
        test()->cashier->id, $options,
    );
}

/** Tồn của [composite, inox, van, cát, khung]. */
function gbStock(): array
{
    $t = test();

    return array_map(fn (Product $p) => app(StockService::class)->onHand($p->id), [$t->composite, $t->inox, $t->valve, $t->sand, $t->frame]);
}

it('bán sản phẩm ghép: giá riêng cộng lựa chọn, trừ kho đúng linh kiện, giá vốn theo linh kiện', function () {
    $sale = gbSell([gbLine([$this->optInox, $this->optFrame], 1)]);
    $line = $sale->lines->sole();

    expect($sale->total)->toEqual(9000000 + 1500000 + 900000)
        ->and(gbStock())->toEqual([5.0, 0.0, 8.0, 18.0, 2.0]) // van: 1 cố định + 1 theo khung
        ->and($line->item_name)->toBe('Hệ thống lọc DN01')
        ->and($line->optionsText())->toBe('Loại cột: Inox · Phụ kiện: Khung đỡ')
        ->and($line->cost_price)->toEqual(2 * 100000 + 2 * 500000 + 3000000 + 600000)
        ->and($line->commission_amount)->toEqual(1140000)
        ->and($line->components->pluck('quantity', 'name')->all())->toEqual(['Bao cát lọc' => 2.0, 'Van cơ' => 2.0, 'Cột inox' => 1.0, 'Khung đỡ' => 1.0])
        ->and(StockMovement::where('reason', 'sale')->count())->toBe(4);

    $profit = app(SalesReport::class)->totals(now()->startOfDay(), now()->endOfDay());
    expect($profit['cost'])->toEqual($line->cost_price);
});

it('bỏ trống lựa chọn thì dùng lựa chọn mặc định; chọn sai thì báo lỗi rõ ràng', function () {
    $quote = fn (array $line) => app(SaleService::class)->quote(['sold_by' => $this->cashier->id, 'lines' => [$line]]);

    expect($quote(['type' => 'product', 'id' => $this->dn->id, 'qty' => 2])['totals']['total'])->toEqual(18000000);

    $error = function (array $options) use ($quote) {
        try {
            $quote(gbLine($options));
        } catch (ValidationException $e) {
            return $e->errors()['lines.0.options'][0];
        }
    };
    expect($error([]))->toContain('Hãy chọn Loại cột')
        ->and($error([$this->optComposite, $this->optInox]))->toContain('chỉ chọn một')
        ->and($error([$this->optComposite, 999999]))->toContain('vừa thay đổi');

    // Bán theo bộ nguyên
    expect(fn () => $quote(gbLine([$this->optInox], 1.5)))->toThrow(ValidationException::class);
});

it('gộp linh kiện của nhiều dòng khi trừ kho; thiếu linh kiện thì không lập hóa đơn', function () {
    gbSell([gbLine([$this->optComposite], 2), gbLine([$this->optInox]), ['type' => 'product', 'id' => $this->valve->id, 'qty' => 3]]);
    expect(gbStock())->toEqual([3.0, 0.0, 4.0, 14.0, 3.0]);

    expect(fn () => gbSell([gbLine([$this->optInox])]))->toThrow(ValidationException::class, 'Cột inox');
    expect(gbStock())->toEqual([3.0, 0.0, 4.0, 14.0, 3.0])->and(Sale::count())->toBe(1);
});

it('sửa giá, giảm giá dùng được như sản phẩm thường; giá gốc gồm cả lựa chọn', function () {
    $line = gbSell([gbLine([$this->optInox], 1, ['price' => 10000000, 'discount_type' => 'percent', 'discount_value' => 10])])->lines->sole();

    expect($line->list_price)->toEqual(10500000)->and($line->unit_price)->toEqual(10000000)->and($line->line_total)->toEqual(9000000);
});

it('trả hàng nhập lại đúng linh kiện đã bán dù công thức đã đổi', function () {
    $sale = gbSell([gbLine([$this->optInox, $this->optFrame]), gbLine([$this->optComposite], 2)]);
    [$first, $second] = $sale->lines->all();

    // Đổi công thức sau khi bán: chỉ còn một bao cát
    $form = app(AssemblyForm::class);
    $form->save($this->dn, $form->check(['components' => [['product_id' => $this->sand->id, 'qty' => 1]]], $this->dn)[0]);

    $returns = app(SaleReturnService::class);
    expect(fn () => $returns->preview($sale, [['line_id' => $second->id, 'quantity' => 0.5]]))->toThrow(ValidationException::class, 'nguyên bộ');

    $return = $returns->create($sale, [['line_id' => $first->id, 'quantity' => 1], ['line_id' => $second->id, 'quantity' => 1]], 'cash', null, $this->manager->id);

    expect(gbStock())->toEqual([4.0, 1.0, 9.0, 18.0, 3.0])
        ->and($return->refund_total)->toEqual(11400000 + 9000000)
        ->and($return->lines->pluck('restocked')->all())->toEqual([true, true]);

    $back = app(SalesReport::class)->returnTotals(now()->startOfDay(), now()->endOfDay());
    expect($back['cost'])->toEqual($first->cost_price + $second->cost_price);
});

it('màn Bán hàng: giá từ, số bộ còn ghép được, không lộ giá vốn', function () {
    $find = fn () => collect($this->actingAs($this->cashier)->getJson(route('pos.lookup', ['q' => 'DN01', 'type' => 'product']))->json())->firstWhere('id', $this->dn->id);
    $row = $find();

    expect($row)->toMatchArray(['price' => 9000000, 'track_stock' => true, 'on_hand' => 5, 'allow_decimal' => false])
        ->and($row['assembly']['groups'][0]['options'][1])->toMatchArray(['name' => 'Inox', 'price' => 1500000])
        ->and($row['assembly']['groups'][0]['options'][1]['components'][0])->toEqual(['product_id' => $this->inox->id, 'name' => 'Cột inox', 'unit' => 'Cái', 'qty' => 1, 'on_hand' => 1])
        ->and($this->getJson(route('pos.scan', ['code' => 'DN01']))->json('item.assembly.buildable'))->toBe(5);

    $quote = $this->postJson(route('pos.quote'), ['sold_by' => $this->cashier->id, 'lines' => [gbLine([$this->optInox])]])->assertOk();
    expect($quote->json('totals.total'))->toEqual(10500000)
        ->and($quote->json('lines.0'))->not->toHaveKey('cost_price')->not->toHaveKey('components');

    // Hết linh kiện: đang ẩn hàng hết thì sản phẩm ghép cũng ẩn
    app(StockService::class)->issue($this->sand->id, 19, 'other');
    expect($find()['on_hand'])->toBe(0);
    SalesSettings::put(['show_out_of_stock' => false] + SalesSettings::get());
    expect($find())->toBeNull();
});

it('hóa đơn, trang trả hàng và trang của khách ghi rõ lựa chọn', function () {
    $customer = Customer::create(['code' => 'KH-G1', 'name' => 'Lan', 'phone' => '0901234567']);
    $sale = gbSell([gbLine([$this->optComposite, $this->optInstall], 2)], ['customer_id' => $customer->id]);
    $text = 'Loại cột: Composite · Phụ kiện: Lắp đặt';

    $line = $this->actingAs($this->manager)->getJson(route('sales.preview', $sale))->json('sale.lines.0');
    expect($line['options'])->toBe($text)
        ->and($line['components'])->toContain(['name' => 'Bao cát lọc', 'unit' => 'Cái', 'quantity' => 4])
        ->and(app(SaleReturnService::class)->returnable($sale)[0])->toMatchArray(['options' => $text, 'whole' => true])
        ->and(app(CustomerPurchases::class)->detail($customer->id, $sale->id)['lines'][0]['options'])->toBe($text);
});

it('sản phẩm thường không có lựa chọn, linh kiện', function () {
    $line = gbSell([['type' => 'product', 'id' => $this->valve->id, 'qty' => 1, 'options' => [$this->optInox]]])->lines->sole();
    expect($line->options)->toBeNull()->and($line->isAssembled())->toBeFalse()->and(SaleLineComponent::count())->toBe(0);
});

it('tắt tính năng: không tìm, quét, bán mới được sản phẩm ghép; linh kiện vẫn bán lẻ như thường', function () {
    gbSell([gbLine([$this->optComposite])]); // để có mặt ở "vừa bán gần đây"
    $names = fn (array $q = []) => collect($this->actingAs($this->cashier)->getJson(route('pos.lookup', $q))->assertOk()->json())->pluck('name');
    expect($names())->toContain('Hệ thống lọc DN01');

    Features::save('custom', ['assembled' => false]);
    expect($names())->not->toContain('Hệ thống lọc DN01')->toContain('Van cơ')
        ->and($names(['q' => 'DN01', 'type' => 'product']))->toHaveCount(0)
        ->and($this->getJson(route('pos.scan', ['code' => 'DN01']))->json('found'))->toBeFalse();

    $cart = ['sold_by' => $this->cashier->id, 'lines' => [gbLine([$this->optComposite])]];
    $message = 'Cửa hàng đang tắt Sản phẩm ghép. Hãy bỏ dòng này khỏi đơn.';
    $this->postJson(route('pos.quote'), $cart)->assertJsonValidationErrors(['lines.0.id' => $message]);
    $this->post(route('pos.store'), $cart + ['payments' => [['method' => 'cash', 'amount' => 9000000]]])->assertSessionHasErrors(['lines.0.id' => $message]);
    expect(Sale::count())->toBe(1);
    gbSell([['type' => 'product', 'id' => $this->valve->id, 'qty' => 1]]);
    expect(Sale::count())->toBe(2);
});

it('tắt tính năng: hóa đơn cũ vẫn xem, in, trả hàng được và báo cáo kỳ cũ đủ số', function () {
    $sale = gbSell([gbLine([$this->optInox, $this->optFrame])]);
    $totals = fn () => app(SalesReport::class)->totals(now()->startOfDay(), now()->endOfDay());
    $before = $totals();
    Features::save('custom', ['assembled' => false]);

    expect($totals())->toEqual($before);
    foreach (['sales.show', 'sales.print', 'sales.return'] as $name) {
        $this->actingAs($this->manager)->get(route($name, $sale))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sale.lines.0.options', 'Loại cột: Inox · Phụ kiện: Khung đỡ')->has('sale.lines.0.components', 4));
    }
    $this->post(route('sales.return.store', $sale), ['items' => [['line_id' => $sale->lines[0]->id, 'quantity' => 1]], 'method' => 'cash'])->assertSessionHasNoErrors();
    expect(gbStock())->toEqual([5.0, 1.0, 10.0, 20.0, 3.0]);
});
