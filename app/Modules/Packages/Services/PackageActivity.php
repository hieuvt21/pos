<?php

namespace App\Modules\Packages\Services;

use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Packages\Models\CustomerPackage;
use App\Modules\Packages\Models\CustomerPackageItem;
use App\Modules\Packages\Models\CustomerPackageUse;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hoạt động của combo / liệu trình để hiện trong trang Hóa đơn (chỉ đọc, không lập hóa đơn, không tính doanh thu):
 * - `use`: một lượt dùng buổi, `warranty`: một lượt bảo hành (đều 0 đồng);
 * - `sold`: gói bán ở trang Gói của khách TRƯỚC khi trang này lập hóa đơn (22/12/2026), `sale_id` rỗng.
 * Lượt đã hoàn tác thì không hiện và không đếm.
 *
 * "Lần thứ mấy" đếm riêng từng dịch vụ của gói, theo thứ tự thời gian; dùng 2 buổi một lúc thì là "lần 2-3".
 */
final class PackageActivity
{
    public const SOLD = 'sold';

    public const USE = 'use';

    public const WARRANTY = 'warranty';

    public const KINDS = [self::SOLD, self::USE, self::WARRANTY];

    private const TYPE_LABELS = ['combo' => 'Combo', 'course' => 'Liệu trình'];

    public function __construct(
        private readonly PackageService $packages,
        private readonly CustomerService $customers,
    ) {}

    /**
     * Dòng thời gian để ghép (UNION) với danh sách hóa đơn: cột kind, id, happened_at, amount. Null = bộ lọc không khớp loại nào.
     *
     * `$f` (khóa nào cũng bỏ trống được): kinds (list), from / to (chuỗi ngày giờ), q (mã gói, tên gói, khách), customer (id),
     * staff (người thực hiện; với `sold` là người bán), type ('combo' | 'course'), template (id mẫu gói),
     * method (phương thức thanh toán, chỉ `sold`), debt (bool, chỉ `sold` còn nợ lúc mua).
     *
     * @param  array<string, mixed>  $f
     */
    public function timeline(array $f): ?Builder
    {
        $kinds = array_values(array_intersect(self::KINDS, $f['kinds'] ?? self::KINDS));
        if (! empty($f['method']) || ! empty($f['debt'])) {
            $kinds = array_values(array_intersect($kinds, [self::SOLD])); // lượt dùng, bảo hành không có tiền
        }
        $customerIds = ($f['q'] ?? '') !== '' ? $this->customers->idsMatching((string) $f['q']) : [];

        $query = null;
        if (in_array(self::SOLD, $kinds, true)) {
            $query = $this->filterPackages(DB::table('customer_packages as p'), $f, $customerIds)
                ->whereNull('p.sale_id')
                ->when($f['from'] ?? null, fn (Builder $q, string $from) => $q->whereBetween('p.purchased_at', [$from, $f['to']]))
                ->when($f['staff'] ?? null, fn (Builder $q, int $id) => $q->where('p.sold_by', $id))
                ->when($f['method'] ?? null, fn (Builder $q, string $m) => $q->where('p.payment_method', $m)->where('p.paid_amount', '>', 0))
                ->when($f['debt'] ?? false, fn (Builder $q) => $q->where('p.debt_amount', '>', 0))
                ->selectRaw("'sold' as kind, p.id as id, p.purchased_at as happened_at, p.price as amount");
        }

        foreach (array_intersect($kinds, [self::USE, self::WARRANTY]) as $kind) {
            $uses = $this->filterPackages(DB::table('customer_package_uses as u')->join('customer_packages as p', 'p.id', '=', 'u.customer_package_id'), $f, $customerIds)
                ->where('u.type', $kind)
                ->whereNotExists(fn (Builder $r) => $r->from('customer_package_uses as r')->whereColumn('r.reverses_id', 'u.id'))
                ->when($f['from'] ?? null, fn (Builder $q, string $from) => $q->whereBetween('u.used_at', [$from, $f['to']]))
                ->when($f['staff'] ?? null, fn (Builder $q, int $id) => $q->where('u.staff_id', $id))
                ->selectRaw("'{$kind}' as kind, u.id as id, u.used_at as happened_at, 0 as amount");
            $query = $query ? $query->unionAll($uses) : $uses;
        }

        return $query;
    }

    /**
     * Số lượt theo loại của bộ lọc, và tiền các gói bán không qua hóa đơn.
     *
     * @param  array<string, mixed>  $f
     * @return array{uses: int, sold: int, sold_total: float}
     */
    public function counts(array $f): array
    {
        $timeline = $this->timeline($f);
        $rows = $timeline
            ? DB::query()->fromSub($timeline, 't')->selectRaw('t.kind as kind, COUNT(*) as c, SUM(t.amount) as total')->groupBy('t.kind')->get()->keyBy('kind')
            : collect();

        return [
            'uses' => (int) ($rows[self::USE]->c ?? 0) + (int) ($rows[self::WARRANTY]->c ?? 0),
            'sold' => (int) ($rows[self::SOLD]->c ?? 0),
            'sold_total' => (float) ($rows[self::SOLD]->total ?? 0),
        ];
    }

    /**
     * Nội dung các dòng lấy từ `timeline`, theo khóa "kind:id" (ví dụ "use:12").
     *
     * @param  array<string, list<int>>  $ids  [kind => danh sách id]
     * @return array<string, array<string, mixed>>
     */
    public function rows(array $ids): array
    {
        $uses = CustomerPackageUse::whereIn('id', [...($ids[self::USE] ?? []), ...($ids[self::WARRANTY] ?? [])])->get();
        $packages = CustomerPackage::whereIn('id', [...($ids[self::SOLD] ?? []), ...$uses->pluck('customer_package_id')->all()])->get()->keyBy('id');

        $out = [];
        foreach ($this->useRows($uses, $packages) as $row) {
            $out[$row['key']] = $row;
        }

        $sold = $packages->only($ids[self::SOLD] ?? []);
        $sellers = StaffDirectory::names($sold->pluck('sold_by')->all());
        foreach ($sold as $p) {
            $out[self::SOLD.':'.$p->id] = [
                'key' => self::SOLD.':'.$p->id,
                'kind' => self::SOLD,
                'id' => $p->id,
                'title' => 'Mua '.self::label($p),
                'happened_at' => $p->purchased_at?->toIso8601String(),
                'staff' => $sellers[$p->sold_by] ?? null,
                'amount' => $p->price,
                'debt_amount' => $p->debt_amount,
                'method' => $p->paid_amount > 0 && $p->payment_method ? ['key' => $p->payment_method, 'label' => PaymentMethods::label($p->payment_method)] : null,
                'left_text' => null,
                'note' => $p->note,
            ] + $this->packageFields($p);
        }

        // Tên khách lấy một lần cho cả trang
        $briefs = $this->customers->briefs(array_column($out, 'customer_id'));

        return array_map(fn (array $r) => $r + [
            'customer_name' => $briefs[$r['customer_id']]['name'] ?? null,
            'customer_phone' => $briefs[$r['customer_id']]['phone'] ?? null,
        ], $out);
    }

    /**
     * Các lượt dùng và bảo hành của từng gói, mới nhất trước (cho chi tiết hóa đơn đã bán gói).
     *
     * @param  list<int>  $packageIds
     * @return array<int, array{id: int, code: string, status: string, status_label: string, uses: list<array<string, mixed>>}>
     */
    public function forPackages(array $packageIds): array
    {
        $packages = CustomerPackage::whereIn('id', array_filter($packageIds))->get()->keyBy('id');
        if ($packages->isEmpty()) {
            return [];
        }

        $uses = CustomerPackageUse::whereIn('customer_package_id', $packages->keys()->all())->whereIn('type', [self::USE, self::WARRANTY])->get();
        $rows = collect($this->useRows($uses, $packages))->sortBy([['happened_at', 'desc'], ['id', 'desc']])->groupBy('package_id');

        return $packages->map(fn (CustomerPackage $p) => [
            'id' => $p->id,
            'code' => $p->code,
            'status' => $p->status(),
            'status_label' => CustomerPackage::STATUS_LABELS[$p->status()],
            'uses' => ($rows[$p->id] ?? collect())->values()->all(),
        ])->all();
    }

    /**
     * Một gói để xem nhanh từ trang Hóa đơn: thông tin gói, khách và các lượt đã dùng.
     *
     * @return array{package: array<string, mixed>, customer: ?array<string, mixed>, uses: list<array<string, mixed>>}|null
     */
    public function detail(int $packageId): ?array
    {
        $package = CustomerPackage::with('items')->find($packageId);
        if (! $package) {
            return null;
        }

        return [
            'package' => $this->packages->packageArray($package, null, StaffDirectory::names([$package->sold_by]))
                + ['method_label' => $package->payment_method ? PaymentMethods::label($package->payment_method) : null],
            'customer' => $this->customers->briefs([$package->customer_id])[$package->customer_id] ?? null,
            'uses' => $this->forPackages([$package->id])[$package->id]['uses'],
        ];
    }

    /** "Combo gội đầu"; tên chưa có chữ Combo / Liệu trình ở đầu thì thêm vào: "Gội 10 buổi" => "Combo Gội 10 buổi". */
    public static function label(CustomerPackage $p): string
    {
        $type = self::TYPE_LABELS[$p->type] ?? '';

        return $type === '' || mb_stripos($p->name, $type) === 0 ? $p->name : $type.' '.$p->name;
    }

    /* ------------------------------------------------------------------ */

    /** @param list<int> $customerIds */
    private function filterPackages(Builder $query, array $f, array $customerIds): Builder
    {
        return $query
            ->when($f['customer'] ?? null, fn (Builder $q, int $id) => $q->where('p.customer_id', $id))
            ->when($f['type'] ?? null, fn (Builder $q, string $type) => $q->where('p.type', $type))
            ->when($f['template'] ?? null, fn (Builder $q, int $id) => $q->where('p.service_package_id', $id))
            ->when(($f['q'] ?? '') !== '', function (Builder $q) use ($f, $customerIds) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], (string) $f['q']).'%';
                $q->where(fn (Builder $w) => $w->where('p.code', 'like', $like)->orWhere('p.name', 'like', $like)->orWhereIntegerInRaw('p.customer_id', $customerIds));
            });
    }

    /**
     * @param  Collection<int, CustomerPackageUse>  $uses  lượt dùng / bảo hành cần hiện (lượt đã hoàn tác tự bị bỏ)
     * @param  Collection<int, CustomerPackage>  $packages  theo id
     * @return list<array<string, mixed>>
     */
    private function useRows(Collection $uses, Collection $packages): array
    {
        if ($uses->isEmpty()) {
            return [];
        }

        $packageIds = $uses->pluck('customer_package_id')->unique()->all();
        $items = CustomerPackageItem::whereIn('customer_package_id', $packageIds)->get()->keyBy('id');
        $itemCounts = $items->countBy('customer_package_id');
        $order = $this->ordinals($packageIds);
        $staff = StaffDirectory::names($uses->pluck('staff_id')->all());

        $out = [];
        foreach ($uses as $u) {
            $p = $packages[$u->customer_package_id] ?? null;
            if (! $p || ! isset($order[$u->id])) {
                continue;
            }
            [$from, $to] = $order[$u->id];
            $item = $items[$u->customer_package_item_id] ?? null;
            $turn = 'lần '.($from === $to ? $from : "{$from}-{$to}");
            $service = $item && $itemCounts[$p->id] > 1 ? ': '.$item->service_name : ''; // gói nhiều dịch vụ thì ghi rõ dịch vụ nào

            $out[] = [
                'key' => $u->type.':'.$u->id,
                'kind' => $u->type,
                'id' => $u->id,
                'title' => ($u->type === self::WARRANTY ? 'Bảo hành ' : 'Sử dụng ').self::label($p).$service.' '.$turn,
                'happened_at' => $u->used_at?->toIso8601String(),
                'staff' => $staff[$u->staff_id] ?? null,
                'amount' => 0.0,
                'debt_amount' => 0.0,
                'method' => null,
                // Số buổi còn lại ngay sau lượt này, tính theo tổng số buổi hiện tại (đã gồm buổi được tặng)
                'left_text' => $u->type === self::USE && $item && $item->total_qty !== null ? 'Còn '.max(0, $item->total_qty - $to).'/'.$item->total_qty.' buổi' : null,
                'service_name' => $item?->service_name,
                'turn' => $turn,
                'note' => $u->note,
            ] + $this->packageFields($p);
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function packageFields(CustomerPackage $p): array
    {
        return [
            'package_id' => $p->id,
            'code' => $p->code,
            'tag' => $p->type,
            'customer_id' => $p->customer_id,
            'sale_id' => $p->sale_id,
            'cancelled' => $p->cancelled_at !== null,
        ];
    }

    /**
     * Lượt thứ mấy: đếm riêng theo từng dịch vụ của gói và từng loại (dùng / bảo hành), bỏ lượt đã hoàn tác.
     *
     * @param  list<int>  $packageIds
     * @return array<int, array{0: int, 1: int}> [id lượt => [từ lần, đến lần]]
     */
    private function ordinals(array $packageIds): array
    {
        $uses = CustomerPackageUse::whereIn('customer_package_id', $packageIds)->whereIn('type', [self::USE, self::WARRANTY])
            ->whereNotIn('id', CustomerPackageUse::whereIn('customer_package_id', $packageIds)->whereNotNull('reverses_id')->select('reverses_id'))
            ->orderBy('used_at')->orderBy('id')
            ->get(['id', 'type', 'customer_package_id', 'customer_package_item_id', 'quantity']);

        $done = [];
        $out = [];
        foreach ($uses as $u) {
            $key = $u->type.':'.$u->customer_package_id.':'.$u->customer_package_item_id;
            $from = ($done[$key] ?? 0) + 1;
            $done[$key] = $from + max(1, $u->quantity) - 1;
            $out[$u->id] = [$from, $done[$key]];
        }

        return $out;
    }
}
