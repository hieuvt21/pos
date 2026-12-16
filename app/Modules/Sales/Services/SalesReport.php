<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Core\Support\SqlDate;
use App\Modules\Sales\Models\Sale;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Số liệu tổng hợp của hóa đơn bán hàng cho báo cáo (chỉ đọc). Module Reports gọi qua lớp này, không đọc bảng của Sales.
 *
 * Quy ước: hóa đơn tính theo ngày bán (`sold_at`), trả hàng tính theo ngày trả (`returned_at`), nên trả hàng hôm nay
 * của hóa đơn tháng trước làm giảm số liệu hôm nay. "Doanh thu" của một dòng = số khách trả cho dòng đó
 * (`line_total`, cộng thuế nếu giá chưa gồm thuế). Mọi số tiền là số thực, chưa làm tròn.
 */
final class SalesReport
{
    /** @return array{count: int, total: float, tax: float, cost: float, debt: float} */
    public function totals(CarbonInterface $from, CarbonInterface $to): array
    {
        $row = $this->sales($from, $to)
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total), 0) as total, COALESCE(SUM(tax_total), 0) as tax, COALESCE(SUM(debt_amount), 0) as debt')
            ->first();
        $cost = $this->lines($from, $to)->sum(DB::raw('sale_lines.cost_price * sale_lines.quantity'));

        return [
            'count' => (int) $row->cnt,
            'total' => (float) $row->total,
            'tax' => (float) $row->tax,
            'cost' => (float) $cost,
            'debt' => (float) $row->debt,
        ];
    }

    /** Trả hàng trong kỳ: tiền hàng trả, phần thuế và giá vốn của hàng trả. @return array{count: int, amount: float, tax: float, cost: float} */
    public function returnTotals(CarbonInterface $from, CarbonInterface $to): array
    {
        $row = $this->returnLines($from, $to)
            ->selectRaw('COALESCE(SUM(srl.amount), 0) as amount, COALESCE(SUM(sl.tax_amount * srl.quantity / sl.quantity), 0) as tax, COALESCE(SUM(sl.cost_price * srl.quantity), 0) as cost')
            ->first();

        return [
            'count' => DB::table('sale_returns')->whereBetween('returned_at', $this->range($from, $to))->count(),
            'amount' => (float) $row->amount,
            'tax' => (float) $row->tax,
            'cost' => (float) $row->cost,
        ];
    }

    /**
     * Số liệu theo từng mốc (giờ / ngày / tháng, xem `SqlDate`).
     *
     * @return array<string, array{total: float, tax: float, cost: float, count: int, returns: float, return_tax: float, return_cost: float}>
     */
    public function series(CarbonInterface $from, CarbonInterface $to, string $bucket): array
    {
        $out = [];
        $blank = ['total' => 0.0, 'tax' => 0.0, 'cost' => 0.0, 'count' => 0, 'returns' => 0.0, 'return_tax' => 0.0, 'return_cost' => 0.0];

        $key = SqlDate::bucket('sold_at', $bucket);
        foreach ($this->sales($from, $to)->selectRaw("$key as k, COUNT(*) as cnt, SUM(total) as total, SUM(tax_total) as tax")->groupByRaw($key)->get() as $r) {
            $out[$r->k] = ['total' => (float) $r->total, 'tax' => (float) $r->tax, 'count' => (int) $r->cnt] + $blank;
        }

        $key = SqlDate::bucket('sales.sold_at', $bucket);
        foreach ($this->lines($from, $to)->selectRaw("$key as k, SUM(sale_lines.cost_price * sale_lines.quantity) as cost")->groupByRaw($key)->get() as $r) {
            $out[$r->k] = ['cost' => (float) $r->cost] + ($out[$r->k] ?? $blank);
        }

        $key = SqlDate::bucket('sr.returned_at', $bucket);
        $rows = $this->returnLines($from, $to)
            ->selectRaw("$key as k, SUM(srl.amount) as amount, SUM(sl.tax_amount * srl.quantity / sl.quantity) as tax, SUM(sl.cost_price * srl.quantity) as cost")
            ->groupByRaw($key)->get();
        foreach ($rows as $r) {
            $out[$r->k] = ['returns' => (float) $r->amount, 'return_tax' => (float) $r->tax, 'return_cost' => (float) $r->cost] + ($out[$r->k] ?? $blank);
        }

        return $out;
    }

    /** Doanh thu theo loại dòng (product | service | package), đã trừ hàng trả trong kỳ. @return array<string, float> */
    public function byType(CarbonInterface $from, CarbonInterface $to): array
    {
        $out = [];
        foreach ($this->lines($from, $to)->selectRaw('sale_lines.type as t, SUM('.$this->lineRevenue().') as amount')->groupBy('sale_lines.type')->get() as $r) {
            $out[$r->t] = (float) $r->amount;
        }
        foreach ($this->returnLines($from, $to)->selectRaw('sl.type as t, SUM(srl.amount) as amount')->groupBy('sl.type')->get() as $r) {
            $out[$r->t] = ($out[$r->t] ?? 0.0) - (float) $r->amount;
        }

        return $out;
    }

    /**
     * Tiền thu theo phương thức, phần bán nợ, và tiền hoàn cho khách khi trả hàng (theo phương thức hoàn).
     *
     * @return array{methods: array<string, float>, debt: float, refunds: array<string, float>}
     */
    public function payments(CarbonInterface $from, CarbonInterface $to): array
    {
        $methods = DB::table('sale_payments')->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->whereBetween('sales.sold_at', $this->range($from, $to))
            ->selectRaw('sale_payments.method as m, SUM(sale_payments.amount) as amount')->groupBy('sale_payments.method')
            ->pluck('amount', 'm')->map(fn ($v) => (float) $v)->all();

        $refunds = DB::table('sale_returns')->whereBetween('returned_at', $this->range($from, $to))->where('cash_refund', '>', 0)
            ->selectRaw('refund_method as m, SUM(cash_refund) as amount')->groupBy('refund_method')
            ->pluck('amount', 'm')->map(fn ($v) => (float) $v)->all();

        return ['methods' => $methods, 'debt' => (float) $this->sales($from, $to)->sum('debt_amount'), 'refunds' => $refunds];
    }

    /**
     * Từng mặt hàng / dịch vụ / gói đã bán trong kỳ, đã trừ hàng trả trong kỳ.
     *
     * @return list<array{type: string, item_id: int, name: string, unit: ?string, qty: float, revenue: float, tax: float, cost: float}>
     */
    public function items(CarbonInterface $from, CarbonInterface $to): array
    {
        $out = [];
        $rows = $this->lines($from, $to)
            ->selectRaw('sale_lines.type as t, sale_lines.item_id as id, MAX(sale_lines.item_name) as name, MAX(sale_lines.unit_name) as unit,
                SUM(sale_lines.quantity) as qty, SUM('.$this->lineRevenue().') as revenue, SUM(sale_lines.tax_amount) as tax,
                SUM(sale_lines.cost_price * sale_lines.quantity) as cost')
            ->groupBy('sale_lines.type', 'sale_lines.item_id')->get();
        foreach ($rows as $r) {
            $out[$r->t.':'.$r->id] = [
                'type' => $r->t, 'item_id' => (int) $r->id, 'name' => (string) $r->name, 'unit' => $r->unit,
                'qty' => (float) $r->qty, 'revenue' => (float) $r->revenue, 'tax' => (float) $r->tax, 'cost' => (float) $r->cost,
            ];
        }

        $rows = $this->returnLines($from, $to)
            ->selectRaw('sl.type as t, sl.item_id as id, MAX(sl.item_name) as name, MAX(sl.unit_name) as unit, SUM(srl.quantity) as qty,
                SUM(srl.amount) as amount, SUM(sl.tax_amount * srl.quantity / sl.quantity) as tax, SUM(sl.cost_price * srl.quantity) as cost')
            ->groupBy('sl.type', 'sl.item_id')->get();
        foreach ($rows as $r) {
            $k = $r->t.':'.$r->id;
            $item = $out[$k] ?? ['type' => $r->t, 'item_id' => (int) $r->id, 'name' => (string) $r->name, 'unit' => $r->unit, 'qty' => 0.0, 'revenue' => 0.0, 'tax' => 0.0, 'cost' => 0.0];
            $item['qty'] -= (float) $r->qty;
            $item['revenue'] -= (float) $r->amount;
            $item['tax'] -= (float) $r->tax;
            $item['cost'] -= (float) $r->cost;
            $out[$k] = $item;
        }

        return array_values($out);
    }

    /**
     * Doanh số, số hóa đơn và hoa hồng theo nhân viên của dòng (dòng chưa gán thì tính cho người bán của hóa đơn).
     * Khóa 0 = không rõ nhân viên.
     *
     * @return array<int, array{revenue: float, orders: int, commission: float}>
     */
    public function staff(CarbonInterface $from, CarbonInterface $to): array
    {
        $out = [];
        $rows = $this->lines($from, $to)
            ->selectRaw('COALESCE(sale_lines.staff_id, sales.sold_by, 0) as sid, SUM('.$this->lineRevenue().') as revenue,
                COUNT(DISTINCT sale_lines.sale_id) as orders, SUM(sale_lines.commission_amount) as commission')
            ->groupByRaw('COALESCE(sale_lines.staff_id, sales.sold_by, 0)')->get();
        foreach ($rows as $r) {
            $out[(int) $r->sid] = ['revenue' => (float) $r->revenue, 'orders' => (int) $r->orders, 'commission' => (float) $r->commission];
        }

        $rows = $this->returnLines($from, $to)->join('sales as s', 's.id', '=', 'sl.sale_id')
            ->selectRaw('COALESCE(sl.staff_id, s.sold_by, 0) as sid, SUM(srl.amount) as amount, SUM(sl.commission_amount * srl.quantity / sl.quantity) as commission')
            ->groupByRaw('COALESCE(sl.staff_id, s.sold_by, 0)')->get();
        foreach ($rows as $r) {
            $row = $out[(int) $r->sid] ?? ['revenue' => 0.0, 'orders' => 0, 'commission' => 0.0];
            $row['revenue'] -= (float) $r->amount;
            $row['commission'] -= (float) $r->commission;
            $out[(int) $r->sid] = $row;
        }

        return $out;
    }

    /** Khách có tên trên hóa đơn trong kỳ. @return list<int> */
    public function buyerIds(CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->sales($from, $to)->whereNotNull('customer_id')->distinct()->pluck('customer_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Trong các khách cho trước, những khách đã có hóa đơn trước thời điểm `$before`. @param list<int> $ids @return list<int> */
    public function customersBoughtBefore(array $ids, CarbonInterface $before): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            $out = [...$out, ...DB::table('sales')->whereIn('customer_id', $chunk)->where('sold_at', '<', $before->toDateTimeString())
                ->distinct()->pluck('customer_id')->map(fn ($v) => (int) $v)->all()];
        }

        return $out;
    }

    /** Số hóa đơn không chọn khách (khách lẻ) trong kỳ. */
    public function walkinOrders(CarbonInterface $from, CarbonInterface $to): int
    {
        return $this->sales($from, $to)->whereNull('customer_id')->count();
    }

    /** Tiền khách đã mua trong kỳ (trừ hàng trả trong kỳ), nhiều nhất trước. @return array<int, float> [customer_id => số tiền] */
    public function customerSpending(CarbonInterface $from, CarbonInterface $to, int $limit = 20): array
    {
        $out = $this->sales($from, $to)->whereNotNull('customer_id')
            ->selectRaw('customer_id as c, SUM(total) as amount')->groupBy('customer_id')
            ->pluck('amount', 'c')->map(fn ($v) => (float) $v)->all();

        $returns = DB::table('sale_returns')->whereBetween('returned_at', $this->range($from, $to))->whereNotNull('customer_id')
            ->selectRaw('customer_id as c, SUM(refund_total) as amount')->groupBy('customer_id')->pluck('amount', 'c');
        foreach ($returns as $c => $amount) {
            $out[$c] = ($out[$c] ?? 0.0) - (float) $amount;
        }

        arsort($out);

        return array_slice($out, 0, max(1, $limit), true);
    }

    /** Hóa đơn bán của một nhân viên trong kỳ (theo người bán của hóa đơn). @return array{count: int, total: float} */
    public function sellerTotals(int $userId, CarbonInterface $from, CarbonInterface $to): array
    {
        $row = $this->sales($from, $to)->where('sold_by', $userId)->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total), 0) as total')->first();

        return ['count' => (int) $row->cnt, 'total' => (float) $row->total];
    }

    /**
     * Hóa đơn mới nhất (của một người bán nếu có `$sellerId`).
     *
     * @return list<array{id: int, code: string, sold_at: string, customer_name: ?string, customer_phone: ?string, total: float, debt_amount: float, status: string, methods: list<string>}>
     */
    public function recent(int $limit = 10, ?int $sellerId = null): array
    {
        return Sale::query()
            ->with('payments:id,sale_id,method')
            ->when($sellerId, fn ($q) => $q->where('sold_by', $sellerId))
            ->orderByDesc('sold_at')->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get(['id', 'code', 'sold_at', 'customer_name', 'customer_phone', 'total', 'debt_amount', 'status'])
            ->map(fn (Sale $s) => [
                'id' => $s->id,
                'code' => $s->code,
                'sold_at' => $s->sold_at->toIso8601String(),
                'customer_name' => $s->customer_name,
                'customer_phone' => $s->customer_phone,
                'total' => $s->total,
                'debt_amount' => $s->debt_amount,
                'status' => $s->status,
                'methods' => $s->payments->pluck('method')->unique()->map(fn ($m) => PaymentMethods::label($m) ?: $m)->values()->all(),
            ])
            ->all();
    }

    /* ------------------------------------------------------------------ */

    /** @return array{0: string, 1: string} */
    private function range(CarbonInterface $from, CarbonInterface $to): array
    {
        return [$from->toDateTimeString(), $to->toDateTimeString()];
    }

    private function sales(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('sales')->whereBetween('sold_at', $this->range($from, $to));
    }

    private function lines(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('sale_lines')->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->whereBetween('sales.sold_at', $this->range($from, $to));
    }

    private function returnLines(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('sale_return_lines as srl')
            ->join('sale_returns as sr', 'sr.id', '=', 'srl.sale_return_id')
            ->join('sale_lines as sl', 'sl.id', '=', 'srl.sale_line_id')
            ->whereBetween('sr.returned_at', $this->range($from, $to));
    }

    /** Số khách trả cho một dòng: giá đã gồm thuế thì là `line_total`, chưa gồm thì cộng thêm thuế. */
    private function lineRevenue(): string
    {
        return (bool) (Setting::finance()['prices_include_tax'] ?? true)
            ? 'sale_lines.line_total'
            : '(sale_lines.line_total + sale_lines.tax_amount)';
    }
}
