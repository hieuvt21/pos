<?php

namespace App\Modules\Sales\Services;

use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\DocumentNumber;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Inventory\Exceptions\StockException;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\SaleReturn;
use App\Modules\Sales\Models\SaleReturnLine;
use App\Modules\Sales\Support\SaleNotices;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Trả hàng (một phần hoặc toàn bộ) cho hóa đơn đã bán.
 *  - Hoàn tiền theo tỷ lệ số lượng trên giá trị thực thu của dòng (dòng cuối cùng nhận phần dư).
 *  - Hàng quản lý tồn được nhập lại kho theo giá vốn lúc bán; dịch vụ chỉ hoàn tiền.
 *  - Sản phẩm ghép: nhập lại đúng các linh kiện đã xuất lúc bán (bản chụp ở dòng hóa đơn, công thức có sửa cũng không ảnh hưởng).
 *  - Nếu hóa đơn còn nợ: ưu tiên trừ vào công nợ, phần còn lại hoàn cho khách bằng phương thức đã chọn.
 *  - Chi tiêu của khách giảm đúng bằng giá trị hàng trả.
 */
class SaleReturnService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly CustomerService $customers,
        private readonly CatalogService $catalog,
    ) {}

    /**
     * Tính trước số tiền, không ghi gì. `$items` = [['line_id' => int, 'quantity' => float], ...].
     *
     * @return array{lines: list<array>, refund_total: float, debt_offset: float, cash_refund: float}
     */
    public function preview(Sale $sale, array $items): array
    {
        $sale->loadMissing('lines');

        return $this->compute($sale, $sale->lines->keyBy('id'), $items);
    }

    /**
     * @param  list<array{line_id: int, quantity: float|int|string}>  $items
     */
    public function create(Sale $sale, array $items, string $method, ?string $note, int $actorId, ?string $key = null): SaleReturn
    {
        if ($key !== null && ($found = SaleReturn::where('idempotency_key', $key)->first())) {
            return $found;
        }

        try {
            return DB::transaction(fn () => $this->doCreate($sale->id, $items, $method, $note, $actorId, $key));
        } catch (UniqueConstraintViolationException $e) {
            if ($key !== null && ($found = SaleReturn::where('idempotency_key', $key)->first())) {
                return $found;
            }
            throw $e;
        }
    }

    /** Các phiếu trả của hóa đơn, dạng mảng thuần để hiển thị. */
    public function forSale(Sale $sale): array
    {
        return SaleReturn::where('sale_id', $sale->id)->with('lines.saleLine')->orderBy('id')->get()->map(fn (SaleReturn $r) => [
            'id' => $r->id,
            'code' => $r->code,
            'returned_at' => $r->returned_at?->toIso8601String(),
            'refund_total' => $r->refund_total,
            'debt_offset' => $r->debt_offset,
            'cash_refund' => $r->cash_refund,
            'refund_method' => $r->refund_method ? PaymentMethods::label($r->refund_method) : null,
            'note' => $r->note,
            'lines' => $r->lines->map(fn (SaleReturnLine $l) => [
                'name' => $l->saleLine?->item_name,
                'quantity' => $l->quantity,
                'amount' => $l->amount,
            ])->all(),
        ])->all();
    }

    /** Số lượng còn trả được và giá trị còn hoàn được của từng dòng, cho màn chọn hàng trả. */
    public function returnable(Sale $sale): array
    {
        $sale->loadMissing('lines');
        $inclusive = $this->inclusive();

        return $sale->lines->map(fn (SaleLine $l) => [
            'id' => $l->id,
            'type' => $l->type,
            'code' => $l->item_code,
            'name' => $l->item_name,
            'options' => $l->optionsText(),
            'whole' => $l->isAssembled(), // sản phẩm ghép chỉ trả nguyên bộ
            'unit' => $l->unit_name,
            'quantity' => $l->quantity,
            'returned_qty' => $l->returned_qty,
            'remaining' => round($l->quantity - $l->returned_qty, 3),
            'paid' => $this->paid($l, $inclusive),
            'returnable' => $this->returnableLine($l),
        ])->values()->all();
    }

    /* ------------------------------------------------------------------ */

    private function doCreate(int $saleId, array $items, string $method, ?string $note, int $actorId, ?string $key): SaleReturn
    {
        $sale = Sale::whereKey($saleId)->lockForUpdate()->firstOrFail();
        $lines = SaleLine::where('sale_id', $sale->id)->with('components')->lockForUpdate()->get()->keyBy('id');

        $calc = $this->compute($sale, $lines, $items);

        if ($calc['debt_offset'] < $calc['refund_total'] && ! in_array($method, PaymentMethods::keys(), true)) {
            throw ValidationException::withMessages(['method' => 'Chọn phương thức hoàn tiền.']);
        }
        $cash = $calc['cash_refund'];

        $return = SaleReturn::create([
            'code' => DocumentNumber::next('sale_return'),
            'idempotency_key' => $key,
            'sale_id' => $sale->id,
            'customer_id' => $sale->customer_id,
            'refund_total' => $calc['refund_total'],
            'debt_offset' => $calc['debt_offset'],
            'cash_refund' => $cash,
            'refund_method' => $cash > 0 ? $method : null,
            'note' => $this->note($note),
            'created_by' => $actorId,
            'returned_at' => now(),
        ]);

        $restocked = $this->restock($return, $calc['lines'], $lines);

        foreach ($calc['lines'] as $row) {
            /** @var SaleLine $line */
            $line = $lines[$row['line_id']];

            SaleReturnLine::create([
                'sale_return_id' => $return->id,
                'sale_line_id' => $line->id,
                'quantity' => $row['quantity'],
                'amount' => $row['amount'],
                'restocked' => isset($restocked[$line->id]),
            ]);

            $line->forceFill([
                'returned_qty' => round($line->returned_qty + $row['quantity'], 3),
                'returned_amount' => round($line->returned_amount + $row['amount'], 2),
            ])->save();
        }

        $fullyReturned = $lines->every(fn (SaleLine $l) => $l->fresh()->returned_qty >= $l->quantity - 0.0005);
        $sale->forceFill([
            'returned_total' => round($sale->returned_total + $calc['refund_total'], 2),
            'status' => $fullyReturned ? Sale::RETURNED : Sale::PARTIAL_RETURN,
        ])->save();

        if ($sale->customer_id) {
            $this->customers->subtractSpent($sale->customer_id, $calc['refund_total']);
            if ($calc['debt_offset'] > 0) {
                $this->customers->offsetDebt($sale->customer_id, $calc['debt_offset'], 'sale_return', $return->id, $actorId, "Trừ nợ do trả hàng {$return->code}");
            }
        }

        SaleNotices::returned($return, $sale, $actorId);

        return $return;
    }

    /**
     * Nhập hàng trả lại kho theo giá vốn lúc bán, product_id tăng dần (cùng thứ tự với lúc bán, tránh deadlock giữa hai máy).
     * Sản phẩm đã bị "Xóa dữ liệu" (không còn cả bản xóa mềm) thì bỏ qua, chỉ hoàn tiền.
     *
     * @param  list<array{line_id: int, quantity: float}>  $rows
     * @param  Collection<int, SaleLine>  $lines
     * @return array<int, true> [id dòng hóa đơn có hàng nhập lại kho => true]
     */
    private function restock(SaleReturn $return, array $rows, Collection $lines): array
    {
        $items = [];
        foreach ($rows as $row) {
            $line = $lines[$row['line_id']];
            if ($line->type !== SaleLine::PRODUCT) {
                continue;
            }
            if (! $line->isAssembled()) {
                $items[] = [$line->item_id, $row['quantity'], $line->cost_price, $line->id];
            }
            foreach ($line->components as $c) {
                $items[] = [$c->product_id, round($c->quantity * $row['quantity'], 3), $c->unit_cost, $line->id];
            }
        }
        usort($items, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $done = [];
        foreach ($items as [$productId, $qty, $cost, $lineId]) {
            if ($this->catalog->stockProfile($productId) === null) {
                continue;
            }
            try {
                $this->stock->returnToStock($productId, $qty, $cost, 'sale_return', $return);
            } catch (StockException $e) {
                throw ValidationException::withMessages(['items' => $e->getMessage()]);
            }
            $done[$lineId] = true;
        }

        return $done;
    }

    /** @return array{lines: list<array>, refund_total: float, debt_offset: float, cash_refund: float} */
    private function compute(Sale $sale, $lines, array $items): array
    {
        $inclusive = $this->inclusive();
        $wanted = [];
        foreach ($items as $item) {
            $id = (int) ($item['line_id'] ?? 0);
            $qty = round((float) ($item['quantity'] ?? 0), 3);
            if ($qty <= 0) {
                continue;
            }
            $wanted[$id] = ($wanted[$id] ?? 0) + $qty;
        }
        if ($wanted === []) {
            throw ValidationException::withMessages(['items' => 'Chọn ít nhất một mặt hàng để trả.']);
        }

        $out = [];
        $total = 0.0;
        foreach ($wanted as $id => $qty) {
            /** @var SaleLine|null $line */
            $line = $lines[$id] ?? null;
            if (! $line || $line->sale_id !== $sale->id) {
                throw ValidationException::withMessages(['items' => 'Có mặt hàng không thuộc hóa đơn này.']);
            }
            if (! $this->returnableType($line)) {
                throw ValidationException::withMessages(['items' => "“{$line->item_name}” không thể trả tại đây."]);
            }
            $remaining = round($line->quantity - $line->returned_qty, 3);
            if ($qty > $remaining + 0.0004) {
                throw ValidationException::withMessages(['items' => "“{$line->item_name}” chỉ còn trả được ".rtrim(rtrim(number_format($remaining, 3, '.', ''), '0'), '.').'.']);
            }

            if ($line->isAssembled() && floor($qty) != $qty) {
                throw ValidationException::withMessages(['items' => "“{$line->item_name}” là sản phẩm ghép, chỉ trả được nguyên bộ."]);
            }

            $paid = $this->paid($line, $inclusive);
            $left = round($paid - $line->returned_amount, 2);
            $amount = $qty >= $remaining - 0.0004
                ? $left
                : min($left, round($paid * $qty / $line->quantity, $this->decimals()));

            $out[] = ['line_id' => $id, 'name' => $line->item_name, 'quantity' => $qty, 'amount' => max(0.0, $amount)];
            $total += max(0.0, $amount);
        }

        $total = round($total, 2);
        $offset = 0.0;
        if ($sale->customer_id && $sale->debt_amount > 0) {
            $used = (float) SaleReturn::where('sale_id', $sale->id)->sum('debt_offset');
            $offset = min($total, max(0.0, round($sale->debt_amount - $used, 2)), $this->customers->debtBalance($sale->customer_id));
        }

        return ['lines' => $out, 'refund_total' => $total, 'debt_offset' => round($offset, 2), 'cash_refund' => round($total - $offset, 2)];
    }

    private function returnableType(SaleLine $line): bool
    {
        return in_array($line->type, [SaleLine::PRODUCT, SaleLine::SERVICE], true);
    }

    private function returnableLine(SaleLine $line): bool
    {
        return $this->returnableType($line) && $line->returned_qty < $line->quantity - 0.0005;
    }

    /** Giá trị khách thực trả cho dòng: sau mọi khoản giảm, cộng thuế nếu giá chưa gồm thuế. */
    private function paid(SaleLine $line, bool $inclusive): float
    {
        return round($line->line_total + ($inclusive ? 0 : $line->tax_amount), 2);
    }

    private function inclusive(): bool
    {
        return (bool) (Setting::finance()['prices_include_tax'] ?? true);
    }

    private function decimals(): int
    {
        return (int) (Setting::finance()['decimals'] ?? 0);
    }

    private function note(mixed $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : mb_substr($note, 0, 500);
    }
}
