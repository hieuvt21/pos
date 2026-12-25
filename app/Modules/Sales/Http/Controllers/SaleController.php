<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Services\CatalogService;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\CustomerTiers;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Core\Support\UniqueName;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerForm;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Packages\Services\PackageActivity;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Services\SaleReturnService;
use App\Modules\Sales\Services\SaleSearch;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Sales\Support\SaleAssignment;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\ServiceCatalog\Services\ServiceCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Trang Bán hàng, lịch sử hóa đơn, xem và in hóa đơn. */
class SaleController extends Controller
{
    /** Số mặt hàng vừa bán / bán chạy ở tab Tất cả, sau đó bù mặt hàng khác cho đủ một màn hình. */
    private const RANKED_LIMIT = 20;

    private const ALL_LIMIT = 40;

    /** Số mặt hàng mỗi loại khi mở một danh mục mà chưa gõ tìm kiếm (Pos.vue nhắc gõ tên khi chạm mức này). */
    private const BROWSE_LIMIT = 60;

    /** "Bán chạy" tính trong bao nhiêu ngày gần đây. */
    private const BEST_DAYS = 30;

    public function __construct(
        private readonly SaleService $sales,
        private readonly CatalogService $catalog,
        private readonly ServiceCatalogService $services,
        private readonly StockService $stock,
        private readonly CustomerService $customers,
        private readonly SaleReturnService $returns,
        private readonly PackageService $packagesSvc,
        private readonly SaleSearch $search,
        private readonly PackageActivity $activity,
    ) {}

    public function pos(Request $request, CustomerForm $customerForm): Response
    {
        $user = $request->user();

        return Inertia::render('Sales/Pos', [
            'staff' => StaffDirectory::options(),
            'paymentMethods' => PaymentMethods::options(),
            'priceLists' => $this->catalog->priceListOptions(),
            'canDiscount' => $user->can('sales.discount'),
            'canDebt' => $user->can('sales.debt'),
            'canBackdate' => $user->can('sales.backdate'),
            'canViewSales' => $user->can('sales.view'),
            'defaultImages' => Setting::itemImages(),
            'defaultStaffId' => $user->id,
            'lastSale' => session('last_sale'),
            'settings' => SalesSettings::get(),
            'browseLimit' => self::BROWSE_LIMIT,
            'canSettings' => $user->can('sales.settings'),
            'canEditPrice' => SalesSettings::canEditPrice($user),
            'performers' => SaleAssignment::options($user), // ô Nhân viên thực hiện, null = không có
            // Form thêm khách ngay tại ô tìm khách; null = không có quyền thêm
            'customerForm' => $user->can('customers.create') ? $customerForm->options() : null,
        ]);
    }

    /**
     * Tìm mặt hàng theo tên, mã, mã vạch. `type` = all | product | service | combo | course (| package = cả combo và liệu trình).
     * "Tất cả" khi chưa gõ gì: theo Cài đặt bán hàng, các mặt hàng vừa bán gần đây hoặc bán chạy (bù thêm mặt hàng khác
     * nếu chưa đủ), hoặc xếp theo tên. Sản phẩm hết hàng có thể bị ẩn (quét mã `scan` vẫn ra).
     */
    public function lookup(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', 'all');

        $settings = SalesSettings::get();
        $inStock = $settings['show_out_of_stock'] ? null : $this->stock->inStockIds();

        if ($type !== 'all' || $term !== '') {
            return response()->json($this->searchItems($term, $type, $inStock));
        }

        if ($settings['sort'] === 'name') {
            // Mỗi loại đã lấy đủ BROWSE_LIMIT tên đầu tiên nên trộn rồi cắt vẫn đúng thứ tự A-Z
            return response()->json(collect($this->searchItems('', 'all', $inStock))
                ->sortBy(fn (array $r) => Str::lower(Str::ascii($r['name'])))->take(self::BROWSE_LIMIT)->values());
        }

        $rows = $this->rankedItems($settings['sort'], self::RANKED_LIMIT);
        if ($inStock !== null) {
            $rows = array_values(array_filter($rows, fn (array $r) => ! ($r['track_stock'] ?? false) || $r['on_hand'] > 0));
        }
        $taken = array_flip(array_map(fn (array $r) => $r['type'].':'.$r['id'], $rows));
        foreach ($this->searchItems('', 'all', $inStock) as $row) {
            if (count($rows) >= self::ALL_LIMIT) {
                break;
            }
            if (! isset($taken[$row['type'].':'.$row['id']])) {
                $rows[] = $row;
            }
        }

        return response()->json($rows);
    }

    /** Gói khách đang có (còn buổi hoặc đang bảo hành), để nhắc nhân viên khi chọn khách. */
    public function customerPackages(Customer $customer): JsonResponse
    {
        $current = collect($this->packagesSvc->forCustomer($customer->id))
            ->filter(fn (array $p) => in_array($p['status'], ['active', 'warranty'], true));

        return response()->json($current->map(fn (array $p) => $this->packageBrief($p))->values());
    }

    /**
     * Gói của khách, gọn cho POS: tên, trạng thái, hạn (`expires_on`, `days_left`: 0 = hết hạn hôm nay, null = không hạn),
     * số buổi còn lại (`remaining` null = có dịch vụ không giới hạn số lần).
     *
     * @param  array<string, mixed>  $p  một phần tử của PackageService::forCustomer
     * @return array<string, mixed>
     */
    private function packageBrief(array $p): array
    {
        $items = collect($p['items']);

        return [
            'id' => $p['id'], 'code' => $p['code'], 'name' => $p['name'], 'status' => $p['status'], 'status_label' => $p['status_label'],
            'expires_on' => $p['expires_on'] ?? null,
            'days_left' => $p['days_left'],
            'warranty_left_days' => $p['warranty_left_days'] ?? null,
            'remaining' => $items->contains(fn (array $i) => $i['unlimited']) ? null : (int) $items->sum('remaining'),
        ];
    }

    /**
     * Hồ sơ khách cho màn POS: thông tin, hạng, công nợ, gói đang có và các hóa đơn gần đây.
     * Một lần gọi khi chọn khách; nút "Thông tin" và "Lịch sử mua" dùng chung dữ liệu này.
     */
    public function customerProfile(Customer $customer): JsonResponse
    {
        $tier = CustomerTiers::for((float) $customer->total_spent);
        $packages = collect(Features::on('packages') ? $this->packagesSvc->forCustomer($customer->id) : [])
            ->filter(fn (array $p) => in_array($p['status'], ['active', 'warranty'], true))
            ->map(fn (array $p) => $this->packageBrief($p))
            ->values();

        $base = Sale::where('customer_id', $customer->id);
        $sales = (clone $base)->with('lines:id,sale_id,item_name,quantity')
            ->orderByDesc('sold_at')->orderByDesc('id')->limit(20)->get()
            ->map(fn (Sale $s) => [
                'id' => $s->id,
                'code' => $s->code,
                'sold_at' => $s->sold_at?->toIso8601String(),
                'total' => (float) $s->total,
                'debt_amount' => (float) $s->debt_amount,
                'returned_total' => (float) $s->returned_total,
                'status' => $s->status,
                'items' => $s->lines->map(fn ($l) => $l->item_name.((float) $l->quantity != 1.0 ? ' ×'.rtrim(rtrim(number_format((float) $l->quantity, 3, ',', '.'), '0'), ',') : ''))->implode(', '),
            ]);

        return response()->json([
            'customer' => [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'gender' => $customer->gender,
                'birth_date' => $customer->birth_date?->format('d/m/Y'),
                'birth_year' => $customer->birth_year,
                'address' => $customer->address,
                'occupation' => $customer->occupation,
                'note' => $customer->note,
                'avatar_url' => $customer->avatar_url,
                'total_spent' => (float) $customer->total_spent,
                'debt_balance' => (float) $customer->debt_balance,
                'tier' => $tier,
            ],
            'packages' => $packages,
            'sales' => $sales,
            'orders_count' => (clone $base)->count(),
        ]);
    }

    /** Quét mã vạch / mã sản phẩm: trả đúng một sản phẩm hoặc found = false. */
    public function scan(Request $request): JsonResponse
    {
        $product = $this->catalog->posByBarcode((string) $request->query('code', ''));
        if (! $product) {
            return response()->json(['found' => false]);
        }

        return response()->json(['found' => true, 'item' => $this->productRows([$product])[0]]);
    }

    /** Gợi ý khách khi gõ tên, số điện thoại hoặc mã. */
    public function customers(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if ($term === '') {
            return response()->json([]);
        }

        return response()->json($this->customers->search($term, 10)->map(fn (Customer $c) => $this->customerRow($c))->values());
    }

    /** Thêm khách ngay từ ô tìm khách (cùng form với trang Khách hàng), trả về như một dòng gợi ý để chọn luôn vào đơn. */
    public function storeCustomer(Request $request, CustomerForm $form): JsonResponse
    {
        return response()->json($this->customerRow($form->create($request)->refresh()), 201);
    }

    /** @return array<string, mixed> một dòng ở ô tìm khách của màn Bán hàng */
    private function customerRow(Customer $c): array
    {
        $tier = CustomerTiers::for((float) $c->total_spent);

        return [
            'id' => $c->id,
            'code' => $c->code,
            'name' => $c->name,
            'phone' => $c->phone,
            'address' => $c->address, // điền sẵn địa chỉ khi giao việc
            'avatar_url' => $c->avatar_url,
            'debt_balance' => (float) $c->debt_balance,
            'total_spent' => (float) $c->total_spent,
            'tier' => ['name' => $tier['name'], 'discount' => $tier['discount'], 'color' => $tier['color'], 'icon' => $tier['icon']],
        ];
    }

    /** Tính tiền giỏ hàng ở server (không ghi gì), để màn POS hiện đúng số sẽ chốt. */
    public function quote(Request $request): JsonResponse
    {
        $this->applySeller($request);
        $data = $request->validate($this->cartRules(), $this->messages());

        return response()->json($this->sales->quote($data, [
            'allow_discount' => $request->user()->can('sales.discount'),
            'allow_price' => SalesSettings::canEditPrice($request->user()),
        ]));
    }

    /** Thanh toán và lập hóa đơn. */
    public function store(Request $request): RedirectResponse
    {
        $this->applySeller($request);
        $data = $request->validate($this->cartRules() + [
            'payments' => ['nullable', 'array', 'max:10'],
            'payments.*.method' => ['required', 'string', 'max:20'],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'expected_total' => ['nullable', 'numeric'],
            'sold_at' => ['nullable', 'date'],
            'task' => ['nullable', 'array'], // nhân viên thực hiện và lịch hẹn; module Giao việc kiểm tra từng ô (AssignsTasks::check)
        ], $this->messages());

        $user = $request->user();
        $sale = $this->sales->checkout($data, $user->id, [
            'allow_discount' => $user->can('sales.discount'),
            'allow_price' => SalesSettings::canEditPrice($user),
            'allow_debt' => $user->can('sales.debt'),
            'allow_backdate' => $user->can('sales.backdate'),
            'allow_assign' => SaleAssignment::allows($user),
        ]);

        return redirect()->route('pos.index')
            ->with('success', 'Đã lập hóa đơn '.$sale->code.'.')
            ->with('last_sale', [
                'id' => $sale->id,
                'code' => $sale->code,
                'total' => $sale->total,
                'paid_total' => $sale->paid_total,
                'change_amount' => $sale->change_amount,
                'debt_amount' => $sale->debt_amount,
                'can_view' => $user->can('sales.view'),
                'task' => empty($data['task']['staff']) ? null : SaleAssignment::of($sale->id),
            ]);
    }

    /**
     * Trang Hóa đơn: chọn kỳ (mặc định hôm nay), tìm và lọc; tab "Hóa đơn" hoặc "Mặt hàng đã bán" (tab này và lọc
     * theo nhân viên cần quyền `reports.view`). Bộ lọc xem `SaleSearch::normalize`.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canReport = $user->can('reports.view');
        $f = SaleSearch::normalize($request->query());
        if (! $canReport) {
            $f['seller'] = null;
        }
        $tab = $canReport && $request->query('tab') === 'items' ? 'items' : 'invoices';
        if ($tab === 'items') {
            $f['kind'] = null; // lượt sử dụng / bảo hành chỉ có ở tab Hóa đơn
        }
        $perPage = UniqueName::perPage($request->query('per_page'));

        $labels = ['seller' => null, 'customer' => null, 'item' => null];
        if ($f['seller']) {
            $labels['seller'] = StaffDirectory::names([$f['seller']])[$f['seller']] ?? 'Nhân viên đã xóa';
        }
        if (is_int($f['customer'])) {
            $brief = $this->customers->briefs([$f['customer']])[$f['customer']] ?? null;
            $labels['customer'] = $brief ? ['name' => $brief['name'], 'phone' => $brief['phone']] : ['name' => 'Khách đã xóa', 'phone' => null];
        }
        if ($f['item']) {
            $labels['item'] = $this->search->itemName($f['item']) ?? 'Mặt hàng #'.$f['item']['id'];
        }

        $items = null;
        if ($tab === 'items') {
            $all = $this->search->items($f, $user->can('inventory.cost'));
            $page = max(1, (int) $request->query('page', 1));
            $items = (new LengthAwarePaginator(array_slice($all, ($page - 1) * $perPage, $perPage), count($all), $perPage, $page, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]))->toArray();
        }

        return Inertia::render('Sales/Index', [
            'tab' => $tab,
            'filters' => [
                'q' => $f['q'],
                'seller' => $f['seller'],
                'customer' => $f['customer'],
                'item' => $f['item'] ? $f['item']['type'].':'.$f['item']['id'] : null,
                'type' => $f['type'],
                'method' => $f['method'],
                'status' => $f['status'],
                'kind' => $f['kind'],
                'sort' => $f['sort'],
            ],
            'period' => $f['period']?->toArray() ?? ['key' => 'all', 'from' => null, 'to' => null],
            'today' => now()->toDateString(),
            'maxDays' => Period::MAX_DAYS,
            'labels' => $labels,
            'options' => [
                'staff' => $canReport ? StaffDirectory::options() : [],
                'methods' => PaymentMethods::options(),
            ],
            'can' => [
                'report' => $canReport,
                'cost' => $user->can('inventory.cost'),
                'return' => $user->can('sales.return'),
            ],
            'summary' => $this->search->summary($f),
            'extras' => $tab === 'invoices' ? $this->search->extras($f) : null,
            'sales' => $tab === 'invoices' ? $this->search->list($f, $perPage) : null,
            'items' => $items,
        ]);
    }

    /** Gợi ý cho ô lọc ở trang Hóa đơn: `kind=customer` (khách) hoặc `kind=item` (mặt hàng đã từng bán). */
    public function filterLookup(Request $request): JsonResponse
    {
        $term = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        if ($term === '') {
            return response()->json([]);
        }

        if ($request->query('kind') === 'customer') {
            return response()->json($this->customers->search($term, 10)
                ->map(fn (Customer $c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'phone' => $c->phone])->values());
        }

        return response()->json($this->search->itemOptions($term));
    }

    /** Xem nhanh hóa đơn (panel bên phải của trang Hóa đơn). */
    public function preview(Request $request, Sale $sale): JsonResponse
    {
        return response()->json([
            'sale' => $this->sales->detail($sale),
            'returns' => $this->returns->forSale($sale),
            'can_return' => (bool) $request->user()?->can('sales.return'),
        ]);
    }

    /** Xem nhanh một gói của khách từ trang Hóa đơn (bấm vào lượt sử dụng, bảo hành hoặc gói bán không qua hóa đơn). */
    public function package(int $package): JsonResponse
    {
        abort_unless(Features::on('packages'), 404);

        return response()->json($this->activity->detail($package) ?? abort(404));
    }

    public function show(Sale $sale): Response
    {
        return Inertia::render('Sales/Show', [
            'sale' => $this->sales->detail($sale),
            'returns' => $this->returns->forSale($sale),
            'canReturn' => (bool) request()->user()?->can('sales.return'),
        ]);
    }

    /** Màn chọn hàng trả. */
    public function returnForm(Sale $sale): Response
    {
        return Inertia::render('Sales/Return', [
            'sale' => $this->sales->detail($sale),
            'items' => $this->returns->returnable($sale),
            'paymentMethods' => PaymentMethods::options(),
            'customerDebt' => $sale->customer_id ? $this->customers->debtBalance($sale->customer_id) : 0,
        ]);
    }

    /** Tính trước tiền hoàn (không ghi gì). */
    public function returnPreview(Request $request, Sale $sale): JsonResponse
    {
        $data = $request->validate($this->returnRules());

        return response()->json($this->returns->preview($sale, $data['items']));
    }

    public function returnStore(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate($this->returnRules() + [
            'method' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        $return = $this->returns->create($sale, $data['items'], (string) ($data['method'] ?? 'cash'), $data['note'] ?? null, $request->user()->id, $data['idempotency_key'] ?? null);

        return redirect()->route('sales.show', $sale)->with('success', 'Đã lập phiếu trả hàng '.$return->code.'.');
    }

    /** Trang in hóa đơn (khổ 80mm), tự mở hộp thoại in khi `?auto=1`. */
    public function print(Request $request, Sale $sale): Response
    {
        return Inertia::render('Sales/Print', [
            'sale' => $this->sales->detail($sale),
            'store' => Setting::storeInfo(),
            'auto' => $request->boolean('auto'),
        ]);
    }

    /* ------------------------------------------------------------------ */

    /** @return array<string, mixed> */
    private function returnRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.line_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0', 'max:99999999', 'decimal:0,3'],
        ];
    }

    /** Cửa hàng không tính hoa hồng và không chỉ định người thực hiện thì màn POS không có ô "Nhân viên bán": người bán là người đang đăng nhập. */
    private function applySeller(Request $request): void
    {
        if (! Features::on('commission') && ! SaleAssignment::on()) {
            $request->merge(['sold_by' => $request->user()->id]);
        }
    }

    /** @return array<string, mixed> */
    private function cartRules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer'],
            'sold_by' => ['required', 'integer'],
            'price_list_id' => ['nullable', 'integer'],
            'apply_tier' => ['nullable', 'boolean'],
            'discount_type' => ['nullable', 'in:amount,percent'],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.type' => ['required', 'in:product,service,package'],
            'lines.*.id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'lines.*.options' => ['nullable', 'array', 'max:200'], // lựa chọn của sản phẩm ghép
            'lines.*.options.*' => ['integer'],
            'lines.*.price_list_id' => ['nullable', 'integer'],
            'lines.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'lines.*.discount_type' => ['nullable', 'in:amount,percent'],
            'lines.*.discount_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'lines.*.staff_id' => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'sold_by.required' => 'Vui lòng chọn nhân viên bán.',
            'lines.required' => 'Hóa đơn chưa có sản phẩm hoặc dịch vụ.',
            'lines.min' => 'Hóa đơn chưa có sản phẩm hoặc dịch vụ.',
            'lines.max' => 'Một hóa đơn tối đa 100 dòng.',
            'lines.*.qty.gt' => 'Số lượng phải lớn hơn 0.',
            'lines.*.qty.numeric' => 'Số lượng phải là số.',
            'discount_value.numeric' => 'Giảm giá phải là số.',
            'discount_value.decimal' => 'Giảm giá tối đa 2 chữ số thập phân.',
            'lines.*.price.numeric' => 'Giá bán phải là số.',
            'lines.*.price.min' => 'Giá bán không được âm.',
            'lines.*.price.max' => 'Giá bán quá lớn.',
            'lines.*.price.decimal' => 'Giá bán tối đa 2 chữ số thập phân.',
            'lines.*.discount_value.numeric' => 'Giảm giá phải là số.',
            'lines.*.discount_value.decimal' => 'Giảm giá tối đa 2 chữ số thập phân.',
            'payments.*.amount.numeric' => 'Số tiền thanh toán phải là số.',
            'payments.*.amount.decimal' => 'Số tiền thanh toán tối đa 2 chữ số thập phân.',
            'sold_at.date' => 'Ngày giờ hóa đơn không hợp lệ.',
        ];
    }

    /**
     * @param  list<int>|null  $inStock  id sản phẩm còn tồn khi đang ẩn sản phẩm hết hàng, null = lấy cả hàng hết
     * @return list<array>
     */
    private function searchItems(string $term, string $type, ?array $inStock = null): array
    {
        $out = [];
        $limit = $term === '' ? self::BROWSE_LIMIT : 24;

        if (in_array($type, ['all', 'product'], true)) {
            foreach ($this->productRows($this->catalog->posSearch($term, $limit, $inStock)) as $row) {
                // Sản phẩm ghép: "còn hàng" là linh kiện còn đủ ghép ít nhất một bộ
                if ($inStock === null || ! $row['assembly'] || ! $row['track_stock'] || $row['on_hand'] > 0) {
                    $out[] = $row;
                }
            }
        }
        if (in_array($type, ['all', 'service'], true)) {
            foreach ($this->services->search($term, null, true, $limit) as $s) {
                $out[] = $this->serviceRow($s);
            }
        }
        $packageType = match ($type) {
            'combo' => 'combo',
            'course' => 'course',
            default => null,
        };
        if (Features::on('packages') && in_array($type, ['all', 'package', 'combo', 'course'], true)) {
            foreach ($this->services->searchPackages($term, $packageType, true, $limit) as $p) {
                $out[] = $this->packageRow($p);
            }
        }

        return $out;
    }

    /**
     * Mặt hàng đã bán, bỏ qua mặt hàng đã ngừng bán hoặc đã xóa. `$sort` = `recent`: vừa bán gần đây (mới nhất trước);
     * `best`: bán nhiều nhất trong BEST_DAYS ngày qua (đã trừ hàng trả).
     *
     * @return list<array>
     */
    private function rankedItems(string $sort, int $limit): array
    {
        $rows = SaleLine::query()
            ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->select('sale_lines.type', 'sale_lines.item_id', DB::raw('MAX(sales.sold_at) as last_at'), DB::raw('MAX(sale_lines.id) as last_id'))
            ->when(! Features::on('packages'), fn ($q) => $q->where('sale_lines.type', '!=', SaleLine::PACKAGE))
            ->groupBy('sale_lines.type', 'sale_lines.item_id')
            ->when($sort === 'best', fn ($q) => $q
                ->where('sales.sold_at', '>=', now()->subDays(self::BEST_DAYS)->format('Y-m-d H:i:s'))
                ->havingRaw('SUM(sale_lines.quantity - sale_lines.returned_qty) > 0')
                ->orderByRaw('SUM(sale_lines.quantity - sale_lines.returned_qty) DESC'))
            ->orderByDesc('last_at')->orderByDesc('last_id')
            ->limit($limit * 2)
            ->get();

        // Lấy một lần cho từng loại rồi ghép lại đúng thứ tự đã xếp
        $ids = fn (string $type): array => $rows->where('type', $type)->map(fn ($r) => (int) $r->item_id)->values()->all();
        $found = [
            SaleLine::PRODUCT => array_column($this->productRows(array_values(array_filter(
                $this->catalog->posProducts($ids(SaleLine::PRODUCT)), fn (array $p) => ! $p['assembly'] || Features::on('assembled'),
            ))), null, 'id'),
            SaleLine::SERVICE => array_map($this->serviceRow(...), $this->services->sellables($ids(SaleLine::SERVICE))),
            SaleLine::PACKAGE => array_map($this->packageRow(...), array_filter(
                $this->services->packages($ids(SaleLine::PACKAGE)), fn (array $p) => ! $p['deleted'] && $p['is_active'],
            )),
        ];

        return $rows->map(fn ($r) => $found[$r->type][(int) $r->item_id] ?? null)->filter()->take($limit)->values()->all();
    }

    /**
     * Dòng sản phẩm cho màn POS: thêm tồn kho hiện tại cho sản phẩm quản lý tồn. Sản phẩm ghép: `on_hand` là số bộ còn
     * ghép được, `price` là giá thấp nhất, `assembly` gồm các nhóm lựa chọn để màn POS hỏi khách.
     *
     * @param  list<array>  $products
     * @return list<array>
     */
    private function productRows(array $products): array
    {
        $ids = [];
        foreach ($products as $p) {
            array_push($ids, ...($p['assembly'] ? $this->catalog->assemblyProductIds($p['assembly']) : ($p['track_stock'] ? [$p['id']] : [])));
        }
        $onHand = $ids ? $this->stock->onHandMany(array_values(array_unique($ids))) : [];

        return array_map(fn (array $p) => $this->productRow($p, $onHand), $products);
    }

    /** @param array<int, float> $onHand */
    private function productRow(array $p, array $onHand): array
    {
        $assembly = $p['assembly'] ? $this->catalog->assemblyForSale($p['assembly'], $onHand) : null;
        $tracked = $assembly ? $assembly['buildable'] !== null : $p['track_stock'];

        return [
            'type' => 'product',
            'id' => $p['id'],
            'code' => $p['code'],
            'name' => $p['name'],
            'barcode' => $p['barcode'],
            'unit' => $p['unit'],
            'allow_decimal' => $p['allow_decimal'],
            'track_stock' => $tracked,
            'on_hand' => $tracked ? ($assembly['buildable'] ?? $onHand[$p['id']] ?? 0.0) : null,
            'min_stock' => $p['min_stock'] ?? 0.0, // ngưỡng "sắp hết" để tô màu số tồn trên thẻ
            'price' => $p['price'] === null ? null : $p['price'] + ($assembly['min_extra'] ?? 0),
            'assembly' => $assembly,
            'qty_pricing' => $p['qty_pricing'],
            // Chỉ các mức giá theo số lượng (không phải bảng bán lẻ) để màn POS gợi ý áp dụng
            'tiers' => $p['qty_pricing']
                ? array_values(array_filter($p['prices'], fn ($r) => $r['price_list_id'] !== $p['default_price_list_id'] && $r['min_qty'] !== null))
                : [],
            // Mọi bảng giá có giá cho sản phẩm (để đổi bảng giá trên từng dòng)
            'prices' => array_values(array_map(fn ($r) => [
                'price_list_id' => $r['price_list_id'],
                'price' => $r['price'],
                'min_qty' => $r['min_qty'],
            ], $p['prices'])),
            'default_price_list_id' => $p['default_price_list_id'],
            'image_url' => $p['image_url'],
        ];
    }

    private function serviceRow(array $s): array
    {
        return [
            'type' => 'service',
            'id' => $s['id'],
            'code' => $s['code'],
            'name' => $s['name'],
            'category' => $s['category'],
            'price' => $s['price'],
            'image_url' => $s['image_url'] ?? null,
        ];
    }

    private function packageRow(array $p): array
    {
        return [
            'type' => 'package',
            'id' => $p['id'],
            'code' => $p['code'],
            'name' => $p['name'],
            'kind' => $p['type'] === 'course' ? 'course' : 'combo',
            'category' => $p['type'] === 'course' ? 'Liệu trình' : 'Combo',
            'price' => (float) $p['price'],
            'items' => count($p['items']),
            'image_url' => $p['image_url'] ?? null,
            // Hạn dùng tính từ ngày mua: "1 tháng" / "30 ngày" / null (không hạn), để thu ngân báo khách
            'validity_label' => $p['validity_label'] ?? null,
        ];
    }
}
