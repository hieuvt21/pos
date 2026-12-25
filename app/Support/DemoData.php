<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Services\AssemblyForm;
use App\Modules\Core\Support\DocumentNumber;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Services\StockDocumentService;
use App\Modules\Packages\Models\CustomerPackage;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleReturnService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServicePackage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Dữ liệu mẫu để chạy thử: nhân viên, sản phẩm, dịch vụ, combo / liệu trình, khách, nhà cung cấp, phiếu nhập,
 * hóa đơn N ngày gần đây, trả hàng, thu nợ, gói của khách, lịch hẹn, chấm công (DemoAttendance).
 * Mọi chứng từ đi qua service thật (kho, công nợ, hoa hồng, chi tiêu khách tính như dùng thật).
 *
 * Dùng cho lệnh `pos:demo` (máy dev) và nút Tạo dữ liệu mẫu ở Hệ thống → Dữ liệu (quyết định #125). Đặt ngoài app/Modules
 * vì tạo dữ liệu cho mọi module. Tính năng đang tắt theo Loại cửa hàng (combo / liệu trình, lịch hẹn, hoa hồng)
 * thì không tạo phần đó. Người gọi tự kiểm tra web còn trống và mở transaction.
 */
final class DemoData
{
    /** Tài khoản mẫu: tên đăng nhập => [tên, SĐT, vai trò, nhãn vai trò]. "Xóa dữ liệu mẫu" xóa đúng các tài khoản này. */
    public const ACCOUNTS = [
        'demo.quanly' => ['Trần Thu Hà', '0911000001', 'manager', 'Quản lý'],
        'demo.thungan1' => ['Lê Ngọc Ánh', '0911000002', 'cashier', 'Thu ngân'],
        'demo.thungan2' => ['Phạm Minh Tú', '0911000003', 'cashier', 'Thu ngân'],
        'demo.kho' => ['Đỗ Văn Nam', '0911000004', 'warehouse', 'Kho'],
        'demo.ktv' => ['Vũ Thanh Thảo', '0911000005', StaffDirectory::TECHNICIAN, 'Kỹ thuật'],
    ];

    /** Số ngày hóa đơn chọn được ở giao diện. */
    public const DAYS = [7, 30, 60];

    public const DEFAULT_DAYS = 30;

    /** @var array<string, User> khóa = phần sau "demo." */
    private array $staff = [];

    private int $ok = 0;

    private int $skipped = 0;

    private bool $packagesOn = true;

    private bool $commissionOn = true;

    /** Tài khoản mẫu đang có (đã tạo mà chưa xóa). @return list<array{username: string, name: string, role: string}> */
    public static function accounts(): array
    {
        $users = User::whereIn('username', array_keys(self::ACCOUNTS))->get(['username', 'name'])->keyBy('username');

        $out = [];
        foreach (self::ACCOUNTS as $username => [, , , $label]) {
            if ($user = $users->get($username)) {
                $out[] = ['username' => $username, 'name' => $user->name, 'role' => $label];
            }
        }

        return $out;
    }

    public static function exists(): bool
    {
        return User::whereIn('username', array_keys(self::ACCOUNTS))->exists();
    }

    /**
     * Tạo toàn bộ dữ liệu mẫu (không tự mở transaction, không tự tắt thông báo: người gọi lo).
     *
     * @return array{sales: int, skipped: int, attendance: int}
     */
    public function build(string $password, int $days, bool $withAttendance = true): array
    {
        mt_srand(20261214);
        $days = max(1, min(300, $days));
        $start = CarbonImmutable::now()->subDays($days)->startOfDay();
        $this->packagesOn = Features::on(Features::PACKAGES);
        $this->commissionOn = Features::on(Features::COMMISSION);

        $this->makeStaff($password, $start);
        $products = $this->makeProducts($start);
        $systems = Features::on(Features::ASSEMBLED) ? $this->makeAssembled($start) : [];
        [$services, $packages] = $this->makeServices();
        $customers = $this->makeCustomers();
        $sales = $this->makeSales($start, $days, $products, $services, $packages, $customers);
        if ($systems) {
            $this->sellAssembled($systems, $start, $customers);
        }
        $this->makeReturns($sales);
        $this->collectDebts($customers);
        if ($packages) {
            $this->makePackages($start, $packages, $customers);
        }
        if (Features::on(Features::APPOINTMENTS)) {
            $this->makeAppointments($services, $customers);
        }
        $attendance = $withAttendance ? app(DemoAttendance::class)->build($this->staff, $start) : 0;

        return ['sales' => $this->ok, 'skipped' => $this->skipped, 'attendance' => $attendance];
    }

    /** Chạy `build` trong một transaction, tắt thông báo (hàng trăm hóa đơn, gói...). @return array{sales: int, skipped: int, attendance: int} */
    public static function create(string $password, int $days, bool $withAttendance = true): array
    {
        $muted = Notifier::$muted;
        Notifier::$muted = true;
        try {
            // Lỗi giữa chừng thì không để lại dữ liệu dở
            return DB::transaction(fn () => (new self)->build($password, $days, $withAttendance));
        } finally {
            Notifier::$muted = $muted;
        }
    }

    private function makeStaff(string $password, CarbonImmutable $start): void
    {
        $roles = Role::pluck('name')->all();
        foreach (self::ACCOUNTS as $username => [$name, $phone, $role]) {
            $user = User::create([
                'name' => $name,
                'username' => $username,
                'phone' => User::where('phone', $phone)->exists() ? null : $phone, // trùng SĐT của người thật thì để trống
                'password' => $password,
            ]);
            // Tạo trước ngày đầu của dữ liệu để Bảng công, chốt công tính cả các tháng trước
            $user->forceFill(['must_change_password' => false, 'created_at' => $start->subDay()])->save();
            if (in_array($role, $roles, true)) {
                $user->assignRole($role);
            }
            $this->staff[substr($username, 5)] = $user;
        }
    }

    /** Định mức hoa hồng; cửa hàng tắt hoa hồng thì để 0. @return array{0: string, 1: float} */
    private function commission(string $type, float $value): array
    {
        return $this->commissionOn ? [$type, $value] : ['amount', 0];
    }

    /** @return list<array{id: int, price: float, tracked: bool}> */
    private function makeProducts(CarbonImmutable $start): array
    {
        $unit = fn (string $name, bool $decimal = false) => Unit::firstOrCreate(['name' => $name], ['is_default' => false, 'is_active' => true, 'allow_decimal' => $decimal])->id;
        $cat = fn (string $name) => Category::firstOrCreate(['name' => $name], ['is_active' => true])->id;
        $retail = PriceList::where('is_default', true)->value('id');
        $wholesale = PriceList::where('is_default', false)->where('is_active', true)->value('id');

        // [tên, danh mục, đơn vị, giá bán, giá vốn, tồn đầu, tồn tối thiểu, mã vạch]
        $rows = [
            ['Nước suối Aquafina 500ml', 'Đồ uống', 'Chai', 6000, 3800, 240, 48, '8934588012112'],
            ['Coca-Cola lon 320ml', 'Đồ uống', 'Lon', 10000, 7200, 180, 48, '8935049500018'],
            ['Trà xanh Không Độ 455ml', 'Đồ uống', 'Chai', 10000, 7000, 120, 24, '8936010530158'],
            ['Sữa tươi Vinamilk 180ml', 'Đồ uống', 'Hộp', 8000, 6100, 150, 30, '8934673102114'],
            ['Cà phê G7 hòa tan (hộp 18 gói)', 'Đồ uống', 'Hộp', 56000, 44000, 30, 10, '8934627010014'],
            ['Bia Sài Gòn lon 330ml', 'Đồ uống', 'Lon', 15000, 11500, 8, 24, '8934822101014'],
            ['Mì Hảo Hảo tôm chua cay', 'Thực phẩm khô', 'Gói', 4500, 3400, 300, 60, '8934563138165'],
            ['Phở bò ăn liền Vifon', 'Thực phẩm khô', 'Gói', 9000, 6800, 80, 20, '8934561260101'],
            ['Gạo ST25 túi 5kg', 'Thực phẩm khô', 'Túi', 185000, 150000, 25, 5, null],
            ['Đường cát trắng 1kg', 'Gia vị', 'Gói', 28000, 22000, 40, 10, null],
            ['Nước mắm Nam Ngư 500ml', 'Gia vị', 'Chai', 32000, 25500, 36, 12, '8936017360031'],
            ['Dầu ăn Neptune 1L', 'Gia vị', 'Chai', 62000, 51000, 24, 8, '8934988010017'],
            ['Hạt nêm Knorr 400g', 'Gia vị', 'Gói', 38000, 30500, 4, 10, '8934868130125'],
            ['Bánh Chocopie hộp 12 cái', 'Bánh kẹo', 'Hộp', 52000, 42000, 30, 8, '8936036020015'],
            ['Kẹo Alpenliebe gói 120g', 'Bánh kẹo', 'Gói', 22000, 16500, 40, 10, '8934680030016'],
            ['Snack Oishi tôm cay 40g', 'Bánh kẹo', 'Gói', 6000, 4300, 100, 20, '8934803020011'],
            ['Bột giặt OMO 800g', 'Hóa phẩm', 'Gói', 45000, 37000, 30, 8, '8934868140018'],
            ['Nước rửa chén Sunlight 750g', 'Hóa phẩm', 'Chai', 29000, 23000, 30, 8, '8934868150017'],
            ['Giấy vệ sinh Pulppy 10 cuộn', 'Hóa phẩm', 'Bịch', 65000, 52000, 20, 5, '8935049920016'],
            ['Kem đánh răng P/S 230g', 'Hóa phẩm', 'Tuýp', 32000, 25000, 40, 10, '8934839120015'],
            ['Dầu gội Clear 340g', 'Mỹ phẩm', 'Chai', 98000, 79000, 18, 6, '8934868160016'],
            ['Sữa rửa mặt Senka 100g', 'Mỹ phẩm', 'Tuýp', 95000, 72000, 15, 5, '4901872837144'],
            ['Kem chống nắng Anessa 60ml', 'Mỹ phẩm', 'Chai', 520000, 410000, 8, 3, '4909978112957'],
            ['Mặt nạ giấy Innisfree', 'Mỹ phẩm', 'Miếng', 25000, 15000, 60, 15, '8809707283311'],
            ['Serum Vitamin C 30ml', 'Mỹ phẩm', 'Chai', 350000, 230000, 10, 3, null],
            ['Tinh dầu massage oải hương 100ml', 'Mỹ phẩm', 'Chai', 180000, 110000, 12, 4, null],
            ['Thịt heo xay', 'Thực phẩm tươi', 'Kg', 140000, 112000, 20, 5, null],
            ['Trứng gà (vỉ 10 quả)', 'Thực phẩm tươi', 'Vỉ', 35000, 28000, 40, 10, null],
            ['Túi nilon đựng hàng', 'Khác', 'Cái', 1000, 0, 0, 0, null],
            ['Phí giao hàng', 'Khác', 'Lần', 15000, 0, 0, 0, null],
        ];

        $supplier = Supplier::create(['code' => DocumentNumber::next('supplier'), 'name' => 'Công ty TNHH Phân phối Minh Phát', 'phone' => '02838000111', 'address' => 'Q. Tân Bình, TP.HCM', 'is_active' => true]);
        Supplier::create(['code' => DocumentNumber::next('supplier'), 'name' => 'Đại lý mỹ phẩm Hồng Nhung', 'phone' => '0909111222', 'is_active' => true]);

        $out = [];
        $opening = [];
        foreach ($rows as [$name, $category, $unitName, $price, $cost, $stock, $min, $barcode]) {
            $tracked = $stock > 0;
            [$ctype, $cvalue] = $category === 'Mỹ phẩm' ? $this->commission('percent', 5) : ['amount', 0];
            $p = Product::create([
                'code' => DocumentNumber::next('product'), 'name' => $name, 'barcode' => $barcode,
                'category_id' => $cat($category), 'unit_id' => $unit($unitName, $unitName === 'Kg'),
                'cost_price' => $cost, 'track_stock' => $tracked, 'min_stock' => $tracked ? $min : 0,
                'commission_type' => $ctype, 'commission_value' => $cvalue,
                'tax_rate' => 0, 'is_active' => true,
            ]);
            ProductPrice::create(['product_id' => $p->id, 'price_list_id' => $retail, 'price' => $price, 'min_qty' => null]);
            if ($wholesale && $tracked && $price < 70000) {
                ProductPrice::create(['product_id' => $p->id, 'price_list_id' => $wholesale, 'price' => round($price * 0.9, -2), 'min_qty' => 10]);
            }
            if ($tracked) {
                $opening[] = ['product_id' => $p->id, 'qty' => $stock, 'unit_cost' => $cost];
            }
            $out[] = ['id' => $p->id, 'price' => (float) $price, 'tracked' => $tracked];
        }

        $docs = app(StockDocumentService::class);
        $docs->create('receipt', ['doc_date' => $start->subDay()->toDateString(), 'reason' => 'opening', 'note' => 'Tồn đầu kỳ (dữ liệu mẫu)', 'lines' => $opening]);
        // Nhập thêm giữa kỳ từ nhà cung cấp
        $restock = array_values(array_filter($opening, fn ($l) => $l['qty'] >= 100));
        $docs->create('receipt', [
            'doc_date' => max($start, CarbonImmutable::now()->subDays(20))->toDateString(), 'reason' => 'purchase', 'supplier_id' => $supplier->id, 'note' => 'Nhập hàng định kỳ',
            'lines' => array_map(fn ($l) => ['product_id' => $l['product_id'], 'qty' => 60, 'unit_cost' => $l['unit_cost']], $restock),
        ]);

        return $out;
    }

    /**
     * Hai hệ thống lọc tổng dựng từ linh kiện (sản phẩm ghép): bán theo giá riêng, trừ kho theo linh kiện.
     *
     * @return list<int> id sản phẩm ghép
     */
    private function makeAssembled(CarbonImmutable $start): array
    {
        $unit = fn (string $name) => Unit::firstOrCreate(['name' => $name], ['is_default' => false, 'is_active' => true, 'allow_decimal' => false])->id;
        $cat = fn (string $name) => Category::firstOrCreate(['name' => $name], ['is_active' => true])->id;
        $retail = PriceList::where('is_default', true)->value('id');
        $product = function (string $name, int $category, int $unitId, float $price, array $more) use ($retail): Product {
            $p = Product::create(['code' => DocumentNumber::next('product'), 'name' => $name, 'category_id' => $category, 'unit_id' => $unitId, 'tax_rate' => 0] + $more);
            ProductPrice::create(['product_id' => $p->id, 'price_list_id' => $retail, 'price' => $price, 'min_qty' => null]);

            return $p;
        };

        // Linh kiện: vẫn là sản phẩm thường có tồn kho; loại không bán lẻ để "Ngừng bán". [tên, đơn vị, giá bán lẻ, giá vốn, tồn, bán lẻ]
        $rows = [
            'composite' => ['Cột lọc composite 1054', 'Cột', 2400000, 1700000, 12, false],
            'inox' => ['Cột lọc inox 304 phi 220', 'Cột', 4200000, 3100000, 6, false],
            'manual' => ['Van cơ sục rửa 3 chế độ', 'Cái', 450000, 280000, 15, true],
            'auto' => ['Van tự động AutoVal', 'Cái', 1900000, 1350000, 7, true],
            'carbon' => ['Than hoạt tính gáo dừa (bao 25kg)', 'Bao', 950000, 690000, 30, true],
            'sand' => ['Cát thạch anh (bao 50kg)', 'Bao', 220000, 130000, 40, true],
            'mangan' => ['Cát mangan khử sắt (bao 25kg)', 'Bao', 420000, 290000, 25, true],
            'frame' => ['Khung đỡ inox hệ lọc tổng', 'Bộ', 850000, 560000, 8, false],
            'roof' => ['Mái che hệ lọc tổng', 'Bộ', 1200000, 800000, 3, false],
            'salt' => ['Thùng muối hoàn nguyên 100L', 'Cái', 650000, 430000, 5, true],
        ];
        $parts = [];
        $opening = [];
        foreach ($rows as $key => [$name, $unitName, $price, $cost, $stock, $retailed]) {
            $parts[$key] = $product($name, $cat('Linh kiện lọc nước'), $unit($unitName), $price, ['cost_price' => $cost, 'track_stock' => true, 'min_stock' => 2, 'is_active' => $retailed])->id;
            $opening[] = ['product_id' => $parts[$key], 'qty' => $stock, 'unit_cost' => $cost];
        }
        app(StockDocumentService::class)->create('receipt', ['doc_date' => $start->subDay()->toDateString(), 'reason' => 'opening', 'note' => 'Linh kiện lọc nước (dữ liệu mẫu)', 'lines' => $opening]);

        $use = fn (array $list) => array_map(fn ($key, $qty) => ['product_id' => $parts[$key], 'qty' => $qty], array_keys($list), $list);
        $group = fn (string $name, bool $multiple, array $options) => [
            'id' => 0, 'name' => $name, 'multiple' => $multiple, 'required' => ! $multiple,
            'options' => array_map(fn (array $o, int $i) => ['id' => 0, 'name' => $o[0], 'price' => $o[1], 'is_default' => ! $multiple && $i === 0, 'components' => $use($o[2])], $options, array_keys($options)),
        ];
        $accessories = $group('Phụ kiện', true, [['Khung đỡ', 850000, ['frame' => 1]], ['Mái che', 1200000, ['roof' => 1]], ['Thùng muối', 650000, ['salt' => 1]]]);
        $systems = [
            ['Hệ thống lọc tổng đầu nguồn DN01', 7500000, ['carbon' => 1, 'sand' => 1], 1],
            ['Hệ thống lọc tổng đầu nguồn DN02', 13500000, ['carbon' => 2, 'sand' => 2, 'mangan' => 1], 2],
        ];
        $ids = [];
        foreach ($systems as [$name, $price, $fixed, $columns]) {
            $system = $product($name, $cat('Hệ thống lọc nước'), $unit('Bộ'), $price, ['is_assembled' => true, 'track_stock' => false, 'is_active' => true, 'description' => 'Lắp tại nhà khách, bảo hành 24 tháng.']);
            app(AssemblyForm::class)->save($system, ['components' => $use($fixed), 'groups' => [
                $group('Loại cột', false, [['Composite', 0, ['composite' => $columns]], ['Inox 304', 2500000 * $columns, ['inox' => $columns]]]),
                $group('Loại van', false, [['Van cơ', 0, ['manual' => $columns]], ['Van tự động', 1800000 * $columns, ['auto' => $columns]]]),
                $accessories,
            ]]);
            $ids[] = $system->id;
        }

        return $ids;
    }

    /** Vài hóa đơn bán hệ thống lọc với cấu hình khác nhau. @param list<int> $systems @param list<int> $customers */
    private function sellAssembled(array $systems, CarbonImmutable $start, array $customers): void
    {
        $checkout = app(SaleService::class);
        $seller = $this->staff['quanly']->id;
        // [sản phẩm, vị trí khách, ngày thứ mấy, tên các lựa chọn]
        foreach ([[0, 1, 1, ['Composite', 'Van cơ']], [0, 4, 2, ['Inox 304', 'Van tự động', 'Khung đỡ']], [1, 7, 3, ['Composite', 'Van tự động', 'Khung đỡ', 'Mái che']]] as [$system, $customer, $day, $names]) {
            $at = min($start->addDays($day)->setTime(14, 30), CarbonImmutable::now()->subHour());
            $options = Product::findOrFail($systems[$system])->optionGroups()->with('options')->get()
                ->flatMap(fn ($group) => $group->options->whereIn('name', $names)->pluck('id'))->all();
            $cart = [
                'customer_id' => $customers[$customer], 'sold_by' => $seller, 'sold_at' => $at->format('Y-m-d\TH:i'),
                'lines' => [['type' => 'product', 'id' => $systems[$system], 'qty' => 1, 'options' => $options]],
            ];
            $total = (float) $checkout->quote($cart)['totals']['total'];
            $checkout->checkout($cart + ['payments' => [['method' => 'transfer', 'amount' => $total]]], $seller, ['allow_backdate' => true]);
            $this->ok++;
        }
    }

    /** @return array{0: list<array{id: int, price: float}>, 1: list<int>} */
    private function makeServices(): array
    {
        $hair = ServiceCategory::create(['name' => 'Chăm sóc tóc', 'is_active' => true])->id;
        $skin = ServiceCategory::create(['name' => 'Chăm sóc da', 'is_active' => true])->id;
        $body = ServiceCategory::create(['name' => 'Massage & thư giãn', 'is_active' => true])->id;
        $nail = ServiceCategory::create(['name' => 'Làm móng', 'is_active' => true])->id;

        $rows = [
            ['Gội đầu dưỡng sinh', $hair, 60000, 'amount', 15000],
            ['Gội + sấy tạo kiểu', $hair, 80000, 'amount', 20000],
            ['Hấp dầu phục hồi', $hair, 150000, 'percent', 15],
            ['Chăm sóc da cơ bản', $skin, 250000, 'percent', 10],
            ['Lấy nhân mụn', $skin, 200000, 'percent', 10],
            ['Đắp mặt nạ collagen', $skin, 120000, 'amount', 20000],
            ['Massage cổ vai gáy 30 phút', $body, 150000, 'amount', 30000],
            ['Massage body 60 phút', $body, 350000, 'percent', 12],
            ['Sơn gel tay', $nail, 120000, 'amount', 25000],
            ['Cắt da + sơn thường', $nail, 70000, 'amount', 15000],
        ];
        $services = [];
        $ids = [];
        foreach ($rows as [$name, $category, $price, $type, $value]) {
            [$ctype, $cvalue] = $this->commission($type, $value);
            $s = Service::create(['code' => DocumentNumber::next('service'), 'name' => $name, 'service_category_id' => $category, 'price' => $price, 'commission_type' => $ctype, 'commission_value' => $cvalue, 'is_active' => true]);
            $services[] = ['id' => $s->id, 'price' => (float) $price];
            $ids[$name] = $s->id;
        }

        if (! $this->packagesOn) {
            return [$services, []];
        }

        $package = function (string $type, string $name, int $category, float $price, ?int $validity, array $items, ?int $remind = null) {
            [$stype, $svalue] = $this->commission('percent', 5);
            $p = ServicePackage::create([
                'code' => DocumentNumber::next('service_package'), 'type' => $type, 'name' => $name, 'service_category_id' => $category, 'price' => $price,
                'validity_days' => $validity, 'warranty_days' => null, 'remind_after_days' => $remind,
                'sale_commission_type' => $stype, 'sale_commission_value' => $svalue,
                'usage_commission_mode' => 'per_item', 'usage_commission_type' => 'amount', 'usage_commission_value' => 0, 'is_active' => true,
            ]);
            foreach ($items as [$serviceId, $qty, $commission]) {
                $p->items()->create(['service_id' => $serviceId, 'quantity' => $qty, 'commission_type' => 'amount', 'commission_value' => $this->commissionOn ? $commission : 0]);
            }

            return $p->id;
        };
        $packages = [
            $package('combo', 'Combo 10 lần gội dưỡng sinh', $hair, 500000, 180, [[$ids['Gội đầu dưỡng sinh'], 10, 10000]], 7),
            $package('combo', 'Combo 5 lần massage cổ vai gáy', $body, 650000, 90, [[$ids['Massage cổ vai gáy 30 phút'], 5, 25000]], 14),
            $package('course', 'Liệu trình trị mụn 6 buổi', $skin, 1500000, 120, [[$ids['Lấy nhân mụn'], 4, 20000], [$ids['Chăm sóc da cơ bản'], 2, 20000]], 10),
        ];

        return [$services, $packages];
    }

    /** @return list<int> */
    private function makeCustomers(): array
    {
        $names = [
            ['Nguyễn Thị Hoa', 'female'], ['Trần Văn Minh', 'male'], ['Lê Thị Thu', 'female'], ['Phạm Quốc Bảo', 'male'],
            ['Hoàng Thị Mai', 'female'], ['Võ Thanh Tâm', 'female'], ['Đặng Minh Khoa', 'male'], ['Bùi Thị Lan', 'female'],
            ['Ngô Gia Hân', 'female'], ['Huỳnh Văn Phúc', 'male'], ['Phan Thị Ngọc', 'female'], ['Trương Mỹ Linh', 'female'],
            ['Đinh Công Danh', 'male'], ['Lý Thị Kim', 'female'], ['Mai Anh Tuấn', 'male'], ['Tạ Thị Yến', 'female'],
            ['Châu Ngọc Trâm', 'female'], ['Dương Văn Hải', 'male'], ['Kiều Thị Nhung', 'female'], ['La Bảo Ngân', 'female'],
            ['Quách Văn Toàn', 'male'], ['Tôn Nữ Diệu', 'female'], ['Vương Thị Hạnh', 'female'], ['Hà Minh Đức', 'male'],
            ['Từ Thị Phương', 'female'],
        ];
        $jobs = ['Nhân viên văn phòng', 'Giáo viên', 'Kinh doanh', 'Sinh viên', 'Nội trợ', 'Kế toán', null];
        $streets = ['Lê Lợi', 'Nguyễn Trãi', 'Hai Bà Trưng', 'Trần Hưng Đạo', 'Lý Thường Kiệt', 'Phan Đình Phùng'];
        $month = (int) now()->format('m');

        $ids = [];
        foreach ($names as $i => [$name, $gender]) {
            $birth = $i % 6 === 0
                ? sprintf('%d-%02d-%02d', mt_rand(1975, 2003), $month, mt_rand(1, 28)) // sinh nhật trong tháng
                : sprintf('%d-%02d-%02d', mt_rand(1970, 2004), mt_rand(1, 12), mt_rand(1, 28));
            $c = Customer::create([
                'code' => DocumentNumber::next('customer'), 'name' => $name, 'gender' => $gender,
                'avatar' => $gender === 'male' ? 'preset:nam' : 'preset:nu', 'phone' => sprintf('09%08d', 12340000 + $i * 7919),
                'address' => mt_rand(1, 250).' '.$streets[$i % count($streets)], 'occupation' => $jobs[$i % count($jobs)],
                'birth_date' => $i % 4 === 3 ? null : $birth, 'birth_year' => $i % 4 === 3 ? mt_rand(1975, 2000) : null,
            ]);
            $ids[] = $c->id;
        }

        return $ids;
    }

    /**
     * @param  list<array{id: int, price: float, tracked: bool}>  $products
     * @param  list<array{id: int, price: float}>  $services
     * @param  list<int>  $packages
     * @param  list<int>  $customers
     * @return list<Sale>
     */
    private function makeSales(CarbonImmutable $start, int $days, array $products, array $services, array $packages, array $customers): array
    {
        $checkout = app(SaleService::class);
        $now = CarbonImmutable::now();
        $sellers = [$this->staff['thungan1']->id, $this->staff['thungan2']->id, $this->staff['quanly']->id];
        $ktv = $this->staff['ktv']->id;
        $regulars = array_slice($customers, 0, 10); // khách quen mua nhiều hơn
        $sales = [];

        for ($d = 0; $d <= $days; $d++) {
            $day = $start->addDays($d);
            $count = mt_rand(1, 3) + ($day->isWeekend() ? 2 : 0);
            $times = [];
            for ($k = 0; $k < $count; $k++) {
                $times[] = $day->setTime(mt_rand(8, 20), mt_rand(0, 59));
            }
            sort($times);

            foreach ($times as $at) {
                if ($at->greaterThan($now->subMinutes(10))) {
                    $this->skipped++;

                    continue;
                }
                $r = mt_rand(1, 100);
                $customer = $r <= 35 ? $regulars[array_rand($regulars)] : ($r <= 65 ? $customers[array_rand($customers)] : null);

                $lines = [];
                $kind = mt_rand(1, 100);
                if ($kind <= 55) { // tạp hóa
                    foreach ((array) array_rand($products, mt_rand(1, 4)) as $idx) {
                        $lines[] = ['type' => 'product', 'id' => $products[$idx]['id'], 'qty' => mt_rand(1, 100) <= 80 ? 1 : mt_rand(2, 6)];
                    }
                } else { // spa, có khi mua kèm sản phẩm
                    foreach ((array) array_rand($services, mt_rand(1, 2)) as $idx) {
                        // Tắt hoa hồng thì màn POS không chọn nhân viên thực hiện
                        $lines[] = ['type' => 'service', 'id' => $services[$idx]['id'], 'qty' => 1] + ($this->commissionOn ? ['staff_id' => $ktv] : []);
                    }
                    if (mt_rand(1, 100) <= 30) {
                        $lines[] = ['type' => 'product', 'id' => $products[mt_rand(20, 25)]['id'], 'qty' => 1];
                    }
                }
                if ($packages && $customer && mt_rand(1, 100) <= 6) { // bán gói ngay tại quầy
                    $lines[] = ['type' => 'package', 'id' => $packages[array_rand($packages)], 'qty' => 1];
                }
                if (mt_rand(1, 100) <= 10) {
                    $lines[0] += ['discount_type' => 'percent', 'discount_value' => 10];
                }

                $data = ['customer_id' => $customer, 'sold_by' => $sellers[array_rand($sellers)], 'lines' => $lines, 'sold_at' => $at->format('Y-m-d\TH:i')];
                if (mt_rand(1, 100) <= 5) {
                    $data += ['discount_type' => 'amount', 'discount_value' => 5000];
                }

                try {
                    $total = (float) $checkout->quote($data, ['allow_discount' => true])['totals']['total'];
                    $pay = mt_rand(1, 100);
                    $data['payments'] = match (true) {
                        $customer && $pay <= 8 => [['method' => 'cash', 'amount' => round($total * 0.5, -3)]], // ghi nợ một nửa
                        $pay <= 33 => [['method' => 'transfer', 'amount' => $total]],
                        $pay <= 43 => [['method' => 'card', 'amount' => $total]],
                        default => [['method' => 'cash', 'amount' => ceil($total / 10000) * 10000]], // khách đưa chẵn, trả lại tiền thừa
                    };
                    $sales[] = $checkout->checkout($data, $data['sold_by'], ['allow_discount' => true, 'allow_debt' => true, 'allow_backdate' => true]);
                    $this->ok++;
                } catch (ValidationException) {
                    $this->skipped++;
                }
            }
        }

        return $sales;
    }

    /** @param list<Sale> $sales */
    private function makeReturns(array $sales): void
    {
        $returns = app(SaleReturnService::class);
        $done = 0;
        foreach (array_reverse($sales) as $sale) {
            $line = $sale->lines->firstWhere('type', 'product');
            if (! $line || $done >= 5 || mt_rand(1, 100) > 15) {
                continue;
            }
            try {
                $returns->create($sale, [['line_id' => $line->id, 'quantity' => 1]], 'cash', 'Khách đổi ý (dữ liệu mẫu)', $this->staff['quanly']->id);
                $done++;
            } catch (ValidationException) {
                // bỏ qua dòng không trả được
            }
        }
    }

    /** @param list<int> $customers */
    private function collectDebts(array $customers): void
    {
        $service = app(CustomerService::class);
        $paidOnce = 0;
        foreach ($customers as $id) {
            $debt = $service->debtBalance($id);
            if ($debt > 0 && $paidOnce < 3) {
                $service->receiveDebt($id, round($debt / 2, -3) ?: $debt, 'cash', $this->staff['thungan1']->id, 'Khách trả bớt nợ (dữ liệu mẫu)');
                $paidOnce++;
            }
        }
    }

    /**
     * @param  list<int>  $packages
     * @param  list<int>  $customers
     */
    private function makePackages(CarbonImmutable $start, array $packages, array $customers): void
    {
        $service = app(PackageService::class);
        $checkout = app(SaleService::class);
        $now = CarbonImmutable::now();
        foreach (array_slice($customers, 0, 6) as $i => $customerId) {
            $at = min($start->addDays(5 + $i * 6)->setTime(10, 0), $now->subHour()); // 7 ngày dữ liệu: dồn về trước giờ hiện tại
            try {
                // Bán gói luôn có hóa đơn (giống trang Gói của khách)
                $seller = $this->staff['quanly']->id;
                $cart = [
                    'customer_id' => $customerId, 'sold_by' => $seller, 'apply_tier' => false, 'sold_at' => $at->format('Y-m-d\TH:i'),
                    'lines' => [['type' => 'package', 'id' => $packages[$i % count($packages)], 'qty' => 1]],
                ];
                $total = (float) $checkout->quote($cart)['totals']['total'];
                $checkout->checkout($cart + ['payments' => [['method' => $i % 2 ? 'transfer' : 'cash', 'amount' => $total]]], $seller, ['allow_backdate' => true]);
                $this->ok++;
            } catch (ValidationException) {
                continue;
            }
        }

        // Dùng bớt buổi: gói nào cũng đã làm vài lần, một gói gần hết
        foreach (CustomerPackage::with('items')->get() as $n => $package) {
            foreach ($package->items as $item) {
                $total = $item->total_qty === null ? 6 : (int) $item->total_qty; // gói không giới hạn: dùng vài lần
                $uses = min($total - 1, $n === 0 ? $total - 1 : mt_rand(1, 3));
                for ($k = 0; $k < $uses; $k++) {
                    try {
                        $service->consume($package->id, $item->id, $this->staff['ktv']->id, 1, $this->staff['thungan1']->id);
                    } catch (ValidationException) {
                        break;
                    }
                }
            }
        }
    }

    /**
     * @param  list<array{id: int, price: float}>  $services
     * @param  list<int>  $customers
     */
    private function makeAppointments(array $services, array $customers): void
    {
        $service = app(AppointmentService::class);
        $today = CarbonImmutable::today();
        $plan = [[0, '09:00'], [0, '10:30'], [0, '14:00'], [0, '16:30'], [1, '09:30'], [1, '15:00'], [2, '10:00'], [3, '17:00'], [5, '11:00']];
        foreach ($plan as $i => [$offset, $time]) {
            $customerId = $customers[($i * 3 + 7) % count($customers)];
            $items = [['service_id' => $services[$i % count($services)]['id']]];
            // Khách có gói thì đặt lịch dùng buổi trong gói
            $option = $this->packagesOn ? collect($service->packageOptions($customerId))->first() : null;
            if ($option && $i % 2 === 0) {
                $items = [['service_id' => $option['items'][0]['service_id'], 'customer_package_id' => $option['id']]];
            }
            try {
                $a = $service->create(['customer_id' => $customerId, 'date' => $today->addDays($offset)->toDateString(), 'time' => $time, 'items' => $items, 'note' => null], $this->staff['thungan1']->id);
                if ($offset === 0 && $i === 0) {
                    $service->arrive($a->id, $this->staff['thungan1']->id);
                }
            } catch (ValidationException) {
                continue; // vd. giờ đã qua, trùng lịch
            }
        }
    }
}
