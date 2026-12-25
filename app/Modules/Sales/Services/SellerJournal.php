<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Support\SqlDate;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Hóa đơn đã bán của từng nhân viên, cho nhật ký công việc (chỉ đọc). Module Giao việc gọi qua lớp này.
 *
 * Tính cho người bán của cả hóa đơn (`sold_by`), theo ngày bán. App không có "hủy hóa đơn": hóa đơn đã trả hết hàng
 * (`returned`) coi như hủy nên không tính, trả một phần vẫn tính.
 * `$except`: truy vấn trả một cột id hóa đơn cần bỏ qua (hóa đơn đã giao cho người khác làm), không được có giá trị null.
 * `$sellerId` null = hóa đơn của các tài khoản đã xóa.
 */
final class SellerJournal
{
    /** Tối đa bấy nhiêu mặt hàng trong một dòng nhật ký. */
    private const ITEMS = 3;

    /** @return array<int, int> [id người bán => số hóa đơn], khóa 0 = tài khoản đã xóa */
    public function counts(CarbonInterface $from, CarbonInterface $to, QueryBuilder $except): array
    {
        return $this->sales($from, $to, $except)->toBase()
            ->selectRaw('sold_by, COUNT(*) as cnt')->groupBy('sold_by')->get()
            ->mapWithKeys(fn (object $r) => [(int) $r->sold_by => (int) $r->cnt])->all();
    }

    /** @return array<string, int> ['YYYY-MM-DD' => số hóa đơn] của một người */
    public function days(?int $sellerId, CarbonInterface $from, CarbonInterface $to, QueryBuilder $except): array
    {
        $day = SqlDate::bucket('sold_at', SqlDate::DAY);

        return $this->sales($from, $to, $except)->where('sold_by', $sellerId)->toBase()
            ->selectRaw("$day as d, COUNT(*) as cnt")->groupByRaw($day)->pluck('cnt', 'd')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Hóa đơn của một người trong các ngày này, sớm trước. Không trả số tiền.
     *
     * @param  list<string>  $dates  'YYYY-MM-DD'
     * @return list<array{id: int, code: string, date: string, time: string, customer_name: ?string, items: string}>
     */
    public function list(?int $sellerId, array $dates, QueryBuilder $except, int $limit = 200): array
    {
        if ($dates === []) {
            return [];
        }

        return $this->valid($except)->where('sold_by', $sellerId)
            ->where(function (Builder $w) use ($dates) {
                foreach ($dates as $date) {
                    $day = CarbonImmutable::parse($date);
                    $w->orWhereBetween('sold_at', [$day->startOfDay()->toDateTimeString(), $day->endOfDay()->toDateTimeString()]);
                }
            })
            ->with('lines:id,sale_id,line_no,item_name,quantity,returned_qty')
            ->orderBy('sold_at')->orderBy('id')->limit($limit)
            ->get(['id', 'code', 'sold_at', 'customer_name'])
            ->map(fn (Sale $s) => [
                'id' => $s->id,
                'code' => $s->code,
                'date' => $s->sold_at->toDateString(),
                'time' => $s->sold_at->format('H:i'),
                'customer_name' => $s->customer_name,
                'items' => $this->items($s),
            ])->values()->all();
    }

    /** "Máy lọc nước, Lõi lọc × 2 và 3 mặt hàng khác", bỏ hàng đã trả hết. */
    private function items(Sale $sale): string
    {
        $lines = $sale->lines->filter(fn (SaleLine $l) => $l->quantity - $l->returned_qty > 0)->values();
        $names = $lines->take(self::ITEMS)->map(function (SaleLine $l) {
            $qty = round($l->quantity - $l->returned_qty, 3);

            return $l->item_name.($qty === 1.0 ? '' : ' × '.rtrim(rtrim(number_format($qty, 3, ',', '.'), '0'), ','));
        })->implode(', ');
        $more = $lines->count() - self::ITEMS;

        return $names.($more > 0 ? " và {$more} mặt hàng khác" : '');
    }

    /** @return Builder<Sale> */
    private function sales(CarbonInterface $from, CarbonInterface $to, QueryBuilder $except): Builder
    {
        return $this->valid($except)->whereBetween('sold_at', [$from->toDateTimeString(), $to->toDateTimeString()]);
    }

    /** @return Builder<Sale> */
    private function valid(QueryBuilder $except): Builder
    {
        return Sale::query()->where('status', '!=', Sale::RETURNED)->whereNotIn('id', $except);
    }
}
