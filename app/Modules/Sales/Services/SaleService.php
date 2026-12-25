<?php

namespace App\Modules\Sales\Services;

use App\Modules\Catalog\Exceptions\AssemblyException;
use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\Commission;
use App\Modules\Core\Support\CustomerTiers;
use App\Modules\Core\Support\DocumentNumber;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\Money;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Inventory\Exceptions\StockException;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Packages\Services\PackageActivity;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\SaleLineComponent;
use App\Modules\Sales\Support\SaleAssignment;
use App\Modules\Sales\Support\SaleNotices;
use App\Modules\ServiceCatalog\Services\ServiceCatalogService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * API công khai của module Bán hàng.
 *
 * - `quote()` chỉ tính tiền (không ghi gì) để màn POS hiện đúng số server sẽ chốt.
 * - `checkout()` lập hóa đơn trong một transaction: trừ kho, ghi nợ, cộng chi tiêu khách, chốt hoa hồng.
 *   Giá luôn lấy từ Catalog / ServiceCatalog ở server, không tin giá do trình duyệt gửi.
 * - Cùng `idempotency_key` thì chỉ ra một hóa đơn (bấm đúp, mạng chập chờn).
 *
 * Thứ tự giảm giá: giảm theo dòng -> giảm theo hạng thành viên -> giảm cả hóa đơn (theo % hoặc số tiền).
 * Phần giảm theo hạng và giảm cả hóa đơn được chia cho từng dòng theo tỷ lệ thành tiền, để hoa hồng,
 * lợi nhuận và trả hàng sau này tính được theo từng dòng.
 */
class SaleService
{
    public function __construct(
        private readonly CatalogService $catalog,
        private readonly ServiceCatalogService $services,
        private readonly StockService $stock,
        private readonly CustomerService $customers,
        private readonly PackageService $packages,
        private readonly PackageActivity $activity,
    ) {}

    /**
     * Tính tiền một giỏ hàng, không ghi gì.
     *
     * $data: customer_id?, sold_by, price_list_id?, apply_tier? (mặc định true), discount_type?, discount_value?,
     *        lines[]: {type: product|service|package, id, qty, options?, price_list_id?, price?, discount_type?, discount_value?, staff_id?}
     *        price: giá một đơn vị do người bán sửa cho riêng đơn này (bỏ trống = giá gốc)
     *        options: id các lựa chọn của sản phẩm ghép (bỏ trống = lựa chọn mặc định)
     * $options: allow_discount (bool, mặc định true), allow_price (bool, mặc định false)
     *
     * @return array{customer: ?array, sold_by: int, lines: list<array>, totals: array}
     */
    public function quote(array $data, array $options = []): array
    {
        $built = $this->build($data, (bool) ($options['allow_discount'] ?? true), (bool) ($options['allow_price'] ?? false));

        return [
            'customer' => $built['customer'],
            'sold_by' => $built['sold_by'],
            // Giá vốn không gửi xuống trình duyệt (thu ngân không có quyền xem giá vốn)
            'lines' => array_map(fn (array $l) => array_diff_key($l, ['cost_price' => 1, 'track_stock' => 1, 'components' => 1]), $built['lines']),
            'totals' => $built['totals'],
        ];
    }

    /**
     * Lập hóa đơn. Ngoài các khóa của `quote()`: payments[]: {method, amount}, note?, idempotency_key?, expected_total?, sold_at?,
     * task?: {staff[], title, date, time?, address?, note?} (nhân viên thực hiện: tạo luôn việc của hóa đơn, xem SaleAssignment).
     * $options: allow_discount, allow_price, allow_debt, allow_backdate, allow_assign (bool, mặc định false).
     * `sold_at` (ngày giờ hóa đơn, vd nhập bù hóa đơn hôm qua) cần quyền `allow_backdate` và không được ở tương lai.
     * Sổ kho, công nợ vẫn ghi theo thời điểm nhập thực tế.
     *
     * `expected_total` là tổng tiền màn POS đang hiện; lệch với số server tính thì không lập hóa đơn (giá vừa đổi).
     */
    public function checkout(array $data, int $actorId, array $options = []): Sale
    {
        $key = ($data['idempotency_key'] ?? null) ?: null;

        try {
            return DB::transaction(fn () => $this->doCheckout($data, $actorId, $options, $key));
        } catch (UniqueConstraintViolationException $e) {
            if ($key && ($existing = Sale::where('idempotency_key', $key)->first())) {
                return $existing->load(['lines', 'payments']);
            }
            throw $e;
        }
    }

    /**
     * Chi tiết một hóa đơn dạng mảng thuần cho trang xem và in.
     * `lines[].tag`: nhãn loại (product | service | combo | course | package). `lines[].package`: gói đã cấp từ dòng này kèm
     * các lượt đã dùng / bảo hành (xem PackageActivity::forPackages), null nếu không phải dòng gói.
     * `lines[].options`, `lines[].components`: lựa chọn và linh kiện đã xuất kho của sản phẩm ghép (số lượng tính cho cả dòng).
     *
     * @return array<string, mixed>
     */
    public function detail(Sale $sale): array
    {
        $sale->loadMissing(['lines.components', 'payments']);
        $names = StaffDirectory::names([$sale->sold_by, $sale->created_by, ...$sale->lines->pluck('staff_id')->all()]);
        $packageLines = $sale->lines->where('type', SaleLine::PACKAGE);
        $types = $this->services->packageTypes($packageLines->pluck('item_id')->all());
        $owned = Features::on('packages') ? $this->activity->forPackages($packageLines->pluck('customer_package_id')->all()) : [];

        return [
            'id' => $sale->id,
            'code' => $sale->code,
            'status' => $sale->status,
            'sold_at' => $sale->sold_at?->toIso8601String(),
            'customer_id' => $sale->customer_id,
            'customer_name' => $sale->customer_name,
            'customer_phone' => $sale->customer_phone,
            'seller' => $names[$sale->sold_by] ?? null,
            'cashier' => $names[$sale->created_by] ?? null,
            'gross_total' => $sale->gross_total,
            'line_discount_total' => $sale->line_discount_total,
            'subtotal' => $sale->subtotal,
            'tier_name' => $sale->tier_name,
            'tier_percent' => $sale->tier_percent,
            'tier_discount' => $sale->tier_discount,
            'discount_type' => $sale->discount_type,
            'discount_value' => $sale->discount_value,
            'discount_amount' => $sale->discount_amount,
            'tax_total' => $sale->tax_total,
            'rounding_amount' => $sale->rounding_amount,
            'total' => $sale->total,
            'paid_total' => $sale->paid_total,
            'change_amount' => $sale->change_amount,
            'debt_amount' => $sale->debt_amount,
            'returned_total' => $sale->returned_total,
            'note' => $sale->note,
            'lines' => $sale->lines->map(fn (SaleLine $l) => [
                'id' => $l->id,
                'type' => $l->type,
                'tag' => SaleSearch::tag($l->type, $l->item_id, $types),
                'code' => $l->item_code,
                'name' => $l->item_name,
                'options' => $l->optionsText(),
                'components' => $l->components->map(fn (SaleLineComponent $c) => [
                    'name' => $c->name, 'unit' => $c->unit_name, 'quantity' => round($c->quantity * $l->quantity, 3),
                ])->all(),
                'unit' => $l->unit_name,
                'quantity' => $l->quantity,
                'unit_price' => $l->unit_price,
                'list_price' => $l->list_price, // giá gốc, chỉ có khi người bán đã sửa giá dòng này
                'gross' => $l->gross,
                'discount_type' => $l->discount_type,
                'discount_value' => $l->discount_value,
                'discount_amount' => $l->discount_amount,
                'invoice_discount' => $l->invoice_discount,
                'line_total' => $l->line_total,
                'tax_rate' => $l->tax_rate,
                'tax_amount' => $l->tax_amount,
                'staff' => $names[$l->staff_id] ?? null,
                'commission_amount' => $l->commission_amount,
                'returned_qty' => $l->returned_qty,
                'customer_package_id' => $l->customer_package_id,
                'package' => $owned[$l->customer_package_id] ?? null,
            ])->values()->all(),
            'payments' => $sale->payments->map(fn ($p) => [
                'method' => $p->method,
                'label' => PaymentMethods::label($p->method),
                'amount' => $p->amount,
            ])->values()->all(),
        ];
    }

    /**
     * Thông tin gọn của một hóa đơn theo id để module khác gắn vào (vd Giao việc): khách và các mặt hàng còn lại sau khi trả hàng.
     *
     * @return array{id: int, code: string, customer_id: ?int, customer_name: ?string, customer_phone: ?string, items: list<array{line_id: int, name: string, options: ?string, quantity: float, unit: ?string}>}|null
     */
    public function brief(int $id): ?array
    {
        $sale = Sale::with('lines')->find($id);

        return $sale === null ? null : [
            'id' => $sale->id,
            'code' => $sale->code,
            'customer_id' => $sale->customer_id,
            'customer_name' => $sale->customer_name,
            'customer_phone' => $sale->customer_phone,
            'items' => $sale->lines->filter(fn (SaleLine $l) => $l->quantity - $l->returned_qty > 0)->map(fn (SaleLine $l) => [
                'line_id' => $l->id,
                'name' => $l->item_name,
                'options' => $l->optionsText(),
                'quantity' => round($l->quantity - $l->returned_qty, 3),
                'unit' => $l->unit_name,
            ])->values()->all(),
        ];
    }

    /* ------------------------------------------------------------------ */

    private function doCheckout(array $data, int $actorId, array $options, ?string $key): Sale
    {
        if ($key && ($existing = Sale::where('idempotency_key', $key)->first())) {
            return $existing->load(['lines', 'payments']);
        }

        $task = SaleAssignment::from($data, (bool) ($options['allow_assign'] ?? false)); // sai thì báo trước khi ghi gì
        $decimals = $this->decimals();
        $soldAt = $this->soldAt($data['sold_at'] ?? null, (bool) ($options['allow_backdate'] ?? false));
        $built = $this->build($data, (bool) ($options['allow_discount'] ?? false), (bool) ($options['allow_price'] ?? false));
        $totals = $built['totals'];
        $total = $totals['total'];

        if (isset($data['expected_total']) && is_numeric($data['expected_total'])
            && abs(round((float) $data['expected_total'], $decimals) - $total) > 0.0001) {
            throw ValidationException::withMessages(['expected_total' => 'Tổng tiền đã thay đổi so với màn hình. Vui lòng kiểm tra lại giỏ hàng.']);
        }

        [$payments, $paid, $change] = $this->settle($data['payments'] ?? [], $total, $decimals);
        $debt = round($total - $paid, $decimals);
        $customer = $built['customer'];

        if ($debt > 0) {
            if (! ($options['allow_debt'] ?? false)) {
                throw ValidationException::withMessages(['payments' => 'Số tiền thu chưa đủ và bạn không có quyền ghi nợ.']);
            }
            if (! $customer) {
                throw ValidationException::withMessages(['customer_id' => 'Vui lòng chọn khách hàng để ghi nợ.']);
            }
        }

        $sale = Sale::create([
            'code' => DocumentNumber::next('invoice', $soldAt),
            'idempotency_key' => $key,
            'customer_id' => $customer['id'] ?? null,
            'customer_name' => $customer['name'] ?? null,
            'customer_phone' => $customer['phone'] ?? null,
            'gross_total' => $totals['gross_total'],
            'line_discount_total' => $totals['line_discount_total'],
            'subtotal' => $totals['subtotal'],
            'tier_name' => $totals['tier_name'],
            'tier_percent' => $totals['tier_percent'],
            'tier_discount' => $totals['tier_discount'],
            'discount_type' => $totals['discount_type'],
            'discount_value' => $totals['discount_value'],
            'discount_amount' => $totals['discount_amount'],
            'tax_total' => $totals['tax_total'],
            'rounding_amount' => $totals['rounding_amount'],
            'total' => $total,
            'paid_total' => $paid,
            'change_amount' => $change,
            'debt_amount' => $debt,
            'status' => Sale::COMPLETED,
            'note' => $this->note($data['note'] ?? null),
            'sold_by' => $built['sold_by'],
            'created_by' => $actorId,
            'sold_at' => $soldAt,
        ]);

        // Trừ kho theo product_id tăng dần (tránh deadlock giữa hai máy). Một sản phẩm nằm ở nhiều dòng thì trừ một lần.
        $costs = $this->issueStock($sale, $built['lines']);

        foreach ($built['lines'] as $i => $line) {
            $components = array_map(fn (array $c) => ['unit_cost' => $costs[$c['product_id']] ?? $c['cost_price']] + $c, $line['components'] ?? []);
            $saleLine = $sale->lines()->create([
                'line_no' => $i + 1,
                'type' => $line['type'],
                'item_id' => $line['item_id'],
                'item_code' => $line['code'],
                'item_name' => mb_substr($line['name'], 0, 150), // cột chứa 150 ký tự, tên sản phẩm có thể dài hơn
                'options' => $line['options'],
                'unit_name' => $line['unit'],
                'quantity' => $line['qty'],
                'unit_price' => $line['unit_price'],
                'list_price' => $line['list_price'],
                'gross' => $line['gross'],
                'discount_type' => $line['discount_type'],
                'discount_value' => $line['discount_value'],
                'discount_amount' => $line['discount_amount'],
                'invoice_discount' => $line['invoice_discount'],
                'line_total' => $line['line_total'],
                'tax_rate' => $line['tax_rate'],
                'tax_amount' => $line['tax_amount'],
                'cost_price' => match (true) {
                    $line['components'] !== null => round(array_sum(array_map(fn (array $c) => $c['qty'] * $c['unit_cost'], $components)), 2),
                    $line['type'] === SaleLine::PRODUCT => $costs[$line['item_id']] ?? $line['cost_price'],
                    default => 0,
                },
                'price_list_id' => $line['price_list_id'],
                'staff_id' => $line['staff_id'],
                'commission_type' => $line['commission_type'],
                'commission_value' => $line['commission_value'],
                'commission_amount' => $line['commission_amount'],
            ]);

            foreach ($components as $c) {
                $saleLine->components()->create([
                    'product_id' => $c['product_id'], 'name' => $c['name'], 'unit_name' => $c['unit'],
                    'quantity' => $c['qty'], 'unit_cost' => $c['unit_cost'],
                ]);
            }
            if ($line['type'] === SaleLine::PACKAGE) {
                $this->issuePackage($sale, $saleLine, $line, $customer, $actorId);
            }
        }

        foreach ($payments as $method => $amount) {
            $sale->payments()->create(['method' => $method, 'amount' => $amount]);
        }

        if ($customer) {
            if ($total > 0) {
                $this->customers->addSpent($customer['id'], $total);
            }
            if ($debt > 0) {
                $this->customers->addDebt($customer['id'], $debt, 'sale', $sale->id, $actorId, 'Hóa đơn '.$sale->code);
            }
        }

        // Hóa đơn và việc cùng một transaction: có hóa đơn thì chắc chắn đã giao việc. Làm trước khi báo "Đơn mới"
        if ($task) {
            SaleAssignment::save($sale->id, $task, $actorId);
        }

        SaleNotices::created($sale, $actorId, $customer && $debt > 0 ? $this->customers->debtBalance($customer['id']) : null);

        return $sale->load(['lines', 'payments']);
    }

    /**
     * Gộp các khoản thanh toán theo phương thức, tách tiền thừa (chỉ trả lại từ tiền mặt).
     *
     * @return array{0: array<string, float>, 1: float, 2: float} [phương thức => số tiền, đã thu, tiền thừa]
     */
    private function settle(mixed $rows, float $total, int $decimals): array
    {
        $payments = [];
        $sum = 0.0;

        foreach (is_array($rows) ? array_values($rows) : [] as $i => $row) {
            $amount = round((float) ($row['amount'] ?? 0), $decimals);
            if ($amount <= 0) {
                continue;
            }
            $method = (string) ($row['method'] ?? '');
            if (! in_array($method, PaymentMethods::keys(), true)) {
                throw ValidationException::withMessages(["payments.$i.method" => 'Phương thức thanh toán không hợp lệ.']);
            }
            $payments[$method] = round(($payments[$method] ?? 0) + $amount, $decimals);
            $sum = round($sum + $amount, $decimals);
        }

        $change = round(max(0.0, $sum - $total), $decimals);
        if ($change > 0) {
            if (($payments[PaymentMethods::CASH] ?? 0) < $change) {
                throw ValidationException::withMessages(['payments' => 'Số tiền thu lớn hơn hóa đơn. Tiền thừa chỉ trả lại được từ tiền mặt.']);
            }
            $payments[PaymentMethods::CASH] = round($payments[PaymentMethods::CASH] - $change, $decimals);
            if ($payments[PaymentMethods::CASH] <= 0) {
                unset($payments[PaymentMethods::CASH]);
            }
        }

        return [$payments, round(min($sum, $total), $decimals), $change];
    }

    /**
     * Cấp gói cho khách từ một dòng hóa đơn. Giá gói = số khách thực trả cho dòng (sau mọi khoản giảm).
     * Tiền, công nợ và chi tiêu do hóa đơn ghi, nên gói được cấp ở chế độ gắn hóa đơn (`sale_id`).
     */
    private function issuePackage(Sale $sale, SaleLine $saleLine, array $line, array $customer, int $actorId): void
    {
        $list = $line['list_price'] ?? $line['unit_price']; // giá gốc của gói
        $package = $this->packages->issue([
            'customer_id' => $customer['id'],
            'service_package_id' => $line['item_id'],
            'sold_by' => $line['staff_id'],
            'created_by' => $actorId,
            'discount_type' => 'amount',
            'list_price' => max($list, $line['line_total']), // sửa giá cao hơn giá gói: gói ghi đúng số khách trả
            'discount_value' => max(0.0, round($list - $line['line_total'], 2)),
            'sale_id' => $sale->id,
            'purchased_at' => $sale->sold_at,
            'note' => 'Bán qua hóa đơn '.$sale->code,
        ]);
        $saleLine->forceFill(['customer_package_id' => $package->id])->save();
    }

    /**
     * Trừ kho sản phẩm thường và linh kiện của sản phẩm ghép (cùng một món nằm ở nhiều dòng thì trừ một lần).
     *
     * @return array<int, float> [product_id => giá vốn lúc bán]
     */
    private function issueStock(Sale $sale, array $lines): array
    {
        $need = [];
        $names = [];
        foreach ($lines as $line) {
            $items = $line['components'] ?? [['product_id' => $line['item_id'], 'name' => $line['name'], 'qty' => 1, 'track_stock' => $line['track_stock']]];
            foreach ($items as $item) {
                if ($item['track_stock']) {
                    $id = $item['product_id'];
                    $need[$id] = round(($need[$id] ?? 0) + $item['qty'] * $line['qty'], 3);
                    $names[$id] = $item['name'];
                }
            }
        }
        ksort($need);

        $costs = [];
        foreach ($need as $productId => $qty) {
            try {
                $movement = $this->stock->issue($productId, $qty, 'sale', $sale);
            } catch (StockException $e) { // gồm cả InsufficientStockException (không đủ tồn)
                throw ValidationException::withMessages(['lines' => '«'.$names[$productId].'»: '.$e->getMessage()]);
            }
            if ($movement) {
                $costs[$productId] = (float) $movement->unit_cost;
            }
        }

        return $costs;
    }

    /**
     * Tính toàn bộ giỏ hàng. Ném ValidationException (khóa `lines.N.xxx`) khi dữ liệu sai.
     *
     * @return array{customer: ?array, sold_by: int, lines: list<array>, totals: array}
     */
    private function build(array $data, bool $allowDiscount, bool $allowPrice): array
    {
        $finance = Setting::finance();
        $decimals = $this->decimals();
        $taxOn = (bool) ($finance['tax_enabled'] ?? false);
        $taxIncluded = (bool) ($finance['prices_include_tax'] ?? true);

        $rows = $data['lines'] ?? null;
        if (! is_array($rows) || $rows === []) {
            throw ValidationException::withMessages(['lines' => 'Hóa đơn chưa có sản phẩm hoặc dịch vụ.']);
        }
        if (count($rows) > 100) {
            throw ValidationException::withMessages(['lines' => 'Một hóa đơn tối đa 100 dòng.']);
        }

        $rows = array_map(fn ($r) => is_array($r) ? $r : [], array_values($rows));
        $soldBy = (int) ($data['sold_by'] ?? 0);
        $staff = StaffDirectory::names([$soldBy, ...array_map(fn (array $r) => (int) ($r['staff_id'] ?? 0), $rows)]);
        if (! isset($staff[$soldBy])) {
            throw ValidationException::withMessages(['sold_by' => 'Vui lòng chọn nhân viên bán.']);
        }

        $customer = null;
        $customerModel = null;
        if ($customerId = (int) ($data['customer_id'] ?? 0)) {
            $customerModel = $this->customers->find($customerId)
                ?? throw ValidationException::withMessages(['customer_id' => 'Khách hàng không còn tồn tại.']);
            $customer = [
                'id' => $customerModel->id,
                'code' => $customerModel->code,
                'name' => $customerModel->name,
                'phone' => $customerModel->phone,
                'total_spent' => (float) $customerModel->total_spent,
                'debt_balance' => (float) $customerModel->debt_balance,
            ];
        }

        $saleListId = ((int) ($data['price_list_id'] ?? 0)) ?: null;
        $idsOf = fn (string $type): array => array_map(fn (array $r) => (int) ($r['id'] ?? 0), array_values(array_filter($rows, fn (array $r) => ($r['type'] ?? '') === $type)));
        $products = $this->catalog->posProducts($idsOf(SaleLine::PRODUCT));
        $services = $this->services->sellables($idsOf(SaleLine::SERVICE));
        $packages = $this->services->packages($idsOf(SaleLine::PACKAGE));
        $lines = [];

        foreach ($rows as $i => $raw) {
            $type = $raw['type'] ?? '';
            $id = (int) ($raw['id'] ?? 0);

            $qtyRaw = $raw['qty'] ?? null;
            if (! is_numeric($qtyRaw) || (float) $qtyRaw <= 0) {
                $this->fail("lines.$i.qty", 'Số lượng phải lớn hơn 0.');
            }
            $qty = round((float) $qtyRaw, 3);
            if (abs((float) $qtyRaw - $qty) > 1e-9) {
                $this->fail("lines.$i.qty", 'Số lượng chỉ được tối đa 3 chữ số thập phân.');
            }
            if ($qty > 999999) {
                $this->fail("lines.$i.qty", 'Số lượng quá lớn.');
            }

            $staffId = ((int) ($raw['staff_id'] ?? 0)) ?: null;

            if ($type === SaleLine::PRODUCT) {
                $item = $products[$id] ?? $this->fail("lines.$i.id", 'Sản phẩm không còn bán.');
                if ($item['assembly'] && ! Features::on('assembled')) {
                    $this->fail("lines.$i.id", 'Cửa hàng đang tắt Sản phẩm ghép. Hãy bỏ dòng này khỏi đơn.');
                }
                if (! $item['allow_decimal'] && floor($qty) != $qty) {
                    $this->fail("lines.$i.qty", '«'.$item['name'].'»: đơn vị tính này không cho phép số lượng lẻ.');
                }
                [$price, $listId] = $this->productPrice($item, $qty, ((int) ($raw['price_list_id'] ?? 0)) ?: $saleListId);
                if ($price === null) {
                    $this->fail("lines.$i.id", '«'.$item['name'].'» chưa có giá bán.');
                }
                if ($item['assembly']) {
                    try {
                        $picked = $this->catalog->pickOptions($item, $raw['options'] ?? null);
                    } catch (AssemblyException $e) {
                        $this->fail("lines.$i.options", '«'.$item['name'].'»: '.$e->getMessage());
                    }
                    $price += $picked['price'];
                }
                $staffId ??= $soldBy;
                $meta = [
                    'options' => $item['assembly'] ? $picked['options'] : null,
                    'components' => $item['assembly'] ? $picked['components'] : null,
                    'code' => $item['code'], 'name' => $item['name'], 'unit' => $item['unit'],
                    'tax_rate' => $taxOn ? $item['tax_rate'] : 0.0, 'cost_price' => $item['cost_price'],
                    'commission_type' => $item['commission_type'], 'commission_value' => $item['commission_value'],
                    'track_stock' => $item['track_stock'],
                ];
            } elseif ($type === SaleLine::SERVICE) {
                $item = $services[$id] ?? $this->fail("lines.$i.id", 'Dịch vụ không còn bán.');
                if (floor($qty) != $qty) {
                    $this->fail("lines.$i.qty", 'Số lần của dịch vụ phải là số nguyên.');
                }
                // Nhân viên bán áp dụng cho cả hóa đơn (hoa hồng thực hiện dịch vụ tính cho người này)
                $staffId ??= $soldBy;
                $price = (float) $item['price'];
                $listId = null;
                $meta = [
                    'code' => $item['code'], 'name' => $item['name'], 'unit' => null,
                    'tax_rate' => 0.0, 'cost_price' => 0.0,
                    'commission_type' => $item['commission_type'] ?: 'amount', 'commission_value' => (float) $item['commission_value'],
                    'track_stock' => false,
                ];
            } elseif ($type === SaleLine::PACKAGE) {
                if (! Features::on('packages')) {
                    $this->fail("lines.$i.id", 'Cửa hàng đang tắt Combo & liệu trình. Hãy bỏ dòng này khỏi đơn.');
                }
                if (! $customer) {
                    $this->fail("lines.$i.id", 'Bán combo / liệu trình cần chọn khách hàng.');
                }
                $item = $packages[$id] ?? null;
                if (! $item || $item['deleted'] || ! $item['is_active']) {
                    $this->fail("lines.$i.id", 'Combo / liệu trình này không còn bán.');
                }
                if ($qty != 1.0) {
                    $this->fail("lines.$i.qty", '«'.$item['name'].'»: mỗi dòng chỉ bán một gói, hãy thêm dòng mới.');
                }
                $staffId ??= $soldBy;
                $price = (float) $item['price'];
                $listId = null;
                $meta = [
                    'code' => $item['code'], 'name' => $item['name'], 'unit' => null,
                    'tax_rate' => 0.0, 'cost_price' => 0.0,
                    'commission_type' => $item['sale_commission_type'] ?: 'amount', 'commission_value' => (float) $item['sale_commission_value'],
                    'track_stock' => false,
                ];
            } else {
                $this->fail("lines.$i.type", 'Loại dòng không hợp lệ.');
            }

            if (! isset($staff[$staffId])) {
                $this->fail("lines.$i.staff_id", 'Nhân viên không còn tồn tại.');
            }

            [$price, $listPrice] = $this->soldPrice($raw['price'] ?? null, $price, "lines.$i.price", $allowPrice);
            $gross = round($price * $qty, $decimals);
            [$dType, $dValue, $dAmount] = $this->discount(
                $raw['discount_type'] ?? 'amount', $raw['discount_value'] ?? 0, $gross, "lines.$i.discount_value", $allowDiscount,
            );

            $lines[] = $meta + [
                'options' => null,
                'components' => null, // linh kiện của một bộ, chỉ sản phẩm ghép có
                'type' => $type,
                'item_id' => $id,
                'qty' => $qty,
                'unit_price' => round($price, 2),
                'list_price' => $listPrice,
                'gross' => $gross,
                'discount_type' => $dType,
                'discount_value' => $dValue,
                'discount_amount' => $dAmount,
                'net' => round($gross - $dAmount, $decimals),
                'price_list_id' => $listId,
                'staff_id' => $staffId,
            ];
        }

        $grossTotal = round(array_sum(array_column($lines, 'gross')), $decimals);
        $lineDiscountTotal = round(array_sum(array_column($lines, 'discount_amount')), $decimals);
        $subtotal = round(array_sum(array_column($lines, 'net')), $decimals);

        // Giảm theo hạng thành viên (tự động khi có khách, có thể tắt cho từng hóa đơn)
        $applyTier = ! array_key_exists('apply_tier', $data) || filter_var($data['apply_tier'], FILTER_VALIDATE_BOOLEAN);
        $tier = $customer ? CustomerTiers::for($customer['total_spent']) : null;
        $tierPercent = $customer && $applyTier ? (float) $tier['discount'] : 0.0;
        $tierDiscount = round($subtotal * $tierPercent / 100, $decimals);

        // Giảm cả hóa đơn (theo % hoặc số tiền) tính trên phần còn lại sau giảm hạng
        [$invType, $invValue, $invAmount] = $this->discount(
            $data['discount_type'] ?? 'amount', $data['discount_value'] ?? 0, round($subtotal - $tierDiscount, $decimals), 'discount_value', $allowDiscount,
        );

        $shares = $this->allocate(array_column($lines, 'net'), round($tierDiscount + $invAmount, $decimals), $decimals);

        $taxTotal = 0.0;
        $payable = 0.0;
        foreach ($lines as $i => &$line) {
            $line['invoice_discount'] = $shares[$i];
            $line['line_total'] = round($line['net'] - $shares[$i], $decimals);

            $rate = (float) $line['tax_rate'];
            $tax = 0.0;
            if ($rate > 0) {
                $tax = $taxIncluded
                    ? round($line['line_total'] * $rate / (100 + $rate), $decimals)
                    : round($line['line_total'] * $rate / 100, $decimals);
            }
            $line['tax_amount'] = $tax;
            $taxTotal += $tax;
            $payable += $line['line_total'];

            // Hoa hồng: định mức áp lên giá bán thực tế của một đơn vị (sau mọi khoản giảm), nhân số lượng
            $unitNet = $line['qty'] > 0 ? $line['line_total'] / $line['qty'] : 0;
            $line['commission_amount'] = round(Commission::amount($line['commission_type'], $line['commission_value'], $unitNet) * $line['qty'], $decimals);
            unset($line['net']);
        }
        unset($line);

        $taxTotal = round($taxTotal, $decimals);
        $exact = round($payable + ($taxIncluded ? 0 : $taxTotal), $decimals);
        $total = (float) Money::round($exact);

        return [
            'customer' => $customer ? $customer + ['tier' => $tier] : null,
            'sold_by' => $soldBy,
            'lines' => $lines,
            'totals' => [
                'gross_total' => $grossTotal,
                'line_discount_total' => $lineDiscountTotal,
                'subtotal' => $subtotal,
                'tier_name' => $tier && $applyTier && $tierPercent > 0 ? $tier['name'] : null,
                'tier_percent' => $tierPercent,
                'tier_discount' => $tierDiscount,
                'discount_type' => $invType,
                'discount_value' => $invValue,
                'discount_amount' => $invAmount,
                'tax_total' => $taxTotal,
                'rounding_amount' => round($total - $exact, $decimals),
                'total' => $total,
            ],
        ];
    }

    /**
     * Giá một đơn vị theo bảng giá được chọn. Bảng giá không có giá cho sản phẩm, hoặc chưa đủ số lượng
     * tối thiểu (khi sản phẩm bật giá theo số lượng) thì dùng giá bán lẻ.
     *
     * @return array{0: ?float, 1: ?int} [giá, bảng giá đã dùng]
     */
    private function productPrice(array $item, float $qty, ?int $listId): array
    {
        $prices = collect($item['prices']);
        $default = $item['default_price_list_id'];

        if ($listId && $listId !== $default) {
            $row = $prices->firstWhere('price_list_id', $listId);
            if ($row && ($row['min_qty'] === null || ! $item['qty_pricing'] || $qty >= $row['min_qty'])) {
                return [$row['price'], $listId];
            }
        }

        $retail = $prices->firstWhere('price_list_id', $default);

        return $retail ? [$retail['price'], $default] : [null, null];
    }

    /**
     * Giá bán một đơn vị: giá người bán sửa cho riêng đơn này, không sửa (hoặc nhập đúng giá gốc) thì lấy giá gốc.
     *
     * @return array{0: float, 1: ?float} [giá bán, giá gốc nếu đã sửa]
     */
    private function soldPrice(mixed $edited, float $price, string $key, bool $allowed): array
    {
        if ($edited === null || $edited === '') {
            return [$price, null];
        }
        if (! is_numeric($edited) || (float) $edited < 0) {
            $this->fail($key, 'Giá bán phải là số không âm.');
        }
        $edited = round((float) $edited, $this->decimals());
        if (abs($edited - $price) < 0.005) {
            return [$price, null];
        }
        if (! $allowed) {
            $this->fail($key, 'Bạn không được sửa giá bán. Hãy đưa về giá gốc.');
        }

        return [$edited, round($price, 2)];
    }

    /**
     * Giảm giá theo % hoặc số tiền, không vượt quá $base. Giá trị 0 thì không giảm.
     *
     * @return array{0: string, 1: float, 2: float} [kiểu, giá trị, số tiền giảm]
     */
    private function discount(mixed $type, mixed $value, float $base, string $key, bool $allowed): array
    {
        $type = $type === 'percent' ? 'percent' : 'amount';
        if (! is_numeric($value) || (float) $value < 0) {
            $this->fail($key, 'Giảm giá phải là số không âm.');
        }
        $value = round((float) $value, 2);
        if ($value <= 0) {
            return [$type, 0.0, 0.0];
        }
        if (! $allowed) {
            $this->fail($key, 'Bạn không có quyền giảm giá.');
        }

        $decimals = $this->decimals();
        if ($type === 'percent') {
            if ($value > 100) {
                $this->fail($key, 'Giảm giá tối đa 100%.');
            }

            return [$type, $value, round($base * $value / 100, $decimals)];
        }

        $amount = round($value, $decimals);
        if ($amount > $base) {
            $this->fail($key, 'Giảm giá không được lớn hơn số tiền được giảm ('.number_format($base, $decimals, ',', '.').').');
        }

        return [$type, $value, $amount];
    }

    /**
     * Chia $discount cho các dòng theo tỷ lệ thành tiền (phần dư chia cho dòng có phần lẻ lớn nhất), tính bằng số nguyên
     * của đơn vị tiền nhỏ nhất để tổng các phần luôn đúng bằng $discount.
     *
     * @param  list<float>  $nets
     * @return list<float>
     */
    private function allocate(array $nets, float $discount, int $decimals): array
    {
        $count = count($nets);
        if ($discount <= 0 || $count === 0) {
            return array_fill(0, $count, 0.0);
        }

        $factor = 10 ** $decimals;
        $target = (int) round($discount * $factor);
        $weights = array_map(fn ($n) => (int) round($n * $factor), $nets);
        $sum = array_sum($weights);
        if ($sum <= 0) {
            return array_fill(0, $count, 0.0);
        }

        $shares = [];
        $fractions = [];
        $given = 0;
        foreach ($weights as $k => $w) {
            $exact = $target * $w / $sum;
            $shares[$k] = (int) floor($exact);
            $fractions[$k] = $exact - $shares[$k];
            $given += $shares[$k];
        }

        $left = $target - $given;
        arsort($fractions);
        foreach (array_keys($fractions) as $k) {
            if ($left <= 0) {
                break;
            }
            if ($shares[$k] < $weights[$k]) {
                $shares[$k]++;
                $left--;
            }
        }

        return array_map(fn (int $s) => $s / $factor, $shares);
    }

    /**
     * Ngày giờ hóa đơn. Bỏ trống = bây giờ. Đổi ngày cần quyền; không cho ở tương lai (chừa 5 phút lệch đồng hồ),
     * không lùi quá 1 năm (tránh gõ nhầm năm).
     */
    private function soldAt(mixed $value, bool $allowed): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        if ($value === null || trim((string) $value) === '') {
            return $now;
        }

        try {
            $at = CarbonImmutable::parse((string) $value, config('app.timezone'))->setTimezone(config('app.timezone'))->startOfMinute();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['sold_at' => 'Ngày giờ hóa đơn không hợp lệ.']);
        }

        // Chênh dưới 1 phút so với bây giờ coi như không đổi ngày (không cần quyền)
        if (abs($at->diffInSeconds($now->startOfMinute(), false)) < 60) {
            return $now;
        }
        if (! $allowed) {
            throw ValidationException::withMessages(['sold_at' => 'Bạn không có quyền đổi ngày giờ hóa đơn.']);
        }
        if ($at->greaterThan($now->addMinutes(5))) {
            throw ValidationException::withMessages(['sold_at' => 'Ngày giờ hóa đơn không được ở tương lai.']);
        }
        if ($at->lessThan($now->subYear())) {
            throw ValidationException::withMessages(['sold_at' => 'Ngày giờ hóa đơn không được lùi quá 1 năm.']);
        }

        return $at;
    }

    private function note(mixed $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : mb_substr($note, 0, 500);
    }

    private function decimals(): int
    {
        return (int) (Setting::finance()['decimals'] ?? 0);
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
