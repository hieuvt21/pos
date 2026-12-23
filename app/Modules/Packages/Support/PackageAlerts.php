<?php

namespace App\Modules\Packages\Support;

use App\Modules\Customers\Services\CustomerService;
use App\Modules\Packages\Models\CustomerPackage;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Gói cần chú ý: còn dùng được mà sắp hết hạn (trong EXPIRING_DAYS ngày) hoặc có dịch vụ sắp hết buổi (còn 1 đến LOW_QTY buổi).
 * Dùng cho huy hiệu số trên menu và danh sách gợi ý trên trang Gói của khách. Số đếm cache ngắn, xóa khi gói thay đổi.
 */
final class PackageAlerts
{
    public const EXPIRING_DAYS = 7;

    public const LOW_QTY = 2;

    private const KEY = 'packages.alerts';

    private const TTL = 300;

    /** Huy hiệu menu: số gói cần chú ý. */
    public static function badge(?Authenticatable $user = null): int
    {
        return Cache::remember(self::KEY, self::TTL, fn () => self::query()->count());
    }

    /** Gói khách còn dùng được hoặc còn bảo hành (hỏi lại trước khi tắt Combo & liệu trình). @return array<string, int> */
    public static function inUse(): array
    {
        $now = now();

        return ['gói của khách còn hiệu lực hoặc bảo hành' => CustomerPackage::query()->whereNull('cancelled_at')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $a) => $a->whereNull('completed_at')
                    ->where(fn (Builder $e) => $e->whereNull('expires_at')->orWhere('expires_at', '>=', $now)))
                ->orWhere(fn (Builder $w) => $w->whereNotNull('completed_at')->where('warranty_until', '>=', $now)))
            ->count()];
    }

    /** Gọi sau mỗi thay đổi gói (bán, dùng, hoàn, gia hạn, tặng, hủy). */
    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }

    /**
     * Danh sách gói cần chú ý, gói sắp hết hạn nhất lên trước.
     *
     * @return list<array{package_id: int, customer_id: int, customer_name: string|null, name: string, expires_at: string|null, days_left: int|null, low_items: list<string>}>
     */
    public static function list(int $limit = 20): array
    {
        $now = now();
        $packages = self::query()->with('items')->orderByRaw('expires_at is null')->orderBy('expires_at')->limit(max(1, $limit))->get();
        $names = app(CustomerService::class)->names($packages->pluck('customer_id')->all());

        return $packages
            ->map(function (CustomerPackage $p) use ($now, $names) {
                $expiring = $p->expires_at && $p->expires_at->lte($now->copy()->addDays(self::EXPIRING_DAYS)->endOfDay());

                return [
                    'package_id' => $p->id,
                    'customer_id' => $p->customer_id,
                    'customer_name' => $names[$p->customer_id] ?? null,
                    'name' => $p->name,
                    'expires_at' => $expiring ? $p->expires_at->toIso8601String() : null,
                    'days_left' => $expiring ? max(0, (int) $now->copy()->startOfDay()->diffInDays($p->expires_at->copy()->startOfDay(), false)) : null,
                    'low_items' => $p->items
                        ->filter(fn ($i) => $i->total_qty !== null && ($r = $i->remaining()) >= 1 && $r <= self::LOW_QTY)
                        ->map(fn ($i) => "{$i->service_name} (còn {$i->remaining()})")->values()->all(),
                ];
            })->all();
    }

    /** @return Builder<CustomerPackage> */
    private static function query(): Builder
    {
        $now = now();

        return CustomerPackage::query()
            ->whereNull('cancelled_at')->whereNull('completed_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', $now))
            ->where(function (Builder $q) use ($now) {
                $q->where('expires_at', '<=', $now->copy()->addDays(self::EXPIRING_DAYS)->endOfDay())
                    ->orWhereHas('items', fn (Builder $i) => $i->whereNotNull('total_qty')
                        ->whereRaw('total_qty - used_qty >= 1')
                        ->whereRaw('total_qty - used_qty <= ?', [self::LOW_QTY]));
            });
    }
}
