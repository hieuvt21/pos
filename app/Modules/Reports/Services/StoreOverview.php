<?php

namespace App\Modules\Reports\Services;

use App\Models\User;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\SqlDate;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Inventory\Support\StockAlerts;
use App\Modules\Packages\Services\PackageReport;
use App\Modules\Packages\Support\PackageAlerts;
use App\Modules\Sales\Services\SalesReport;
use App\Modules\ServiceCatalog\Services\ServiceCatalogService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Số liệu trang Cửa hàng. Chỉ đọc, ghép từ API báo cáo của các module (không đọc bảng của module khác).
 *
 * Doanh thu thuần = tiền bán (hóa đơn POS + gói bán trực tiếp) - trả hàng - hoàn tiền hủy gói, tính theo ngày phát sinh.
 * Lãi gộp = doanh thu thuần - thuế - giá vốn hàng bán (đã trừ phần hàng trả); chưa trừ hoa hồng và chi phí khác.
 * Phần theo kỳ được cache (kỳ có hôm nay: 2 phút, kỳ đã qua: 1 giờ); phần "Cần chú ý" luôn tính mới.
 */
final class StoreOverview
{
    private const TOP = 5;

    public function __construct(
        private readonly SalesReport $sales,
        private readonly PackageReport $packages,
        private readonly CustomerService $customers,
        private readonly CatalogService $catalog,
        private readonly ServiceCatalogService $services,
        private readonly AppointmentService $appointments,
    ) {}

    /** Báo cáo theo kỳ. `$canCost` = được xem giá vốn (lãi gộp chỉ gửi cho người có quyền này). */
    public function report(Period $period, bool $canCost, bool $fresh = false): array
    {
        $key = 'reports.store.'.$period->from->toDateString().'.'.$period->to->toDateString().'.'.$period->key.'.'.($canCost ? 1 : 0).'.'.(Features::on('packages') ? 1 : 0);
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, $period->includesToday() ? 120 : 3600, fn () => $this->build($period, $canCost) + ['generated_at' => now()->toIso8601String()]);
    }

    /**
     * Phần "Cần chú ý" (tính tại thời điểm xem, không theo kỳ), theo quyền của người xem. Khối không có quyền thì null.
     *
     * @return array{stock: ?array, debt: ?array, packages: ?array, appointments: ?array}
     */
    public function attention(User $user): array
    {
        return [
            'stock' => $user->can('inventory.view') ? ['counts' => StockAlerts::counts(), 'items' => StockAlerts::items(6)] : null,
            'debt' => $user->can('reports.view') || $user->can('customers.debt') ? $this->customers->debtOverview(self::TOP) : null,
            'packages' => $user->can('customer_packages.view') ? ['count' => PackageAlerts::badge(), 'items' => PackageAlerts::list(self::TOP)] : null,
            'appointments' => $user->can('appointments.view') ? $this->appointmentsToday() : null,
        ];
    }

    /** Bản rút gọn cho người không có quyền xem báo cáo: số bán hôm nay của chính họ. @return array{count: int, total: float} */
    public function mine(User $user): array
    {
        $today = CarbonImmutable::today();

        return $this->sales->sellerTotals($user->id, $today, $today->endOfDay());
    }

    /** Hóa đơn mới nhất (của một người bán nếu có). */
    public function recent(int $limit = 8, ?int $sellerId = null): array
    {
        return $this->sales->recent($limit, $sellerId);
    }

    /* ------------------------------------------------------------------ */

    private function build(Period $p, bool $canCost): array
    {
        $cur = $this->summary($p->from, $p->to);
        $prev = $this->summary($p->prevFrom, $p->prevTo);

        $kpis = [];
        foreach (['revenue', 'orders', 'avg', 'profit', 'returns'] as $k) {
            if ($k === 'profit' && ! $canCost) {
                continue;
            }
            $kpis[$k] = ['value' => $cur[$k], 'prev' => $prev[$k]];
        }

        $items = $this->sales->items($p->from, $p->to);

        return [
            'kpis' => $kpis,
            'gross' => $cur['gross'],
            'series' => $this->series($p, $canCost),
            'mix' => $this->mix($p),
            'payments' => $this->payments($p),
            'top_products' => $this->topItems($items, 'product', $canCost),
            'top_services' => $this->topItems($items, 'service', $canCost),
            'top_categories' => $this->topCategories($items),
            'staff' => $this->staff($p),
            'customers' => $this->customerBlock($p, $cur['orders']),
            'package_uses' => Features::on('packages') ? $this->packages->usesCount($p->from, $p->to) : 0,
        ];
    }

    /** @return array{gross: float, returns: float, revenue: float, orders: int, avg: float, profit: float} */
    private function summary(CarbonInterface $from, CarbonInterface $to): array
    {
        $s = $this->sales->totals($from, $to);
        $r = $this->sales->returnTotals($from, $to);
        $k = $this->packages->totals($from, $to);

        $gross = $s['total'] + $k['total'];
        $returns = $r['amount'] + $k['refunds'];
        $revenue = $gross - $returns;
        $orders = $s['count'] + $k['count'];

        return [
            'gross' => round($gross, 2),
            'returns' => round($returns, 2),
            'revenue' => round($revenue, 2),
            'orders' => $orders,
            'avg' => $orders ? round($gross / $orders, 2) : 0.0,
            'profit' => round($revenue - ($s['tax'] - $r['tax']) - ($s['cost'] - $r['cost']), 2),
        ];
    }

    /** @return array{bucket: string, labels: list<string>, revenue: list<float>, orders: list<int>, profit: ?list<float>} */
    private function series(Period $p, bool $canCost): array
    {
        $bucket = $p->bucket();
        $sales = $this->sales->series($p->from, $p->to, $bucket);
        $packs = $this->packages->series($p->from, $p->to, $bucket);
        $buckets = $p->buckets();

        // Một ngày: chỉ hiện khung giờ bán (7h-21h), mở rộng nếu có phát sinh ngoài khung
        if ($bucket === SqlDate::HOUR) {
            $hours = array_map('intval', array_keys($sales + $packs));
            $first = min([7, ...$hours]);
            $last = max([21, ...$hours]);
            $buckets = array_values(array_filter($buckets, fn ($b) => (int) $b['key'] >= $first && (int) $b['key'] <= $last));
        }

        $out = ['bucket' => $bucket, 'labels' => [], 'revenue' => [], 'orders' => [], 'profit' => $canCost ? [] : null];
        foreach ($buckets as $b) {
            $s = $sales[$b['key']] ?? null;
            $k = $packs[$b['key']] ?? null;
            $revenue = ($s['total'] ?? 0) - ($s['returns'] ?? 0) + ($k['total'] ?? 0) - ($k['refunds'] ?? 0);

            $out['labels'][] = $b['label'];
            $out['revenue'][] = round($revenue, 2);
            $out['orders'][] = ($s['count'] ?? 0) + ($k['count'] ?? 0);
            if ($canCost) {
                $out['profit'][] = round($revenue - (($s['tax'] ?? 0) - ($s['return_tax'] ?? 0)) - (($s['cost'] ?? 0) - ($s['return_cost'] ?? 0)), 2);
            }
        }

        return $out;
    }

    /**
     * Doanh thu theo nhóm: hàng hóa, dịch vụ, combo / liệu trình (gồm gói bán trực tiếp, trừ hoàn tiền).
     * Tắt Combo & liệu trình thì bỏ nhóm này, trừ kỳ cũ còn phát sinh (để các nhóm cộng lại vẫn khớp doanh thu).
     *
     * @return list<array{key: string, label: string, amount: float}>
     */
    private function mix(Period $p): array
    {
        $byType = $this->sales->byType($p->from, $p->to);
        $k = $this->packages->totals($p->from, $p->to);

        $package = round(($byType['package'] ?? 0) + $k['total'] - $k['refunds'], 2);

        return [
            ['key' => 'product', 'label' => 'Hàng hóa', 'amount' => round($byType['product'] ?? 0, 2)],
            ['key' => 'service', 'label' => 'Dịch vụ', 'amount' => round($byType['service'] ?? 0, 2)],
            ...(Features::on('packages') || abs($package) > 0.004 ? [['key' => 'package', 'label' => 'Combo / liệu trình', 'amount' => $package]] : []),
        ];
    }

    /** @return array{methods: list<array{key: string, label: string, amount: float}>, refunds: float} */
    private function payments(Period $p): array
    {
        $s = $this->sales->payments($p->from, $p->to);
        $k = $this->packages->payments($p->from, $p->to);
        $debt = $s['debt'] + $this->packages->totals($p->from, $p->to)['debt'];

        $methods = [];
        foreach ([$s['methods'], $k['methods']] as $list) {
            foreach ($list as $m => $amount) {
                $methods[$m] = ($methods[$m] ?? 0.0) + $amount;
            }
        }
        arsort($methods);

        $rows = [];
        foreach ($methods as $m => $amount) {
            $rows[] = ['key' => (string) $m, 'label' => PaymentMethods::label((string) $m) ?: (string) $m, 'amount' => round($amount, 2)];
        }
        if ($debt > 0) {
            $rows[] = ['key' => 'debt', 'label' => 'Ghi nợ', 'amount' => round($debt, 2)];
        }

        return ['methods' => $rows, 'refunds' => round(array_sum($s['refunds']) + array_sum($k['refunds']), 2)];
    }

    /** @return list<array{id: int, name: string, unit: ?string, qty: float, revenue: float, profit: ?float}> */
    private function topItems(array $items, string $type, bool $canCost): array
    {
        return collect($items)
            ->where('type', $type)
            ->filter(fn (array $i) => $i['revenue'] > 0.004)
            ->sortByDesc('revenue')
            ->take(self::TOP)
            ->map(fn (array $i) => [
                'id' => $i['item_id'],
                'name' => $i['name'],
                'unit' => $i['unit'],
                'qty' => round($i['qty'], 3),
                'revenue' => round($i['revenue'], 2),
                'profit' => $canCost ? round($i['revenue'] - $i['tax'] - $i['cost'], 2) : null,
            ])
            ->values()->all();
    }

    /** Danh mục sản phẩm và danh mục dịch vụ bán nhiều nhất. @return list<array{name: string, kind: string, revenue: float}> */
    private function topCategories(array $items): array
    {
        $items = collect($items);
        $productCats = $this->catalog->categoriesOf($items->where('type', 'product')->pluck('item_id')->all());
        $serviceCats = $this->services->categoriesOf($items->where('type', 'service')->pluck('item_id')->all());

        $groups = [];
        foreach ($items as $i) {
            [$kind, $cat] = match ($i['type']) {
                'product' => ['product', $productCats[$i['item_id']] ?? null],
                'service' => ['service', $serviceCats[$i['item_id']] ?? null],
                default => [null, null],
            };
            if ($kind === null) {
                continue;
            }
            $key = $kind.':'.($cat['id'] ?? 0);
            $groups[$key] ??= ['name' => $cat['name'] ?? 'Chưa phân loại', 'kind' => $kind, 'revenue' => 0.0];
            $groups[$key]['revenue'] += $i['revenue'];
        }

        return collect($groups)->filter(fn ($g) => $g['revenue'] > 0.004)->sortByDesc('revenue')->take(6)
            ->map(fn ($g) => ['revenue' => round($g['revenue'], 2)] + $g)->values()->all();
    }

    /** @return list<array{id: int, name: string, revenue: float, orders: int, commission: float, uses: int, use_commission: float}> */
    private function staff(Period $p): array
    {
        $rows = [];
        $blank = ['revenue' => 0.0, 'orders' => 0, 'commission' => 0.0, 'uses' => 0, 'use_commission' => 0.0];
        foreach ([$this->sales->staff($p->from, $p->to), $this->packages->staff($p->from, $p->to)] as $list) {
            foreach ($list as $id => $r) {
                $row = $rows[$id] ?? $blank;
                foreach ($r as $k => $v) {
                    $row[$k] += $v;
                }
                $rows[$id] = $row;
            }
        }

        $names = StaffDirectory::names(array_keys($rows));

        return collect($rows)
            ->map(fn (array $r, int $id) => [
                'id' => $id,
                'name' => $id ? ($names[$id] ?? 'Nhân viên đã xóa') : 'Chưa gán nhân viên',
                'revenue' => round($r['revenue'], 2),
                'orders' => $r['orders'],
                'commission' => round($r['commission'], 2),
                'uses' => $r['uses'],
                'use_commission' => round($r['use_commission'], 2),
            ])
            ->filter(fn (array $r) => abs($r['revenue']) > 0.004 || $r['uses'] !== 0 || abs($r['commission']) > 0.004 || abs($r['use_commission']) > 0.004)
            ->sortByDesc('revenue')
            ->take(10)
            ->values()->all();
    }

    private function customerBlock(Period $p, int $orders): array
    {
        // Khách mua = khách trên hóa đơn + khách mua gói trực tiếp; quay lại = đã từng mua (hóa đơn hoặc gói) trước kỳ
        $buyers = array_values(array_unique([...$this->sales->buyerIds($p->from, $p->to), ...$this->packages->buyerIds($p->from, $p->to)]));
        $returning = array_unique([...$this->sales->customersBoughtBefore($buyers, $p->from), ...$this->packages->customersBoughtBefore($buyers, $p->from)]);

        $spending = $this->sales->customerSpending($p->from, $p->to);
        foreach ($this->packages->customerSpending($p->from, $p->to) as $c => $amount) {
            $spending[$c] = ($spending[$c] ?? 0.0) + $amount;
        }
        arsort($spending);
        $spending = array_filter(array_slice($spending, 0, self::TOP, true), fn ($v) => $v > 0.004);
        $briefs = $this->customers->briefs(array_keys($spending));

        $top = [];
        foreach ($spending as $id => $amount) {
            if ($b = $briefs[$id] ?? null) {
                $top[] = ['id' => $id, 'code' => $b['code'], 'name' => $b['name'], 'phone' => $b['phone'], 'amount' => round($amount, 2)];
            }
        }

        return [
            'new' => $this->customers->newCount($p->from, $p->to),
            'buyers' => count($buyers),
            'returning' => count($returning),
            'walkin_orders' => $this->sales->walkinOrders($p->from, $p->to),
            'orders' => $orders,
            'top' => $top,
        ];
    }

    /** @return array{counts: array{total: int, booked: int, arrived: int, missed: int, cancelled: int}, upcoming: list<array>} */
    private function appointmentsToday(): array
    {
        $rows = collect($this->appointments->forDate(CarbonImmutable::today()));
        $counts = ['total' => 0, 'booked' => 0, 'arrived' => 0, 'missed' => 0, 'cancelled' => 0];
        foreach ($rows as $a) {
            $counts[$a['status']] = ($counts[$a['status']] ?? 0) + 1;
            if ($a['status'] !== 'cancelled') {
                $counts['total']++;
            }
        }

        return [
            'counts' => $counts,
            'upcoming' => $rows->where('status', 'booked')->take(self::TOP)->map(fn (array $a) => [
                'id' => $a['id'],
                'time' => $a['time'],
                'customer' => $a['customer']['name'] ?? null,
                'phone' => $a['customer']['phone'] ?? null,
                'services' => collect($a['items'])->pluck('service_name')->implode(', '),
            ])->values()->all(),
        ];
    }
}
