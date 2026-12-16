<?php

namespace App\Modules\Packages\Services;

use App\Modules\Core\Support\SqlDate;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Số liệu tổng hợp của combo / liệu trình cho báo cáo (chỉ đọc).
 *
 * "Bán trực tiếp" = gói bán ở trang Gói của khách (không qua hóa đơn POS, `sale_id` rỗng); gói bán trong giỏ POS
 * đã nằm trong số liệu của Bán hàng nên không cộng lại ở đây. "Hoàn tiền" = tiền trả lại khi hủy gói (mọi gói),
 * tính theo ngày hủy.
 */
final class PackageReport
{
    /** @return array{count: int, total: float, debt: float, refunds: float, refund_count: int} */
    public function totals(CarbonInterface $from, CarbonInterface $to): array
    {
        $row = $this->direct($from, $to)->selectRaw('COUNT(*) as cnt, COALESCE(SUM(price), 0) as total, COALESCE(SUM(debt_amount), 0) as debt')->first();
        $refund = $this->refunds($from, $to)->selectRaw('COUNT(*) as cnt, COALESCE(SUM(refund_amount), 0) as amount')->first();

        return [
            'count' => (int) $row->cnt,
            'total' => (float) $row->total,
            'debt' => (float) $row->debt,
            'refunds' => (float) $refund->amount,
            'refund_count' => (int) $refund->cnt,
        ];
    }

    /** @return array<string, array{total: float, count: int, refunds: float}> theo mốc của `SqlDate` */
    public function series(CarbonInterface $from, CarbonInterface $to, string $bucket): array
    {
        $out = [];
        $key = SqlDate::bucket('purchased_at', $bucket);
        foreach ($this->direct($from, $to)->selectRaw("$key as k, COUNT(*) as cnt, SUM(price) as total")->groupByRaw($key)->get() as $r) {
            $out[$r->k] = ['total' => (float) $r->total, 'count' => (int) $r->cnt, 'refunds' => 0.0];
        }

        $key = SqlDate::bucket('cancelled_at', $bucket);
        foreach ($this->refunds($from, $to)->selectRaw("$key as k, SUM(refund_amount) as amount")->groupByRaw($key)->get() as $r) {
            $out[$r->k] = ['refunds' => (float) $r->amount] + ($out[$r->k] ?? ['total' => 0.0, 'count' => 0]);
        }

        return $out;
    }

    /** Tiền thu lúc bán trực tiếp theo phương thức, và tiền hoàn khi hủy gói theo phương thức. @return array{methods: array<string, float>, refunds: array<string, float>} */
    public function payments(CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'methods' => $this->direct($from, $to)->where('paid_amount', '>', 0)->whereNotNull('payment_method')
                ->selectRaw('payment_method as m, SUM(paid_amount) as amount')->groupBy('payment_method')
                ->pluck('amount', 'm')->map(fn ($v) => (float) $v)->all(),
            'refunds' => $this->refunds($from, $to)->selectRaw('refund_method as m, SUM(refund_amount) as amount')->groupBy('refund_method')
                ->pluck('amount', 'm')->map(fn ($v) => (float) $v)->all(),
        ];
    }

    /**
     * Theo nhân viên: gói bán trực tiếp (doanh số, số gói, hoa hồng bán) và lượt làm dịch vụ từ gói (số buổi, hoa hồng thực hiện, đã trừ lượt hoàn).
     *
     * @return array<int, array{revenue: float, orders: int, commission: float, uses: int, use_commission: float}>
     */
    public function staff(CarbonInterface $from, CarbonInterface $to): array
    {
        $blank = ['revenue' => 0.0, 'orders' => 0, 'commission' => 0.0, 'uses' => 0, 'use_commission' => 0.0];
        $out = [];

        $rows = $this->direct($from, $to)->selectRaw('COALESCE(sold_by, 0) as sid, COUNT(*) as cnt, SUM(price) as total, SUM(sale_commission) as commission')
            ->groupByRaw('COALESCE(sold_by, 0)')->get();
        foreach ($rows as $r) {
            $out[(int) $r->sid] = ['revenue' => (float) $r->total, 'orders' => (int) $r->cnt, 'commission' => (float) $r->commission] + $blank;
        }

        $rows = DB::table('customer_package_uses')->whereBetween('used_at', $this->range($from, $to))
            ->selectRaw("COALESCE(staff_id, 0) as sid, SUM(CASE WHEN type = 'reverse' THEN -quantity ELSE quantity END) as uses, SUM(commission) as commission")
            ->groupByRaw('COALESCE(staff_id, 0)')->get();
        foreach ($rows as $r) {
            $out[(int) $r->sid] = ['uses' => (int) $r->uses, 'use_commission' => (float) $r->commission] + ($out[(int) $r->sid] ?? $blank);
        }

        return $out;
    }

    /** Tiền gói khách mua trực tiếp trong kỳ (trừ hoàn tiền trong kỳ). @return array<int, float> [customer_id => số tiền] */
    public function customerSpending(CarbonInterface $from, CarbonInterface $to): array
    {
        $out = $this->direct($from, $to)->selectRaw('customer_id as c, SUM(price) as amount')->groupBy('customer_id')
            ->pluck('amount', 'c')->map(fn ($v) => (float) $v)->all();
        foreach ($this->refunds($from, $to)->selectRaw('customer_id as c, SUM(refund_amount) as amount')->groupBy('customer_id')->pluck('amount', 'c') as $c => $amount) {
            $out[$c] = ($out[$c] ?? 0.0) - (float) $amount;
        }

        return $out;
    }

    /** Khách mua gói trực tiếp trong kỳ. @return list<int> */
    public function buyerIds(CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->direct($from, $to)->distinct()->pluck('customer_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Trong các khách cho trước, những khách đã mua gói (bất kỳ cách nào) trước thời điểm `$before`. @param list<int> $ids @return list<int> */
    public function customersBoughtBefore(array $ids, CarbonInterface $before): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            $out = [...$out, ...DB::table('customer_packages')->whereIn('customer_id', $chunk)->where('purchased_at', '<', $before->toDateTimeString())
                ->distinct()->pluck('customer_id')->map(fn ($v) => (int) $v)->all()];
        }

        return $out;
    }

    /** Số buổi đã làm từ gói trong kỳ (đã trừ lượt hoàn). */
    public function usesCount(CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) DB::table('customer_package_uses')->whereBetween('used_at', $this->range($from, $to))
            ->sum(DB::raw("CASE WHEN type = 'reverse' THEN -quantity ELSE quantity END"));
    }

    /* ------------------------------------------------------------------ */

    /** @return array{0: string, 1: string} */
    private function range(CarbonInterface $from, CarbonInterface $to): array
    {
        return [$from->toDateTimeString(), $to->toDateTimeString()];
    }

    private function direct(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('customer_packages')->whereNull('sale_id')->whereBetween('purchased_at', $this->range($from, $to));
    }

    private function refunds(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('customer_packages')->whereNotNull('cancelled_at')->where('refund_amount', '>', 0)
            ->whereBetween('cancelled_at', $this->range($from, $to));
    }
}
