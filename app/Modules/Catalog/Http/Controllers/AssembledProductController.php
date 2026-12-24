<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * Trang Sản phẩm ghép: danh sách, thêm, sửa sản phẩm dựng từ linh kiện (tính năng `assembled`, bật / tắt ở Loại cửa hàng).
 * Dùng chung mọi xử lý với trang Sản phẩm, chỉ khác loại sản phẩm, route và nhóm quyền.
 */
class AssembledProductController extends ProductController
{
    protected const ASSEMBLED = true;

    protected const PREFIX = 'assembled_products';

    protected const NOUN = 'sản phẩm ghép';

    /** `?from=<id>`: mở sẵn form để chuyển một sản phẩm thường thành sản phẩm ghép (giữ mã, giá, lịch sử bán). */
    public function index(Request $request): Response|RedirectResponse
    {
        $page = parent::index($request);
        if (! $page instanceof Response || ! ($from = $request->integer('from'))) {
            return $page;
        }
        $this->authorizeConvert($request);

        $found = $this->listQuery()->where('is_assembled', false)->whereKey($from)->get();
        if ($found->isEmpty()) {
            return $page;
        }
        if ($reason = $this->assembly->blocked($found[0])) {
            return redirect()->route('products.index')->with('error', $reason);
        }

        return $page->with('source', $this->rows($found, (bool) $request->user()->can('inventory.cost'))[0]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        if (! $product->is_assembled) {
            $this->authorizeConvert($request);
        }

        return parent::update($request, $product);
    }

    public function toggle(Product $product): RedirectResponse
    {
        abort_unless($product->is_assembled, 404);

        return parent::toggle($product);
    }

    public function destroy(Product $product): RedirectResponse
    {
        abort_unless($product->is_assembled, 404);

        return parent::destroy($product);
    }

    /** Tìm linh kiện cho sản phẩm ghép: mọi sản phẩm thường, kể cả hàng ngừng bán lẻ. `ignore` = sản phẩm đang sửa. */
    public function components(Request $request): JsonResponse
    {
        $canSeeCost = (bool) $request->user()?->can('inventory.cost');
        $retailListId = (int) PriceList::where('is_default', true)->value('id');
        $rows = Product::with(['unit:id,name,allow_decimal', 'prices'])
            ->where('is_assembled', false)
            ->search(mb_substr(trim((string) $request->query('q', '')), 0, 100))
            ->when($request->integer('ignore'), fn ($q, int $id) => $q->whereKeyNot($id))
            ->orderBy('name')->limit(20)->get();
        $stock = $this->onHand($rows->where('track_stock', true)->pluck('id')->all());

        return response()->json($rows->map(fn (Product $p) => [
            'product_id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'unit' => $p->unit?->name,
            'allow_decimal' => (bool) $p->unit?->allow_decimal,
            'track_stock' => $p->track_stock,
            'on_hand' => $p->track_stock ? ($stock[$p->id] ?? 0.0) : null,
            'price' => $p->prices->firstWhere('price_list_id', $retailListId)?->price,
            'cost_price' => $canSeeCost ? $p->cost_price : null,
        ])->values());
    }

    protected function otherPage(Product $product): ?RedirectResponse
    {
        return null;
    }

    /** Chuyển loại là sửa một sản phẩm thường, nên cần thêm quyền sửa sản phẩm. */
    private function authorizeConvert(Request $request): void
    {
        abort_unless($request->user()->can('products.update') && $request->user()->can('assembled_products.update'), 403);
    }
}
