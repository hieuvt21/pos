<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;

/** Cảnh báo sắp hết / hết hàng: huy hiệu số trên menu. Kết quả cache 5 phút, xóa ngay khi có phát sinh kho. */
final class StockAlerts
{
    private const KEY = 'inventory.alerts';

    private const TTL = 300;

    /** Hết: tồn ≤ 0. Sắp hết: tồn ≤ ngưỡng tối thiểu (ngưỡng > 0). Còn lại: còn hàng. */
    public static function status(float $qty, float $min): string
    {
        return $qty <= 0 ? 'out' : ($min > 0 && $qty <= $min ? 'low' : 'ok');
    }

    /** @return array{low: int, out: int} chỉ tính sản phẩm đang bán và linh kiện của sản phẩm ghép đang bán */
    public static function counts(): array
    {
        return Cache::remember(self::KEY, self::TTL, function () {
            $products = app(CatalogService::class)->watchedProducts();
            $onHand = app(StockService::class)->onHandMany($products->pluck('id')->all());

            $counts = ['low' => 0, 'out' => 0];
            foreach ($products as $p) {
                $status = self::status($onHand[$p['id']] ?? 0.0, $p['min_stock']);
                if ($status !== 'ok') {
                    $counts[$status]++;
                }
            }

            return $counts;
        });
    }

    /** Số sản phẩm cần chú ý (sắp hết + hết hàng) cho huy hiệu menu; null nếu không có. */
    public static function badge(?Authenticatable $user = null): ?int
    {
        $counts = self::counts();

        return ($counts['low'] + $counts['out']) ?: null;
    }

    /**
     * Sản phẩm (đang bán, hoặc là linh kiện của sản phẩm ghép) cần chú ý: hết hàng trước, rồi sắp hết (tồn so với ngưỡng thấp nhất trước). Cho trang Cửa hàng.
     *
     * @return list<array{id: int, code: string, name: string, unit: ?string, on_hand: float, min_stock: float, status: string}>
     */
    public static function items(int $limit = 8): array
    {
        $products = app(CatalogService::class)->watchedProducts();
        $onHand = app(StockService::class)->onHandMany($products->pluck('id')->all());

        return $products
            ->map(fn (array $p) => [
                'id' => $p['id'],
                'code' => $p['code'],
                'name' => $p['name'],
                'unit' => $p['unit'],
                'on_hand' => $qty = $onHand[$p['id']] ?? 0.0,
                'min_stock' => $p['min_stock'],
                'status' => self::status($qty, $p['min_stock']),
            ])
            ->where('status', '!=', 'ok')
            ->sortBy(fn (array $p) => [$p['status'] === 'out' ? 0 : 1, $p['min_stock'] > 0 ? $p['on_hand'] / $p['min_stock'] : 0, $p['name']])
            ->take(max(1, $limit))
            ->values()
            ->all();
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }
}
