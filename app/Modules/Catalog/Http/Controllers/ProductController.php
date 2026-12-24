<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Contracts\StockReader;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Services\AssemblyForm;
use App\Modules\Catalog\Support\Assembly;
use App\Modules\Core\Support\Commission;
use App\Modules\Core\Support\DocumentNumber;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\UniqueName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Inertia\Inertia;
use Inertia\Response;

/** Trang Sản phẩm (hàng thường). Trang Sản phẩm ghép kế thừa lớp này, xem AssembledProductController. */
class ProductController extends Controller
{
    /** Loại sản phẩm của trang: hàng thường hay sản phẩm ghép. */
    protected const ASSEMBLED = false;

    /** Tiền tố tên route, cũng là nhóm quyền. */
    protected const PREFIX = 'products';

    protected const NOUN = 'sản phẩm';

    private const CODE_REGEX = '/^[A-Za-z0-9._-]+$/';

    public function __construct(protected readonly AssemblyForm $assembly) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $search = trim((string) $request->query('search', ''));
        $category = $request->query('category');
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : null;

        $canSeeCost = (bool) $request->user()?->can('inventory.cost'); // giá vốn chỉ gửi và sửa được với quyền xem giá vốn của kho

        $products = $this->listQuery()
            ->where('is_assembled', static::ASSEMBLED)
            ->search($search)
            ->when($category === 'none', fn ($q) => $q->whereNull('category_id'))
            ->when(is_numeric($category), fn ($q) => $q->where('category_id', (int) $category))
            ->when($status, fn ($q) => $q->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->paginate(UniqueName::perPage($request->query('per_page')))
            ->withQueryString();
        $products->setCollection($this->rows($products->getCollection(), $canSeeCost));

        return Inertia::render('Products/Index', [
            'assembled' => static::ASSEMBLED,
            'products' => $products,
            'filters' => ['search' => $search, 'category' => $category ?: null, 'status' => $status],
            'categories' => Category::orderBy('name')->get(['id', 'name', 'is_active']),
            'units' => Unit::orderBy('name')->get(['id', 'name', 'is_default', 'is_active', 'allow_decimal']),
            'priceLists' => PriceList::orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'is_default', 'is_active']),
            'canCost' => $canSeeCost,
        ]);
    }

    protected function listQuery(): Builder
    {
        return Product::with(['category:id,name', 'unit:id,name,allow_decimal', 'prices']);
    }

    /** Dữ liệu từng sản phẩm cho danh sách, khung chi tiết và form sửa. @param EloquentCollection<int, Product> $products @return Collection<int, array> */
    protected function rows(EloquentCollection $products, bool $canSeeCost): Collection
    {
        $retailListId = (int) PriceList::where('is_default', true)->value('id');

        // Sản phẩm ghép: công thức kèm linh kiện. Sản phẩm thường: đang là linh kiện của những sản phẩm ghép nào
        Assembly::load($products);
        $recipes = $products->where('is_assembled', true)->mapWithKeys(fn (Product $p) => [$p->id => Assembly::toArray($p)])->all();
        $usage = Features::on(Features::ASSEMBLED) ? $this->assembly->usage($products->where('is_assembled', false)->pluck('id')->all()) : [];

        $stock = $this->onHand([
            ...$products->where('track_stock', true)->pluck('id')->all(),
            ...array_merge(...array_map(Assembly::productIds(...), array_values($recipes))),
        ]);

        return $products->toBase()->map(fn (Product $p) => [
            'created_at' => $p->created_at?->format('d/m/Y H:i'),
            'updated_at' => $p->updated_at?->format('d/m/Y H:i'),
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'barcode' => $p->barcode,
            'category_id' => $p->category_id,
            'category' => $p->category?->name,
            'unit_id' => $p->unit_id,
            'unit' => $p->unit?->name,
            'tax_rate' => $p->tax_rate,
            'description' => $p->description,
            'is_active' => $p->is_active,
            'image_url' => $p->image_url,
            'qty_pricing' => $p->qty_pricing,
            'track_stock' => $p->track_stock,
            'min_stock' => $p->min_stock,
            'commission_type' => $p->commission_type,
            'commission_value' => $p->commission_value,
            // hoa hồng tính trên giá bán lẻ (bảng giá mặc định), chỉ để hiển thị; khi bán sẽ tính trên giá bán thực tế
            'commission' => Commission::amount($p->commission_type, $p->commission_value, (float) ($p->prices->firstWhere('price_list_id', $retailListId)?->price ?? 0)),
            'cost_price' => $canSeeCost ? $p->cost_price : null,
            'stock' => $p->track_stock ? ($stock[$p->id] ?? 0.0) : null,
            'is_assembled' => $p->is_assembled,
            'assembly' => isset($recipes[$p->id]) ? $this->recipeRow($recipes[$p->id], $stock, $canSeeCost) : null,
            'used_in' => $usage[$p->id] ?? [], // tên các sản phẩm ghép đang dùng sản phẩm này làm linh kiện
            'prices' => $p->prices->map(fn ($pr) => [
                'price_list_id' => $pr->price_list_id,
                'price' => $pr->price,
                'min_qty' => $pr->min_qty,
            ])->values(),
        ])->values();
    }

    /**
     * Kiểm tra trùng mã sản phẩm / mã vạch ngay khi nhập.
     * Cùng định dạng trả về với users.check để dùng chung composable useUniqueCheck.
     */
    public function check(Request $request): JsonResponse
    {
        $field = (string) $request->input('field');
        abort_unless(in_array($field, ['name', 'code', 'barcode'], true), 422);

        $value = trim((string) $request->input('value'));
        $ignore = $request->integer('ignore') ?: null;

        if ($value === '') {
            return response()->json(['valid' => true, 'available' => true]);
        }
        if ($field === 'name') {
            $taken = UniqueName::exists('products', $value, $ignore, true);

            return response()->json([
                'valid' => true,
                'available' => ! $taken,
                'message' => $taken ? 'Tên sản phẩm này đã tồn tại.' : null,
            ]);
        }
        if (! preg_match(self::CODE_REGEX, $value) || strlen($value) > 50) {
            return response()->json(['valid' => false, 'message' => 'Chỉ gồm chữ, số, dấu chấm, gạch dưới hoặc gạch ngang (tối đa 50 ký tự).']);
        }

        $found = Product::where($field, $value)
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
            ->first(['id', 'name']);

        $label = $field === 'code' ? 'Mã này' : 'Mã vạch này';

        return response()->json([
            'valid' => true,
            'available' => ! $found,
            'message' => $found ? "{$label} đã dùng cho sản phẩm \"{$found->name}\"." : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $canCost = (bool) $request->user()?->can('inventory.cost');

        DB::transaction(function () use ($data, $canCost) {
            $product = new Product($this->productFields($data, $canCost));
            $product->code = ($data['code'] ?? null) ?: $this->nextCode();
            $product->image = $this->imageAttrs(null, $data)['image'] ?? null;
            $product->save();

            $this->syncPrices($product, $data);
            if (static::ASSEMBLED) {
                $this->assembly->save($product, $data['assembly']);
            }
        });

        return redirect()->route(static::PREFIX.'.index')->with('success', 'Đã thêm '.static::NOUN.'.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        if ($away = $this->otherPage($product)) {
            return $away;
        }

        $data = $this->validated($request, $product);

        $canCost = (bool) $request->user()?->can('inventory.cost');

        DB::transaction(function () use ($data, $product, $canCost) {
            $product->fill($this->productFields($data, $canCost));
            if (! empty($data['code'])) {
                $product->code = $data['code'];
            }
            $product->fill($this->imageAttrs($product, $data));
            $product->save();

            $this->syncPrices($product, $data);
            if (static::ASSEMBLED) {
                $this->assembly->save($product, $data['assembly']);
            }
        });

        return redirect()->route(static::PREFIX.'.index')->with('success', 'Đã cập nhật '.static::NOUN.'.');
    }

    /** Ngừng bán / bán lại ngay từ khung chi tiết. */
    public function toggle(Product $product): RedirectResponse
    {
        if ($away = $this->otherPage($product)) {
            return $away;
        }

        $product->update(['is_active' => ! $product->is_active]);

        return back()->with('success', $product->is_active ? 'Sản phẩm đã được bán lại.' : 'Đã ngừng bán sản phẩm.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($away = $this->otherPage($product)) {
            return $away;
        }
        if ($reason = $this->assembly->undeletable($product)) {
            return back()->with('error', $reason);
        }

        $product->deleteUploadedImage();
        // Giải phóng mã vạch (cột duy nhất, kể cả khi đã xóa mềm); mã sản phẩm giữ lại cho lịch sử hóa đơn
        $product->forceFill(['barcode' => null, 'image' => null])->save();
        $product->delete();

        return redirect()->route(static::PREFIX.'.index')->with('success', 'Đã xóa '.static::NOUN.'.');
    }

    /** Sản phẩm thuộc trang kia (thẻ trình duyệt mở từ trước khi tách trang): đưa sang đó, không sửa ở đây. Null = đúng trang. */
    protected function otherPage(Product $product): ?RedirectResponse
    {
        return $product->is_assembled
            ? redirect()->route('assembled_products.index')->with('error', 'Sản phẩm ghép có trang riêng. Hãy thao tác lại ở trang này.')
            : null;
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $id = $product?->id;
        $qtyPricing = $request->boolean('qty_pricing');
        $recipe = null;

        $validator = validator($request->all(), [
            'code' => ['nullable', 'string', 'max:50', 'regex:'.self::CODE_REGEX, Rule::unique('products', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:255', fn ($attr, $value, $fail) => UniqueName::exists('products', (string) $value, $id, true) ? $fail('Tên sản phẩm này đã tồn tại.') : null],
            'barcode' => ['nullable', 'string', 'max:50', 'regex:'.self::CODE_REGEX, Rule::unique('products', 'barcode')->ignore($id)],
            'category_id' => ['required', Rule::exists('categories', 'id')],
            'unit_id' => ['required', Rule::exists('units', 'id')],
            'tax_rate' => ['required', 'numeric', 'between:0,100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
            'image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'track_stock' => ['nullable', 'boolean'],
            'min_stock' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'decimal:0,3'],
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'qty_pricing' => ['nullable', 'boolean'],
            'commission_type' => ['nullable', Rule::in(Commission::TYPES)],
            'commission_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],

            'prices' => ['required', 'array', 'max:20'],
            'prices.*.price_list_id' => ['required', 'distinct', Rule::exists('price_lists', 'id')],
            'prices.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'prices.*.min_qty' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ], [
            'code.regex' => 'Mã sản phẩm chỉ gồm chữ, số, dấu chấm, gạch dưới hoặc gạch ngang.',
            'code.unique' => 'Mã sản phẩm này đã tồn tại.',
            'code.max' => 'Mã sản phẩm tối đa 50 ký tự.',
            'name.required' => 'Vui lòng nhập tên sản phẩm.',
            'name.max' => 'Tên sản phẩm tối đa 255 ký tự.',
            'barcode.regex' => 'Mã vạch chỉ gồm chữ, số, dấu chấm, gạch dưới hoặc gạch ngang.',
            'barcode.unique' => 'Mã vạch này đã được dùng cho sản phẩm khác.',
            'category_id.required' => 'Vui lòng chọn danh mục.',
            'category_id.exists' => 'Danh mục không tồn tại.',
            'unit_id.required' => 'Vui lòng chọn đơn vị tính.',
            'unit_id.exists' => 'Đơn vị tính không tồn tại.',
            'tax_rate.required' => 'Vui lòng chọn mức thuế.',
            'tax_rate.between' => 'Mức thuế phải từ 0 đến 100%.',
            'image_file.image' => 'Tệp phải là ảnh.',
            'image_file.mimes' => 'Ảnh chỉ nhận định dạng JPG, PNG hoặc WebP.',
            'image_file.max' => 'Ảnh tối đa 2 MB.',
            'min_stock.numeric' => 'Tồn tối thiểu phải là số.',
            'min_stock.min' => 'Tồn tối thiểu không được âm.',
            'min_stock.decimal' => 'Tồn tối thiểu tối đa 3 chữ số thập phân.',
            'cost_price.numeric' => 'Giá vốn phải là số.',
            'cost_price.min' => 'Giá vốn không được âm.',
            'commission_type.in' => 'Đơn vị định mức không hợp lệ.',
            'commission_value.numeric' => 'Định mức phải là số.',
            'commission_value.min' => 'Định mức không được âm.',
            'commission_value.max' => 'Định mức quá lớn.',
            'commission_value.decimal' => 'Định mức tối đa 2 chữ số thập phân.',
            'prices.*.price.numeric' => 'Giá phải là số.',
            'prices.*.price.min' => 'Giá không được âm.',
            'prices.*.min_qty.numeric' => 'Số lượng phải là số.',
            'prices.*.min_qty.gt' => 'Số lượng phải lớn hơn 0.',
        ]);

        $validator->after(function (Validator $v) use ($request, $qtyPricing, $product, &$recipe) {
            if (! static::ASSEMBLED && $request->boolean('is_assembled')) { // thẻ trình duyệt mở từ trước khi tách trang
                $v->errors()->add('is_assembled', 'Sản phẩm ghép nay có menu riêng. Hãy tải lại trang rồi khai ở menu Sản phẩm ghép.');
            }
            if (static::ASSEMBLED) {
                if ($product && ! $product->is_assembled && ($reason = $this->assembly->blocked($product))) {
                    $v->errors()->add('is_assembled', $reason);
                }
                [$recipe, $errors] = $this->assembly->check($request->input('assembly'), $product);
                foreach ($errors as $key => $message) {
                    $v->errors()->add($key, $message);
                }
            }

            $prices = array_values((array) $request->input('prices', []));
            $defaultId = (int) PriceList::where('is_default', true)->value('id');
            $hasTier = false;
            $seenQty = [];

            foreach ($prices as $i => $row) {
                $price = $row['price'] ?? null;
                $filled = $price !== null && $price !== '';

                // Giá bán lẻ (bảng giá mặc định) là bắt buộc
                if ((int) ($row['price_list_id'] ?? 0) === $defaultId) {
                    if (! $filled) {
                        $v->errors()->add("prices.{$i}.price", 'Vui lòng nhập giá bán lẻ.');
                    }

                    continue;
                }

                // Các bảng giá khác luôn nhập được giá (chọn thủ công khi bán). Số lượng chỉ dùng khi bật tự động chuyển giá.
                if (! $qtyPricing) {
                    continue;
                }

                $minQty = $row['min_qty'] ?? null;
                $hasQty = $minQty !== null && $minQty !== '' && is_numeric($minQty);
                if ($hasQty && ! $filled) {
                    $v->errors()->add("prices.{$i}.price", 'Nhập giá.');
                }
                if ($hasQty && $filled) {
                    $hasTier = true;
                    // Mỗi bảng giá một mức số lượng riêng, nếu không sẽ không biết áp dụng giá nào
                    $key = rtrim(rtrim(number_format((float) $minQty, 3, '.', ''), '0'), '.');
                    if (isset($seenQty[$key])) {
                        $v->errors()->add("prices.{$i}.min_qty", 'Số lượng này đã dùng cho một bảng giá khác. Mỗi bảng giá cần một mức số lượng riêng.');
                    }
                    $seenQty[$key] = true;
                }
            }

            // Hoa hồng không được vượt giá bán: định mức % tối đa 100, định mức tiền tối đa bằng giá bán lẻ
            $quota = $request->input('commission_value');
            if (is_numeric($quota) && (float) $quota > 0 && ! $v->errors()->has('commission_value') && ! $v->errors()->has('commission_type')) {
                if ($request->input('commission_type') === Commission::PERCENT) {
                    if ((float) $quota > 100) {
                        $v->errors()->add('commission_value', 'Phần trăm hoa hồng không được vượt quá 100%.');
                    }
                } elseif (Features::on('commission')) { // tắt hoa hồng: ô này ẩn, định mức cũ không được chặn việc đổi giá
                    $retail = 0.0;
                    foreach ($prices as $row) {
                        if ((int) ($row['price_list_id'] ?? 0) === $defaultId && is_numeric($row['price'] ?? null)) {
                            $retail = (float) $row['price'];
                        }
                    }
                    if ((float) $quota > $retail) {
                        $v->errors()->add('commission_value', 'Hoa hồng không được lớn hơn giá bán lẻ.');
                    }
                }
            }

            if ($qtyPricing && ! $hasTier && ! $v->errors()->has('prices')) {
                $v->errors()->add('qty_pricing', 'Hãy nhập số lượng cho ít nhất một bảng giá, hoặc tắt "Tự động chuyển giá theo số lượng".');
            }
        });

        $data = $validator->validate();
        $data['prices'] = array_values($data['prices']);
        $data['assembly'] = $recipe;

        return $data;
    }

    /** Giá vốn chỉ ghi khi người dùng có quyền `inventory.cost`; không có quyền thì giữ nguyên giá vốn cũ (sản phẩm mới: 0). */
    private function productFields(array $data, bool $canCost): array
    {
        return [
            // Sản phẩm ghép không có giá vốn, tồn kho riêng: tính theo linh kiện
            ...(static::ASSEMBLED ? ['cost_price' => 0] : ($canCost ? ['cost_price' => $data['cost_price'] ?? 0] : [])),
            'is_assembled' => static::ASSEMBLED,
            'name' => $data['name'],
            'barcode' => $data['barcode'] ?? null,
            'category_id' => $data['category_id'],
            'unit_id' => $data['unit_id'],
            'tax_rate' => $data['tax_rate'],
            'qty_pricing' => (bool) ($data['qty_pricing'] ?? false),
            // Cờ cho module Inventory / Sales: chỉ sản phẩm bật quản lý tồn kho mới bị trừ kho khi bán.
            // Số tồn thật nằm ở sổ kho (stock_movements), tồn đầu kỳ nhập bằng phiếu nhập kho.
            'track_stock' => ! static::ASSEMBLED && ($data['track_stock'] ?? false),
            'min_stock' => static::ASSEMBLED ? 0 : ($data['min_stock'] ?? 0), // ngưỡng cảnh báo sắp hết (Inventory đọc)
            ...(array_key_exists('commission_type', $data) || array_key_exists('commission_value', $data) ? [
                'commission_type' => $data['commission_type'] ?? Commission::AMOUNT,
                'commission_value' => $data['commission_value'] ?? 0,
            ] : []),
            'description' => $data['description'] ?? null,
            'is_active' => (bool) $data['is_active'],
        ];
    }

    /** Số tồn do module Kho cấp (qua StockReader); không có Kho thì không có số nào. @param list<int> $ids @return array<int, float> */
    protected function onHand(array $ids): array
    {
        return $ids && app()->bound(StockReader::class) ? app(StockReader::class)->onHandMany(array_values(array_unique($ids))) : [];
    }

    /** Công thức cho trang Sản phẩm ghép: thêm số tồn của từng linh kiện, số bộ ghép được; giấu giá vốn nếu không có quyền. */
    private function recipeRow(array $recipe, array $stock, bool $canSeeCost): array
    {
        return Assembly::mapComponents($recipe, fn (array $c) => [
            'on_hand' => $c['track_stock'] ? ($stock[$c['product_id']] ?? 0.0) : null,
            'cost_price' => $canSeeCost ? $c['cost_price'] : null,
        ] + $c) + [
            'min_extra' => Assembly::minExtra($recipe),
            'buildable' => Assembly::buildable($recipe, $stock),
        ];
    }

    /**
     * Mỗi bảng giá có giá riêng (nhập được dù có bật tự động chuyển giá hay không).
     * Số lượng tối thiểu (`min_qty`) chỉ được cập nhật khi bật "Tự động chuyển giá theo số lượng";
     * khi tắt thì giữ nguyên số lượng cũ nhưng không áp dụng. Bảng giá để trống giá thì bị xóa.
     */
    private function syncPrices(Product $product, array $data): void
    {
        $qtyPricing = (bool) ($data['qty_pricing'] ?? false);
        $defaultId = (int) PriceList::where('is_default', true)->value('id');

        foreach ($data['prices'] as $row) {
            $listId = (int) $row['price_list_id'];
            $isDefault = $listId === $defaultId;
            $price = $row['price'] ?? null;

            if (! $isDefault && ($price === null || $price === '')) {
                $product->prices()->where('price_list_id', $listId)->delete();

                continue;
            }

            $attrs = ['price' => $price ?? 0];
            if ($isDefault) {
                $attrs['min_qty'] = null;
            } elseif ($qtyPricing) {
                $attrs['min_qty'] = ($row['min_qty'] ?? null) === '' ? null : ($row['min_qty'] ?? null);
            }

            $product->prices()->updateOrCreate(['price_list_id' => $listId], $attrs);
        }
    }

    /** Ảnh tải lên > xóa ảnh > giữ nguyên. Trả về thuộc tính `image` cần cập nhật (rỗng nếu giữ nguyên). */
    private function imageAttrs(?Product $model, array $row): array
    {
        $file = $row['image_file'] ?? null;

        if ($file instanceof UploadedFile) {
            $model?->deleteUploadedImage();
            $name = Str::uuid().'.'.$file->extension();
            $file->move(public_path('uploads/products'), $name);

            return ['image' => 'uploads/products/'.$name];
        }

        if (filter_var($row['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $model?->deleteUploadedImage();

            return ['image' => null];
        }

        return [];
    }

    private function nextCode(): string
    {
        do {
            $code = DocumentNumber::next('product');
        } while (Product::where('code', $code)->exists());

        return $code;
    }
}
