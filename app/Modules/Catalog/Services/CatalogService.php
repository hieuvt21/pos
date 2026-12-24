<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Exceptions\AssemblyException;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductComponent;
use App\Modules\Catalog\Support\Assembly;
use App\Modules\Core\Support\Features;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * API công khai của module Catalog. Sales, Inventory, Purchasing chỉ gọi qua lớp này.
 */
class CatalogService
{
    public function find(int $id): ?Product
    {
        return Product::with(['unit:id,name', 'prices'])->find($id);
    }

    /**
     * Quét mã ở màn POS: khớp mã vạch trước; sản phẩm không có mã vạch thì quét theo mã sản phẩm.
     * Chỉ trả sản phẩm đang bán.
     */
    public function findByBarcode(string $code): ?Product
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        return Product::with(['unit:id,name', 'prices'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('barcode', $code)->orWhere('code', $code))
            ->orderByRaw('barcode = ? desc', [$code])
            ->first();
    }

    /** Tìm nhanh theo tên, mã, mã vạch (sản phẩm đang bán). */
    public function search(string $term, int $limit = 20): Collection
    {
        return Product::with(['unit:id,name', 'prices'])
            ->where('is_active', true)
            ->search($term)
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Giá bán một đơn vị với số lượng $qty.
     * - Chỉ định $priceListId và sản phẩm có giá ở bảng đó: dùng giá đó.
     * - Ngược lại, nếu bật giá theo số lượng: lấy bảng giá có số lượng tối thiểu cao nhất mà $qty đạt tới.
     * - Còn lại: giá bán lẻ (bảng giá mặc định). Null nếu sản phẩm chưa có giá bán lẻ.
     */
    public function priceFor(Product|int $product, float $qty = 1, ?int $priceListId = null): ?float
    {
        $product = $product instanceof Product ? $product : Product::with('prices')->findOrFail($product);
        $prices = $product->relationLoaded('prices') ? $product->prices : $product->prices()->get();
        $defaultId = (int) PriceList::where('is_default', true)->value('id');

        if ($priceListId && $priceListId !== $defaultId) {
            $row = $prices->firstWhere('price_list_id', $priceListId);
            if ($row) {
                return (float) $row->price;
            }
        }

        if ($product->qty_pricing) {
            $tier = $prices
                ->filter(fn ($p) => $p->price_list_id !== $defaultId && $p->min_qty !== null && (float) $p->min_qty <= $qty)
                ->sortByDesc('min_qty')
                ->first();
            if ($tier) {
                return (float) $tier->price;
            }
        }

        $retail = $prices->firstWhere('price_list_id', $defaultId);

        return $retail ? (float) $retail->price : null;
    }

    /**
     * Thông tin Inventory cần để ghi sổ kho (kể cả sản phẩm đã xóa mềm, vì trả hàng cũ vẫn phải nhập lại kho).
     * Trả mảng thuần, Inventory không phải đụng Model của Catalog. Null nếu không có sản phẩm.
     *
     * @return array{id: int, track_stock: bool, allow_decimal: bool, cost_price: float, min_stock: float}|null
     */
    public function stockProfile(int $id): ?array
    {
        $product = Product::withTrashed()->with('unit:id,name,allow_decimal')->find($id);

        return $product ? [
            'id' => $product->id,
            'track_stock' => (bool) $product->track_stock,
            'allow_decimal' => (bool) ($product->unit?->allow_decimal),
            'cost_price' => (float) $product->cost_price,
            'min_stock' => (float) $product->min_stock,
        ] : null;
    }

    /** Inventory cập nhật giá vốn bình quân sau mỗi lần nhập có giá. */
    public function setCostPrice(int $id, float $cost): void
    {
        Product::withTrashed()->whereKey($id)->update(['cost_price' => round(max($cost, 0), 2)]);
    }

    /**
     * Sản phẩm đang quản lý tồn kho (dạng mảng) cho trang Tồn kho. Gồm cả sản phẩm ngừng bán vì vẫn còn hàng trong kho.
     *
     * @return Collection<int, array{id: int, code: string, name: string, barcode: ?string, category_id: ?int, category: ?string, unit: ?string, allow_decimal: bool, cost_price: float, min_stock: float, is_active: bool}>
     */
    public function trackedProducts(string $search = '', ?int $categoryId = null): Collection
    {
        return Product::query()
            ->with(['category:id,name', 'unit:id,name,allow_decimal'])
            ->where('track_stock', true)
            ->search($search)
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'barcode' => $p->barcode,
                'category_id' => $p->category_id,
                'category' => $p->category?->name,
                'unit' => $p->unit?->name,
                'allow_decimal' => (bool) ($p->unit?->allow_decimal),
                'cost_price' => (float) $p->cost_price,
                'min_stock' => (float) $p->min_stock,
                'is_active' => (bool) $p->is_active,
            ]);
    }

    /** Sản phẩm cần theo dõi hết hàng: đang bán, hoặc (dù ngừng bán lẻ) là linh kiện của một sản phẩm ghép đang bán. @return Collection<int, array> */
    public function watchedProducts(): Collection
    {
        $parts = Features::on(Features::ASSEMBLED) ? ProductComponent::query()
            ->whereIn('product_id', Product::query()->where('is_assembled', true)->where('is_active', true)->select('id'))
            ->distinct()->pluck('component_id')->flip() : collect();

        return $this->trackedProducts()->filter(fn (array $p) => $p['is_active'] || $parts->has($p['id']));
    }

    /** Thông tin ngắn của một sản phẩm (kể cả đã xóa mềm) cho thẻ kho. Null nếu không có. */
    public function productBrief(int $id): ?array
    {
        $p = Product::withTrashed()->with('unit:id,name,allow_decimal')->find($id);

        return $p ? $this->brief($p) : null;
    }

    /**
     * Thông tin ngắn của nhiều sản phẩm (kể cả đã xóa mềm) cho phiếu kho.
     *
     * @param  list<int>  $ids
     * @return array<int, array> [product_id => brief]
     */
    public function briefs(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Product::withTrashed()->with('unit:id,name,allow_decimal')->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Product $p) => [$p->id => $this->brief($p)])
            ->all();
    }

    /**
     * Sản phẩm cho màn bán hàng (POS) theo id, dạng mảng thuần. Chỉ sản phẩm đang bán và chưa xóa (id khác thì không có trong
     * kết quả). Mọi sản phẩm của một đơn lấy trong một lần, đơn dài không thêm truy vấn. `assembly`: công thức của sản phẩm ghép (Support\Assembly), null = sản phẩm thường.
     * Gồm cả sản phẩm ghép khi cửa hàng tắt tính năng này: nơi gọi tự bỏ hoặc báo lỗi cho rõ (posSearch, posByBarcode thì đã bỏ).
     *
     * @param  list<int>  $ids
     * @return array<int, array{id: int, code: string, name: string, barcode: ?string, unit: ?string, allow_decimal: bool, track_stock: bool, tax_rate: float, cost_price: float, qty_pricing: bool, commission_type: string, commission_value: float, image_url: ?string, price: ?float, prices: list<array{price_list_id: int, price: float, min_qty: ?float}>, default_price_list_id: int, assembly: ?array}>
     */
    public function posProducts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->posQuery()->whereIn('id', array_unique($ids))->get();
        Assembly::load($rows);
        $defaultId = $this->defaultPriceListId();

        return $rows->mapWithKeys(fn (Product $p) => [$p->id => $this->posArray($p, $defaultId)])->all();
    }

    /** Quét mã ở màn POS (mã vạch trước, rồi mã sản phẩm), trả dạng `posProducts`. Null nếu không thấy. */
    public function posByBarcode(string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        $p = $this->posQuery()
            ->when(! Features::on(Features::ASSEMBLED), fn ($q) => $q->where('is_assembled', false))
            ->where(fn ($q) => $q->where('barcode', $code)->orWhere('code', $code))
            ->orderByRaw('barcode = ? desc', [$code])
            ->first();

        return $p ? $this->posArray($p, $this->defaultPriceListId()) : null;
    }

    /**
     * Tìm sản phẩm theo tên, mã, mã vạch cho màn POS, trả dạng `posProducts`.
     *
     * @param  list<int>|null  $inStockIds  chỉ lấy sản phẩm còn hàng: id các sản phẩm còn tồn (StockService::inStockIds);
     *                                      sản phẩm không quản lý tồn luôn được lấy. Null = không lọc.
     * @return list<array>
     */
    public function posSearch(string $term, int $limit = 20, ?array $inStockIds = null): array
    {
        $defaultId = $this->defaultPriceListId();

        $rows = $this->posQuery()
            ->when(! Features::on(Features::ASSEMBLED), fn ($q) => $q->where('is_assembled', false))
            ->search($term)
            ->when($inStockIds !== null, fn ($q) => $q->where(fn ($w) => $w->where('track_stock', false)->orWhereIntegerInRaw('id', $inStockIds)))
            ->orderBy('name')
            ->limit(max(1, $limit))
            ->get();
        Assembly::load($rows);

        return $rows->map(fn (Product $p) => $this->posArray($p, $defaultId))->all();
    }

    /**
     * Sản phẩm ghép: áp lựa chọn của khách để biết tiền cộng thêm và linh kiện phải trừ kho.
     *
     * @param  array  $product  một phần tử `posProducts` có `assembly`
     * @param  mixed  $optionIds  id các lựa chọn, null = lựa chọn mặc định
     * @return array{price: float, options: list<array{group: string, name: string, price: float}>, components: list<array>}
     *
     * @throws AssemblyException lựa chọn không hợp lệ
     */
    public function pickOptions(array $product, mixed $optionIds): array
    {
        return Assembly::pick($product['assembly'], $optionIds);
    }

    /**
     * Công thức gọn cho màn POS (không có giá vốn): thêm số tồn từng linh kiện, số bộ còn ghép được, tiền cộng thêm ít nhất.
     *
     * @param  array  $assembly  khóa `assembly` của `posProducts`
     * @param  array<int, float>  $onHand  [product_id => tồn] của mọi linh kiện (assemblyProductIds)
     */
    public function assemblyForSale(array $assembly, array $onHand): array
    {
        return Assembly::mapComponents($assembly, fn (array $c) => [
            'product_id' => $c['product_id'],
            'name' => $c['name'],
            'unit' => $c['unit'],
            'qty' => $c['qty'],
            'on_hand' => $c['track_stock'] ? ($onHand[$c['product_id']] ?? 0.0) : null,
        ]) + ['min_extra' => Assembly::minExtra($assembly), 'buildable' => Assembly::buildable($assembly, $onHand)];
    }

    /** Id mọi linh kiện của một công thức. @return list<int> */
    public function assemblyProductIds(array $assembly): array
    {
        return Assembly::productIds($assembly);
    }

    /**
     * Bảng giá đang dùng để chọn ở POS: [{id, name, is_default}], bảng mặc định (bán lẻ) đứng đầu.
     *
     * @return list<array{id: int, name: string, is_default: bool}>
     */
    public function priceListOptions(): array
    {
        return PriceList::where('is_active', true)
            ->orderByDesc('is_default')->orderBy('name')
            ->get(['id', 'name', 'is_default'])
            ->map(fn (PriceList $l) => ['id' => $l->id, 'name' => $l->name, 'is_default' => (bool) $l->is_default])
            ->all();
    }

    private function posQuery()
    {
        return Product::with(['unit:id,name,allow_decimal', 'prices'])->where('is_active', true);
    }

    private function defaultPriceListId(): int
    {
        return (int) PriceList::where('is_default', true)->value('id');
    }

    private function posArray(Product $p, int $defaultPriceListId): array
    {
        $retail = $p->prices->firstWhere('price_list_id', $defaultPriceListId);

        return [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'barcode' => $p->barcode,
            'unit' => $p->unit?->name,
            'allow_decimal' => $p->unit?->allow_decimal && ! $p->is_assembled, // sản phẩm ghép bán theo bộ nguyên
            'track_stock' => (bool) $p->track_stock,
            'min_stock' => (float) $p->min_stock,
            'tax_rate' => (float) $p->tax_rate,
            'cost_price' => (float) $p->cost_price,
            'qty_pricing' => (bool) $p->qty_pricing,
            'commission_type' => $p->commission_type ?: 'amount',
            'commission_value' => (float) $p->commission_value,
            'image_url' => $p->image_url,
            'price' => $retail ? (float) $retail->price : null,
            'prices' => $p->prices->map(fn ($r) => [
                'price_list_id' => (int) $r->price_list_id,
                'price' => (float) $r->price,
                'min_qty' => $r->min_qty !== null ? (float) $r->min_qty : null,
            ])->values()->all(),
            'default_price_list_id' => $defaultPriceListId,
            'assembly' => Assembly::toArray($p),
        ];
    }

    private function brief(Product $p): array
    {
        return [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'barcode' => $p->barcode,
            'unit' => $p->unit?->name,
            'allow_decimal' => (bool) ($p->unit?->allow_decimal),
            'track_stock' => (bool) $p->track_stock,
            'min_stock' => (float) $p->min_stock,
        ];
    }

    /**
     * Tên danh mục của nhiều sản phẩm (kể cả đã xóa mềm), cho báo cáo theo danh mục. Sản phẩm không có danh mục thì null.
     *
     * @param  list<int>  $ids
     * @return array<int, array{id: ?int, name: ?string}> [product_id => danh mục]
     */
    public function categoriesOf(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        return Product::withTrashed()->with('category:id,name')->whereIn('id', $ids)->get(['id', 'category_id'])
            ->mapWithKeys(fn (Product $p) => [$p->id => ['id' => $p->category_id, 'name' => $p->category?->name]])
            ->all();
    }

    /** Danh mục để lọc: [{id, name}] theo tên. */
    public function categoryOptions(): Collection
    {
        return Category::orderBy('name')->get(['id', 'name'])->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name]);
    }

    /**
     * Tra sản phẩm theo mã sản phẩm hoặc mã vạch (nhập Excel). Khóa kết quả là mã đã viết thường.
     *
     * @param  list<string>  $keys
     * @return array<string, array> [mã viết thường => brief + cost_price]
     */
    public function lookupByCodes(array $keys): array
    {
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys), fn (string $k) => $k !== '')));
        $result = [];

        foreach (array_chunk($keys, 500) as $chunk) {
            $lower = array_map('mb_strtolower', $chunk); // không phân biệt hoa thường, giống nhau ở mọi cơ sở dữ liệu

            Product::with('unit:id,name,allow_decimal')
                ->where(fn ($q) => $q->whereIn(DB::raw('LOWER(code)'), $lower)->orWhereIn(DB::raw('LOWER(barcode)'), $lower))
                ->get()
                ->each(function (Product $p) use (&$result) {
                    $brief = $this->brief($p) + ['cost_price' => (float) $p->cost_price];
                    $result[mb_strtolower($p->code)] = $brief;
                    if ($p->barcode) {
                        $result[mb_strtolower($p->barcode)] = $brief;
                    }
                });
        }

        return $result;
    }
}
