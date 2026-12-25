<?php

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Sales\Support\SalesSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->cashier = cdbhUser('cashier');
    $this->manager = cdbhUser('manager');
    $this->category = Category::create(['name' => 'Tạp hóa', 'is_active' => true]);
});

function cdbhUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/** Sản phẩm có giá; $stock = null thì không quản lý tồn. */
function cdbhProduct(string $name, ?float $stock = null, array $over = []): Product
{
    static $n = 0;
    $n++;
    $p = Product::create(array_merge([
        'code' => 'CD'.$n, 'name' => $name, 'category_id' => test()->category->id, 'unit_id' => Unit::where('is_default', true)->value('id'),
        'track_stock' => $stock !== null, 'cost_price' => 1000,
    ], $over));
    ProductPrice::create(['product_id' => $p->id, 'price_list_id' => PriceList::where('is_default', true)->value('id'), 'price' => 10000, 'min_qty' => null]);
    if ($stock) {
        app(StockService::class)->receive($p->id, $stock, null, 'opening');
    }

    return $p;
}

function cdbhSell(Product $p, float $qty): void
{
    app(SaleService::class)->checkout([
        'sold_by' => test()->cashier->id,
        'lines' => [['type' => 'product', 'id' => $p->id, 'qty' => $qty]],
        'payments' => [['method' => 'cash', 'amount' => 10000000]],
    ], test()->cashier->id);
}

/** Tên các mặt hàng màn Bán hàng trả về. @return list<string> */
function cdbhLookup(array $query = []): array
{
    return collect(test()->actingAs(test()->cashier)->getJson(route('pos.lookup', $query))->assertOk()->json())->pluck('name')->all();
}

$form = fn (array $over = []) => array_replace([
    'default_tab' => 'product', 'show_out_of_stock' => false, 'layout' => 'list', 'sort' => 'name',
    'payment_method' => 'transfer', 'auto_print' => true, 'beep' => false, 'edit_price' => true,
    'default_gender' => 'none',
], $over);

it('mặc định giống trước đây: Tất cả, thẻ ảnh, hiện hàng hết, tiền mặt, không tự in', function () {
    expect(SalesSettings::get())->toBe([
        'default_tab' => 'all', 'show_out_of_stock' => true, 'layout' => 'cards', 'sort' => 'recent',
        'payment_method' => 'cash', 'auto_print' => false, 'beep' => true, 'edit_price' => false, 'assign_staff' => false,
    ]);
});

it('quản lý lưu cài đặt, trang Bán hàng nhận đúng; thu ngân không vào được trang cài đặt', function () use ($form) {
    $this->actingAs($this->cashier)->get(route('sales-settings.edit'))->assertForbidden();
    $this->actingAs($this->cashier)->put(route('sales-settings.update'), $form())->assertForbidden();

    $this->actingAs($this->manager)->get(route('sales-settings.edit'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Sales/Settings')->where('settings.layout', 'cards')->has('tabs', 5)->has('sorts', 3));
    $this->actingAs($this->manager)->put(route('sales-settings.update'), $form())->assertSessionHasNoErrors();

    $this->actingAs($this->cashier)->get(route('pos.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Sales/Pos')->where('settings', Arr::except($form(), 'default_gender') + ['assign_staff' => false])->where('canSettings', false));
});

it('không nhận giá trị lạ', function (string $key, mixed $value) use ($form) {
    $this->actingAs($this->manager)->put(route('sales-settings.update'), $form([$key => $value]))->assertSessionHasErrors($key);
})->with([['default_tab', 'x'], ['layout', 'x'], ['sort', 'x'], ['payment_method', 'x'], ['beep', 'x'], ['edit_price', 'x'], ['default_gender', 'x']]);

it('giới tính chọn sẵn khi thêm khách: đặt ở Cài đặt bán hàng, dùng cho cả trang Bán hàng và trang Khách hàng', function () use ($form) {
    $seen = function (?string $gender) {
        $this->actingAs($this->manager)->get(route('pos.index'))->assertInertia(fn (AssertableInertia $p) => $p->where('customerForm.defaultGender', $gender));
        $this->get(route('customers.index'))->assertInertia(fn (AssertableInertia $p) => $p->where('formOptions.defaultGender', $gender));
        $this->get(route('sales-settings.edit'))->assertInertia(fn (AssertableInertia $p) => $p->where('defaultGender', $gender ?? 'none'));
    };
    $seen(null);

    $this->put(route('sales-settings.update'), $form(['default_gender' => 'female']))->assertSessionHasNoErrors();
    $seen('female');
    expect(SalesSettings::get())->not->toHaveKey('default_gender');

    $this->put(route('sales-settings.update'), $form(['default_gender' => 'none']))->assertSessionHasNoErrors();
    $seen(null);
});

it('tắt Combo & liệu trình: danh mục mặc định Combo về Tất cả và không chọn được nữa', function () use ($form) {
    SalesSettings::put(['default_tab' => 'combo']);
    expect(SalesSettings::get()['default_tab'])->toBe('combo');

    Features::save('custom', ['packages' => false]);
    expect(SalesSettings::get()['default_tab'])->toBe('all')->and(SalesSettings::tabs())->toHaveCount(3);
    $this->actingAs($this->manager)->put(route('sales-settings.update'), $form(['default_tab' => 'combo']))->assertSessionHasErrors('default_tab');
});

it('ẩn sản phẩm hết hàng khi xem và khi tìm, giữ sản phẩm không quản lý tồn; quét mã vẫn ra', function () {
    cdbhProduct('Bánh còn', 5);
    $empty = cdbhProduct('Bánh hết', 1, ['barcode' => '8930001']);
    cdbhProduct('Bánh chưa nhập', 0.0);
    cdbhProduct('Bánh không quản lý');
    cdbhSell($empty, 1); // vừa bán hết: cũng không hiện ở "Vừa bán gần đây"

    expect(cdbhLookup(['type' => 'all']))->toContain('Bánh còn', 'Bánh hết', 'Bánh chưa nhập', 'Bánh không quản lý');

    SalesSettings::put(['show_out_of_stock' => false]);
    foreach ([['type' => 'all'], ['type' => 'product'], ['q' => 'Bánh', 'type' => 'all']] as $query) {
        expect(cdbhLookup($query))->toEqualCanonicalizing(['Bánh còn', 'Bánh không quản lý']);
    }
    SalesSettings::put(['sort' => 'name']);
    expect(cdbhLookup())->toBe(['Bánh còn', 'Bánh không quản lý']);

    $this->actingAs($this->cashier)->getJson(route('pos.scan', ['code' => '8930001']))->assertOk()
        ->assertJsonPath('found', true)->assertJsonPath('item.name', 'Bánh hết');
});

it('mục Tất cả: vừa bán, bán chạy 30 ngày, tên A-Z', function () {
    $a = cdbhProduct('Cà phê');
    $b = cdbhProduct('Đường');
    $c = cdbhProduct('An thần');
    $this->travelTo(now()->subDays(40));
    cdbhSell($c, 50); // bán nhiều nhưng quá 30 ngày
    $this->travelBack();
    cdbhSell($a, 5);
    $this->travel(1)->minutes();
    cdbhSell($b, 2);

    expect(cdbhLookup())->toBe(['Đường', 'Cà phê', 'An thần']);
    SalesSettings::put(['sort' => 'best']);
    expect(cdbhLookup())->toBe(['Cà phê', 'Đường', 'An thần']);
    SalesSettings::put(['sort' => 'name']);
    expect(cdbhLookup())->toBe(['An thần', 'Cà phê', 'Đường']);
});

it('menu và nút tắt ghi "Bán hàng", không còn chữ POS', function () {
    $registry = app(ModuleRegistry::class);
    $labels = collect($registry->navigation($this->manager))->flatMap(fn ($g) => collect($g['items'])->pluck('label'));

    expect($labels)->toContain('Bán hàng', 'Cài đặt bán hàng')
        ->and($labels->filter(fn ($l) => str_contains($l, 'POS')))->toBeEmpty()
        ->and(collect($registry->shortcuts($this->manager))->pluck('label'))->toContain('Bán hàng')->not->toContain('POS');
    expect(collect($registry->navigation($this->cashier))->flatMap(fn ($g) => collect($g['items'])->pluck('label')))->not->toContain('Cài đặt bán hàng');
});
