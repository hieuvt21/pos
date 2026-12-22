<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Packages\Services\PackageActivity;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\ServiceCatalog\Services\ServiceCatalogService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Bộ lọc của trang Hóa đơn: danh sách hóa đơn, số tổng và bảng "Mặt hàng đã bán" theo cùng một bộ lọc.
 *
 * Bộ lọc (đã chuẩn hóa bằng `normalize`): kỳ (`Period`, null = mọi ngày), q (mã / tên / SĐT khách), seller
 * (nhân viên: người bán của hóa đơn hoặc nhân viên của dòng), customer (id hoặc 'walkin' = khách lẻ), item
 * ['type','id'] (mặt hàng cụ thể), type (product|service|combo|course, hoặc package = cả combo và liệu trình),
 * method (cash|transfer|card), status (debt = có ghi nợ, returned = có trả hàng), kind (sale = mua hàng, use = sử dụng gói,
 * warranty = bảo hành gói), sort (new|total).
 *
 * Danh sách (`list`) ghép thêm lượt sử dụng / bảo hành gói và gói bán trước đây không qua hóa đơn (Packages\PackageActivity).
 * Các dòng này KHÔNG tính vào `summary` và `items`; số lượng của chúng ở `extras`.
 */
final class SaleSearch
{
    public const TYPES = ['product', 'service', 'combo', 'course', 'package'];

    public const KINDS = ['sale', PackageActivity::USE, PackageActivity::WARRANTY];

    public const STATUSES = ['debt', 'returned'];

    public const SORTS = ['new', 'total'];

    public function __construct(
        private readonly PackageActivity $activity,
        private readonly ServiceCatalogService $services,
    ) {}

    /**
     * Chuẩn hóa tham số trên địa chỉ trang; giá trị sai thì bỏ qua (không báo lỗi).
     *
     * @param  array<string, mixed>  $input
     * @return array{period: ?Period, period_key: string, q: string, seller: ?int, customer: int|string|null, item: ?array{type: string, id: int}, type: ?string, method: ?string, status: ?string, kind: ?string, sort: string}
     */
    public static function normalize(array $input, ?CarbonImmutable $now = null): array
    {
        $text = fn (string $k) => is_string($input[$k] ?? null) || is_int($input[$k] ?? null) ? trim((string) $input[$k]) : '';
        $id = fn (string $k) => ctype_digit($text($k)) && (int) $text($k) > 0 ? (int) $text($k) : null;

        $key = $text('period');
        $period = $key === 'all' ? null : Period::make($key ?: null, $text('from') ?: null, $text('to') ?: null, $now);

        $item = null;
        if (preg_match('/^(product|service|package):(\d+)$/', $text('item'), $m)) {
            $item = ['type' => $m[1], 'id' => (int) $m[2]];
        }

        return [
            'period' => $period,
            'period_key' => $period?->key ?? 'all',
            'q' => mb_substr($text('q'), 0, 100),
            'seller' => $id('seller'),
            'customer' => $text('customer') === 'walkin' ? 'walkin' : $id('customer'),
            'item' => $item,
            'type' => in_array($text('type'), self::TYPES, true) ? $text('type') : null,
            'method' => in_array($text('method'), PaymentMethods::keys(), true) ? $text('method') : null,
            'status' => in_array($text('status'), self::STATUSES, true) ? $text('status') : null,
            'kind' => in_array($text('kind'), self::KINDS, true) ? $text('kind') : null,
            'sort' => in_array($text('sort'), self::SORTS, true) ? $text('sort') : 'new',
        ];
    }

    /**
     * Hóa đơn khớp bộ lọc (chưa sắp xếp).
     *
     * @param  array<string, mixed>  $f
     * @return Builder<Sale>
     */
    public function query(array $f): Builder
    {
        /** @var Period|null $period */
        $period = $f['period'] ?? null;
        $term = (string) ($f['q'] ?? '');
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';
        $digits = preg_replace('/\D+/', '', $term);

        return Sale::query()
            ->when(in_array($f['kind'] ?? null, [PackageActivity::USE, PackageActivity::WARRANTY], true), fn (Builder $q) => $q->whereRaw('1 = 0')) // chỉ xem lượt dùng gói
            ->when($period, fn (Builder $q) => $q->whereBetween('sales.sold_at', [$period->from->toDateTimeString(), $period->to->toDateTimeString()]))
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('sales.code', 'like', $like)
                ->orWhere('sales.customer_name', 'like', $like)
                ->when(strlen((string) $digits) >= 3, fn (Builder $p) => $p->orWhere('sales.customer_phone', 'like', '%'.$digits.'%'))))
            ->when($f['seller'] ?? null, fn (Builder $q, int $sid) => $q->where(fn (Builder $w) => $w
                ->where('sales.sold_by', $sid)
                ->orWhereExists(fn (QueryBuilder $l) => $l->from('sale_lines')->whereColumn('sale_lines.sale_id', 'sales.id')->where('sale_lines.staff_id', $sid))))
            ->when(($f['customer'] ?? null) === 'walkin', fn (Builder $q) => $q->whereNull('sales.customer_id'))
            ->when(is_int($f['customer'] ?? null), fn (Builder $q) => $q->where('sales.customer_id', $f['customer']))
            ->when($f['item'] ?? null, fn (Builder $q, array $item) => $q->whereExists(fn (QueryBuilder $l) => $l->from('sale_lines')
                ->whereColumn('sale_lines.sale_id', 'sales.id')->where('sale_lines.type', $item['type'])->where('sale_lines.item_id', $item['id'])))
            ->when($f['type'] ?? null, fn (Builder $q, string $type) => $q->whereExists(fn (QueryBuilder $l) => $this->whereType($l->from('sale_lines')
                ->whereColumn('sale_lines.sale_id', 'sales.id'), 'sale_lines', $type)))
            ->when($f['method'] ?? null, fn (Builder $q, string $method) => $q->whereExists(fn (QueryBuilder $p) => $p->from('sale_payments')
                ->whereColumn('sale_payments.sale_id', 'sales.id')->where('sale_payments.method', $method)->where('sale_payments.amount', '>', 0)))
            ->when(($f['status'] ?? null) === 'debt', fn (Builder $q) => $q->where('sales.debt_amount', '>', 0))
            ->when(($f['status'] ?? null) === 'returned', fn (Builder $q) => $q->whereIn('sales.status', [Sale::PARTIAL_RETURN, Sale::RETURNED]));
    }

    /**
     * Số tổng theo bộ lọc: số hóa đơn, tổng tiền, đã thu, ghi nợ, đã trả hàng (của chính các hóa đơn này).
     *
     * @param  array<string, mixed>  $f
     * @return array{count: int, total: float, paid: float, debt: float, returned: float}
     */
    public function summary(array $f): array
    {
        $row = $this->query($f)->toBase()
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(sales.total), 0) as t, COALESCE(SUM(sales.paid_total), 0) as p,
                COALESCE(SUM(sales.debt_amount), 0) as d, COALESCE(SUM(sales.returned_total), 0) as r')
            ->first();

        return ['count' => (int) $row->c, 'total' => (float) $row->t, 'paid' => (float) $row->p, 'debt' => (float) $row->d, 'returned' => (float) $row->r];
    }

    /**
     * Ngoài hóa đơn, danh sách của bộ lọc này còn bao nhiêu lượt dùng / bảo hành gói và gói bán không qua hóa đơn.
     *
     * @param  array<string, mixed>  $f
     * @return array{uses: int, sold: int, sold_total: float}
     */
    public function extras(array $f): array
    {
        $filter = $this->activityFilter($f);

        return $filter ? $this->activity->counts($filter) : ['uses' => 0, 'sold' => 0, 'sold_total' => 0.0];
    }

    /**
     * Một trang danh sách, mới nhất trước: hóa đơn (`kind` = 'invoice', kèm nhãn loại hàng, tóm tắt mặt hàng, phương thức thanh
     * toán, nhân viên bán) xen với lượt sử dụng / bảo hành gói (`kind` = 'use' | 'warranty') và gói bán không qua hóa đơn
     * ('sold'), xem `PackageActivity::rows`.
     *
     * @param  array<string, mixed>  $f
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function list(array $f, int $perPage)
    {
        $rows = $this->query($f)->toBase()->selectRaw("'invoice' as kind, sales.id as id, sales.sold_at as happened_at, sales.total as amount");
        $filter = $this->activityFilter($f);
        if ($filter && ($timeline = $this->activity->timeline($filter))) {
            $rows->unionAll($timeline);
        }

        $page = DB::query()->fromSub($rows, 't')
            ->when(($f['sort'] ?? 'new') === 'total', fn (QueryBuilder $q) => $q->orderByDesc('t.amount'))
            ->orderByDesc('t.happened_at')->orderByDesc('t.id')->orderBy('t.kind')
            ->paginate($perPage)->withQueryString();

        $ids = $page->getCollection()->groupBy('kind')->map(fn ($g) => $g->pluck('id')->map(fn ($id) => (int) $id)->all())->all();
        $out = $this->invoiceRows($ids['invoice'] ?? []) + $this->activity->rows(array_diff_key($ids, ['invoice' => true]));

        return $page->setCollection($page->getCollection()->map(fn ($r) => $out[$r->kind.':'.$r->id] ?? null)->filter()->values());
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, array<string, mixed>> khóa "invoice:id"
     */
    private function invoiceRows(array $ids): array
    {
        $sales = Sale::whereIn('id', $ids)->with(['lines:id,sale_id,line_no,type,item_id,item_name', 'payments:id,sale_id,method,amount'])->get();
        $sellers = StaffDirectory::names($sales->pluck('sold_by')->all());
        $types = $this->services->packageTypes($sales->flatMap->lines->where('type', SaleLine::PACKAGE)->pluck('item_id')->all());

        return $sales->mapWithKeys(function (Sale $s) use ($sellers, $types) {
            $lines = $s->lines->sortBy('line_no')->values();
            $names = $lines->pluck('item_name');

            return ['invoice:'.$s->id => [
                'key' => 'invoice:'.$s->id,
                'kind' => 'invoice',
                'id' => $s->id,
                'code' => $s->code,
                'sold_at' => $s->sold_at?->toIso8601String(),
                'customer_id' => $s->customer_id,
                'customer_name' => $s->customer_name,
                'customer_phone' => $s->customer_phone,
                'seller' => $sellers[$s->sold_by] ?? null,
                'items' => $names->take(2)->all(),
                'items_more' => max(0, $names->count() - 2),
                'tags' => $lines->map(fn (SaleLine $l) => self::tag($l->type, $l->item_id, $types))->unique()->values()->all(),
                'methods' => $s->payments->where('amount', '>', 0)->pluck('method')->unique()->values()
                    ->map(fn (string $m) => ['key' => $m, 'label' => PaymentMethods::label($m)])->all(),
                'total' => $s->total,
                'paid_total' => $s->paid_total,
                'debt_amount' => $s->debt_amount,
                'returned_total' => $s->returned_total,
                'status' => $s->status,
            ]];
        })->all();
    }

    /** Nhãn loại của một dòng hàng: product | service | combo | course ('package' nếu mẫu gói không còn). @param array<int, string> $packageTypes */
    public static function tag(string $type, ?int $itemId, array $packageTypes): string
    {
        return $type === SaleLine::PACKAGE ? ($packageTypes[$itemId] ?? $type) : $type;
    }

    private function whereType(QueryBuilder $q, string $table, string $type): QueryBuilder
    {
        return in_array($type, ['combo', 'course'], true)
            ? $q->where("$table.type", SaleLine::PACKAGE)->whereIn("$table.item_id", $this->services->packageIds($type))
            : $q->where("$table.type", $type);
    }

    /** Bộ lọc của trang đổi sang bộ lọc của PackageActivity; null = không có lượt nào khớp. @return array<string, mixed>|null */
    private function activityFilter(array $f): ?array
    {
        $type = $f['type'] ?? null;
        $item = $f['item'] ?? null;
        if (! Features::on('packages')
            || ($f['status'] ?? null) === 'returned'
            || ($f['customer'] ?? null) === 'walkin'
            || in_array($type, [SaleLine::PRODUCT, SaleLine::SERVICE], true)
            || ($item && $item['type'] !== SaleLine::PACKAGE)) {
            return null;
        }
        /** @var Period|null $period */
        $period = $f['period'] ?? null;

        return [
            'kinds' => match ($f['kind'] ?? null) {
                'sale' => [PackageActivity::SOLD],
                null => PackageActivity::KINDS,
                default => [$f['kind']],
            },
            'from' => $period?->from->toDateTimeString(),
            'to' => $period?->to->toDateTimeString(),
            'q' => (string) ($f['q'] ?? ''),
            'customer' => $f['customer'] ?? null,
            'staff' => $f['seller'] ?? null,
            'type' => in_array($type, ['combo', 'course'], true) ? $type : null,
            'template' => $item['id'] ?? null,
            'method' => $f['method'] ?? null,
            'debt' => ($f['status'] ?? null) === 'debt',
        ];
    }

    /**
     * Mặt hàng đã bán trong các hóa đơn khớp bộ lọc, đã trừ phần khách trả lại, doanh thu cao nhất trước.
     * Lọc theo loại / mặt hàng / nhân viên thì chỉ tính đúng các dòng đó (nhân viên của dòng, dòng chưa gán thì người bán).
     *
     * @param  array<string, mixed>  $f
     * @return list<array{key: string, type: string, tag: string, item_id: int, code: ?string, name: string, unit: ?string, qty: float, invoices: int, revenue: float, profit: ?float}>
     */
    public function items(array $f, bool $withProfit): array
    {
        $revenue = (bool) (Setting::finance()['prices_include_tax'] ?? true)
            ? 'sl.line_total'
            : '(sl.line_total + sl.tax_amount)';
        $net = '(sl.quantity - sl.returned_qty)';

        $rows = DB::table('sale_lines as sl')
            ->join('sales', 'sales.id', '=', 'sl.sale_id')
            ->whereIn('sl.sale_id', $this->query($f)->select('sales.id'))
            ->when($f['type'] ?? null, fn (QueryBuilder $q, string $type) => $this->whereType($q, 'sl', $type))
            ->when($f['item'] ?? null, fn (QueryBuilder $q, array $item) => $q->where('sl.type', $item['type'])->where('sl.item_id', $item['id']))
            ->when($f['seller'] ?? null, fn (QueryBuilder $q, int $sid) => $q->whereRaw('COALESCE(sl.staff_id, sales.sold_by) = ?', [$sid]))
            ->selectRaw("sl.type as t, sl.item_id as id, MAX(sl.item_code) as code, MAX(sl.item_name) as name, MAX(sl.unit_name) as unit,
                SUM($net) as qty, COUNT(DISTINCT sl.sale_id) as invoices, SUM($revenue - sl.returned_amount) as revenue,
                SUM(sl.tax_amount * $net / sl.quantity) as tax, SUM(sl.cost_price * $net) as cost")
            ->groupBy('sl.type', 'sl.item_id')
            ->get();

        $types = $this->services->packageTypes($rows->where('t', SaleLine::PACKAGE)->pluck('id')->all());

        return $rows
            ->map(fn ($r) => [
                'key' => $r->t.':'.$r->id,
                'type' => (string) $r->t,
                'tag' => self::tag((string) $r->t, (int) $r->id, $types),
                'item_id' => (int) $r->id,
                'code' => $r->code,
                'name' => (string) $r->name,
                'unit' => $r->unit,
                'qty' => round((float) $r->qty, 3),
                'invoices' => (int) $r->invoices,
                'revenue' => round((float) $r->revenue, 2),
                'profit' => $withProfit ? round((float) $r->revenue - (float) $r->tax - (float) $r->cost, 2) : null,
            ])
            ->sortBy([['revenue', 'desc'], ['qty', 'desc'], ['name', 'asc']])
            ->values()->all();
    }

    /**
     * Gợi ý mặt hàng đã từng bán (theo tên / mã trên hóa đơn, kể cả hàng đã ngừng bán).
     *
     * @return list<array{key: string, type: string, tag: string, id: int, code: ?string, name: string}>
     */
    public function itemOptions(string $term, int $limit = 15): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';

        $rows = DB::table('sale_lines')
            ->where(fn (QueryBuilder $q) => $q->where('item_name', 'like', $like)->orWhere('item_code', 'like', $like))
            ->selectRaw('type, item_id, MAX(item_code) as code, MAX(item_name) as name, MAX(id) as last_id')
            ->groupBy('type', 'item_id')
            ->orderByDesc('last_id')
            ->limit($limit)
            ->get();
        $types = $this->services->packageTypes($rows->where('type', SaleLine::PACKAGE)->pluck('item_id')->all());

        return $rows
            ->map(fn ($r) => ['key' => $r->type.':'.$r->item_id, 'type' => (string) $r->type, 'tag' => self::tag((string) $r->type, (int) $r->item_id, $types), 'id' => (int) $r->item_id, 'code' => $r->code, 'name' => (string) $r->name])
            ->all();
    }

    /** Tên mặt hàng (bản chụp gần nhất trên hóa đơn) để hiện ở nhãn bộ lọc. @param array{type: string, id: int} $item */
    public function itemName(array $item): ?string
    {
        return DB::table('sale_lines')->where('type', $item['type'])->where('item_id', $item['id'])->orderByDesc('id')->value('item_name');
    }

    /** Phương thức thanh toán dùng cho ô lọc. @return list<array{value: string, label: string}> */
    public static function methodOptions(): array
    {
        return PaymentMethods::options();
    }
}
