<?php

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductComponent;
use App\Modules\Catalog\Models\ProductOption;
use App\Modules\Catalog\Models\ProductOptionGroup;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Inventory\Support\StockAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['must_change_password' => false])->save();
    $this->retail = PriceList::where('is_default', true)->first();
    $this->category = Category::create(['name' => 'Lọc nước', 'is_active' => true]);
    $this->unit = Unit::where('is_default', true)->first();
    $this->kg = Unit::create(['name' => 'Kg', 'allow_decimal' => true, 'is_active' => true]);

    $this->composite = sgPart('Cột composite', 2000000, 5);
    $this->inox = sgPart('Cột inox', 3000000, 2);
    $this->autoValve = sgPart('Van tự động', 1500000, 4);
    $this->handValve = sgPart('Van cơ', 500000, 9);
    $this->carbon = sgPart('Than hoạt tính', 40000, 100, ['unit_id' => $this->kg->id]);
    $this->frame = sgPart('Khung đỡ', 600000, 0);
});

/** Linh kiện có tồn đầu kỳ. */
function sgPart(string $name, float $cost, float $stock, array $over = []): Product
{
    static $n = 0;
    $n++;
    $p = Product::create($over + [
        'code' => "LK$n", 'name' => $name, 'category_id' => test()->category->id, 'unit_id' => test()->unit->id,
        'track_stock' => true, 'cost_price' => $cost,
    ]);
    ProductPrice::create(['product_id' => $p->id, 'price_list_id' => test()->retail->id, 'price' => $cost * 1.5]);
    if ($stock > 0) {
        app(StockService::class)->receive($p->id, $stock, null, 'opening');
    }

    return $p;
}

function sgRecipe(array $over = []): array
{
    $t = test();
    $one = fn (Product $p, float $qty = 1) => [['product_id' => $p->id, 'qty' => $qty]];

    return $over + [
        'components' => $one($t->carbon, 25.5),
        'groups' => [
            ['name' => 'Loại cột', 'multiple' => false, 'required' => true, 'options' => [
                ['name' => 'Composite', 'price' => 0, 'is_default' => true, 'components' => $one($t->composite)],
                ['name' => 'Inox', 'price' => 1500000, 'is_default' => false, 'components' => $one($t->inox)],
            ]],
            ['name' => 'Loại van', 'multiple' => false, 'required' => true, 'options' => [
                ['name' => 'Van cơ', 'price' => 200000, 'is_default' => true, 'components' => $one($t->handValve)],
                ['name' => 'Van tự động', 'price' => 2000000, 'is_default' => false, 'components' => $one($t->autoValve)],
            ]],
            ['name' => 'Phụ kiện', 'multiple' => true, 'required' => false, 'options' => [
                ['name' => 'Khung đỡ', 'price' => 900000, 'is_default' => false, 'components' => $one($t->frame)],
                ['name' => 'Lắp đặt tận nhà', 'price' => 300000, 'is_default' => false],
            ]],
        ],
    ];
}

function sgPayload(array $recipe, array $over = []): array
{
    return $over + [
        'name' => 'Hệ thống lọc tổng DN01',
        'category_id' => test()->category->id,
        'unit_id' => test()->unit->id,
        'tax_rate' => 0,
        'is_active' => true,
        'is_assembled' => true,
        'assembly' => json_encode($recipe),
        'prices' => [['price_list_id' => test()->retail->id, 'price' => 9000000]],
    ];
}

function sgCreate(?array $recipe = null, array $over = []): Product
{
    test()->actingAs(test()->admin)->post(route('products.store'), sgPayload($recipe ?? sgRecipe(), $over))->assertSessionDoesntHaveErrors();

    return Product::where('is_assembled', true)->latest('id')->first();
}

function sgRow(Product $p): array
{
    return collect(test()->actingAs(test()->admin)->get(route('products.index', ['per_page' => 100]))->viewData('page')['props']['products']['data'])->firstWhere('id', $p->id);
}

function sgFail(array $recipe, string ...$keys): TestResponse
{
    return test()->actingAs(test()->admin)->post(route('products.store'), sgPayload($recipe))->assertSessionHasErrors($keys);
}

it('tạo sản phẩm ghép: lưu linh kiện và nhóm lựa chọn, không có tồn kho và giá vốn riêng', function () {
    $dn = sgCreate(over: ['track_stock' => true, 'min_stock' => 5, 'cost_price' => 999]);

    expect($dn->is_assembled)->toBeTrue()
        ->and($dn->track_stock)->toBeFalse()
        ->and($dn->min_stock)->toEqual(0)
        ->and($dn->cost_price)->toEqual(0)
        ->and($dn->optionGroups()->pluck('name')->all())->toBe(['Loại cột', 'Loại van', 'Phụ kiện'])
        ->and(ProductOption::count())->toBe(6)
        ->and(ProductComponent::whereNull('option_id')->sole()->qty)->toEqual(25.5);

    $row = sgRow($dn);
    expect($row['assembly']['min_extra'])->toEqual(200000) // Composite 0 + Van cơ 200.000
        ->and($row['assembly']['buildable'])->toBe(3)      // than 100 kg đủ 3 bộ, cột và van còn nhiều hơn
        ->and($row['assembly']['groups'][0]['options'][1]['components'][0])->toMatchArray(['name' => 'Cột inox', 'on_hand' => 2.0, 'cost_price' => 3000000.0])
        ->and(sgRow($this->composite)['used_in'])->toBe(['Hệ thống lọc tổng DN01']);
});

it('sửa công thức: giữ nguyên id nhóm và lựa chọn cũ, bỏ phần đã xóa', function () {
    $dn = sgCreate();
    $row = sgRow($dn)['assembly'];
    [$cot, $van] = $row['groups'];
    $cot['name'] = 'Vỏ cột';
    $cot['options'][1]['price'] = 1800000;
    unset($cot['options'][0]);

    $this->put(route('products.update', $dn), sgPayload(['components' => [], 'groups' => [$van, $cot]]))->assertSessionDoesntHaveErrors();

    $after = sgRow($dn)['assembly'];
    expect(array_column($after['groups'], 'id'))->toBe([$van['id'], $cot['id']])
        ->and(array_column($after['groups'][1]['options'], 'id'))->toBe([$cot['options'][1]['id']])
        ->and($after['groups'][1]['name'])->toBe('Vỏ cột')
        ->and($after['components'])->toBe([])
        ->and(ProductOptionGroup::count())->toBe(2)
        ->and(ProductComponent::count())->toBe(3);
});

it('chuyển về sản phẩm thường thì bỏ công thức', function () {
    $dn = sgCreate();
    $this->put(route('products.update', $dn), sgPayload([], ['is_assembled' => false, 'track_stock' => true]))->assertSessionDoesntHaveErrors();

    expect($dn->fresh()->is_assembled)->toBeFalse()->and($dn->fresh()->track_stock)->toBeTrue()
        ->and(ProductComponent::count() + ProductOptionGroup::count() + ProductOption::count())->toBe(0);
});

it('báo lỗi khi công thức thiếu hoặc sai', function () {
    sgFail(['components' => [], 'groups' => []], 'assembly');
    sgFail(['groups' => [['name' => '', 'options' => []]]], 'assembly.groups.0.name', 'assembly.groups.0.options');

    $recipe = sgRecipe();
    $recipe['groups'][0]['options'][1]['name'] = 'composite'; // trùng tên, không phân biệt hoa thường
    $recipe['groups'][1]['options'][0]['price'] = -1;
    $recipe['groups'][1]['options'][1]['components'] = [['product_id' => 99999, 'qty' => 1]];
    $recipe['groups'][2]['options'][0]['components'] = [['product_id' => $this->frame->id, 'qty' => 1.5]]; // đơn vị Cái không cho số lẻ
    $recipe['components'] = [['product_id' => $this->carbon->id, 'qty' => 0], ['product_id' => $this->carbon->id, 'qty' => 1], ['product_id' => $this->carbon->id, 'qty' => 2]];
    sgFail($recipe, 'assembly.groups.0.options.1.name', 'assembly.groups.1.options.0.price', 'assembly.groups.1.options.1.components.0',
        'assembly.groups.2.options.0.components.0', 'assembly.components.0', 'assembly.components.2');

    expect(Product::where('is_assembled', true)->exists())->toBeFalse();
});

it('nhóm chỉ chọn một thì chỉ giữ một lựa chọn mặc định', function () {
    $recipe = sgRecipe();
    $recipe['groups'][0]['options'][1]['is_default'] = true;
    $recipe['groups'][2]['options'][0]['is_default'] = $recipe['groups'][2]['options'][1]['is_default'] = true;
    $groups = sgRow(sgCreate($recipe))['assembly']['groups'];

    expect(array_column($groups[0]['options'], 'is_default'))->toBe([true, false])
        ->and(array_column($groups[2]['options'], 'is_default'))->toBe([true, true]);
});

it('không lồng sản phẩm ghép vào nhau, không dùng chính nó làm linh kiện', function () {
    $dn = sgCreate();
    sgFail(['components' => [['product_id' => $dn->id, 'qty' => 1]]], 'assembly.components.0');
    $this->put(route('products.update', $dn), sgPayload(['components' => [['product_id' => $dn->id, 'qty' => 1]]]))->assertSessionHasErrors('assembly.components.0');

    // Linh kiện đang được dùng thì không chuyển thành sản phẩm ghép được
    $this->put(route('products.update', $this->composite), sgPayload(['components' => [['product_id' => $this->inox->id, 'qty' => 1]]], ['name' => 'Cột composite']))
        ->assertSessionHasErrors('is_assembled');
});

it('sản phẩm còn tồn kho thì phải đưa tồn về 0 mới chuyển sang sản phẩm ghép', function () {
    $recipe = ['components' => [['product_id' => $this->inox->id, 'qty' => 1]]];
    $this->actingAs($this->admin)->put(route('products.update', $this->composite), sgPayload($recipe, ['name' => 'Cột composite']))->assertSessionHasErrors('is_assembled');

    app(StockService::class)->issue($this->composite->id, 5, 'other');
    $this->put(route('products.update', $this->composite), sgPayload($recipe, ['name' => 'Cột composite']))->assertSessionDoesntHaveErrors();
    expect($this->composite->fresh()->is_assembled)->toBeTrue();
});

it('không xóa được linh kiện đang dùng; xóa sản phẩm ghép rồi thì xóa được', function () {
    $dn = sgCreate();
    $this->delete(route('products.destroy', $this->composite))->assertSessionHas('error');
    expect($this->composite->fresh()->trashed())->toBeFalse();

    $this->delete(route('products.destroy', $dn));
    $this->delete(route('products.destroy', $this->composite))->assertSessionHas('success');
    expect(Product::find($this->composite->id))->toBeNull();
});

it('tìm linh kiện: chỉ sản phẩm thường, giấu giá vốn khi không có quyền', function () {
    $dn = sgCreate();
    $this->composite->update(['is_active' => false]); // ngừng bán lẻ vẫn làm linh kiện được

    $rows = collect($this->getJson(route('products.components', ['q' => 'c', 'ignore' => $this->inox->id]))->assertOk()->json());
    expect($rows->pluck('product_id'))->toContain($this->composite->id)->not->toContain($dn->id)->not->toContain($this->inox->id)
        ->and($rows->firstWhere('product_id', $this->composite->id))->toMatchArray(['on_hand' => 5, 'cost_price' => 2000000]);

    $cashier = User::factory()->create();
    $cashier->assignRole('cashier');
    expect($this->actingAs($cashier)->getJson(route('products.components', ['q' => 'composite']))->json('0.cost_price'))->toBeNull();
    $row = collect($this->get(route('products.index'))->viewData('page')['props']['products']['data'])->firstWhere('id', $dn->id);
    expect($row['assembly']['components'][0]['cost_price'])->toBeNull();

    $this->actingAs(User::factory()->create())->getJson(route('products.components'))->assertForbidden();
});

it('cảnh báo hết hàng: linh kiện ngừng bán lẻ vẫn được báo khi sản phẩm ghép còn bán', function () {
    $dn = sgCreate();
    Product::query()->whereKey([$this->frame->id, $this->composite->id])->update(['is_active' => false]);
    $names = fn () => array_column(StockAlerts::items(20), 'name');
    expect($names())->toContain('Khung đỡ')->not->toContain('Cột composite'); // khung đỡ tồn 0

    $dn->update(['is_active' => false]);
    expect($names())->not->toContain('Khung đỡ');
});
