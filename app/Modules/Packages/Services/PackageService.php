<?php

namespace App\Modules\Packages\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\Commission;
use App\Modules\Core\Support\DocumentNumber;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Core\Support\Validity;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Packages\Models\CustomerPackage;
use App\Modules\Packages\Models\CustomerPackageAdjustment;
use App\Modules\Packages\Models\CustomerPackageItem;
use App\Modules\Packages\Models\CustomerPackageUse;
use App\Modules\Packages\Support\PackageAlerts;
use App\Modules\Packages\Support\PackageNotices;
use App\Modules\ServiceCatalog\Services\ServiceCatalogService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * API công khai của module Gói của khách: bán gói, trừ buổi, hoàn buổi, đọc gói của khách.
 * Trang Gói của khách và (sau này) màn Bán hàng đều gọi qua lớp này nên chỉ có MỘT bộ quy tắc.
 *
 * Lỗi nghiệp vụ ném ValidationException với khóa trùng tên ô trên form để giao diện hiện đúng chỗ.
 */
class PackageService
{
    /** Người vừa bấm dùng buổi được tự hoàn tác trong số phút này; quá thời gian chỉ người có quyền điều chỉnh. */
    public const UNDO_WINDOW_MINUTES = 10;

    public const MAX_USE_QTY = 100;

    public function __construct(
        private readonly ServiceCatalogService $catalog,
        private readonly CustomerService $customers,
    ) {}

    /**
     * Bán một combo / liệu trình cho khách. Một transaction: tạo gói, cộng chi tiêu, ghi nợ phần chưa thu.
     *
     * `$data`: customer_id, service_package_id, sold_by (nhân viên bán, bắt buộc), created_by (người thao tác),
     * discount_type ('amount' | 'percent'), discount_value, paid_amount (bỏ trống = thu đủ), payment_method (bắt buộc khi có thu),
     * note, purchased_at, idempotency_key (chống bấm đúp: gửi lại cùng khóa thì trả lại gói đã tạo).
     *
     * Chi tiêu khách (`total_spent`) tăng theo GIÁ BÁN sau giảm, kể cả phần còn nợ. Hoa hồng người bán tính trên giá bán sau giảm.
     * `list_price`: giá gói trước giảm khi khác giá mẫu (hóa đơn bán cao hơn giá gói); bỏ trống = giá của mẫu gói.
     * `sale_id` (hóa đơn POS): gói bán kèm hóa đơn thì hóa đơn mới ghi chi tiêu và công nợ khách, gói chỉ ghi nhận đã thu đủ giá bán.
     * Quyền giảm giá do nơi gọi kiểm tra (service không biết người dùng).
     */
    public function issue(array $data): CustomerPackage
    {
        $key = ($data['idempotency_key'] ?? null) ?: null;

        try {
            return DB::transaction(fn () => $this->doIssue($data, $key));
        } catch (UniqueConstraintViolationException $e) {
            if ($key && ($existing = CustomerPackage::where('idempotency_key', $key)->first())) {
                return $existing->load('items');
            }
            throw $e;
        }
    }

    private function doIssue(array $data, ?string $key): CustomerPackage
    {
        if ($key && ($existing = CustomerPackage::where('idempotency_key', $key)->first())) {
            return $existing->load('items');
        }

        $customerId = (int) ($data['customer_id'] ?? 0);
        if (! $customerId || ! $this->customers->find($customerId)) {
            throw ValidationException::withMessages(['customer_id' => 'Vui lòng chọn khách hàng.']);
        }

        $template = $this->catalog->findPackage((int) ($data['service_package_id'] ?? 0));
        if (! $template || $template['deleted'] || ! $template['is_active']) {
            throw ValidationException::withMessages(['service_package_id' => 'Combo / liệu trình này không còn bán.']);
        }

        $soldBy = (int) ($data['sold_by'] ?? 0);
        if (! $soldBy || ! StaffDirectory::exists($soldBy)) {
            throw ValidationException::withMessages(['sold_by' => 'Vui lòng chọn nhân viên bán.']);
        }

        $decimals = (int) (Setting::finance()['decimals'] ?? 0);
        $list = round((float) ($data['list_price'] ?? $template['price']), $decimals);

        // Giảm giá: theo số tiền hoặc %
        $discountType = ($data['discount_type'] ?? 'amount') === 'percent' ? 'percent' : 'amount';
        $discountValue = max(0.0, (float) ($data['discount_value'] ?? 0));
        if ($discountType === 'percent') {
            if ($discountValue > 100) {
                throw ValidationException::withMessages(['discount_value' => 'Giảm giá tối đa 100%.']);
            }
            $discount = round($list * $discountValue / 100, $decimals);
        } else {
            if ($discountValue > $list) {
                throw ValidationException::withMessages(['discount_value' => 'Giảm giá không được lớn hơn giá gói.']);
            }
            $discount = round($discountValue, $decimals);
        }
        $price = round($list - $discount, $decimals);

        // Thu tiền: bỏ trống = thu đủ; thu thiếu thì phần còn lại thành công nợ
        $hasPaid = array_key_exists('paid_amount', $data) && $data['paid_amount'] !== null && $data['paid_amount'] !== '';
        $saleId = ((int) ($data['sale_id'] ?? 0)) ?: null;
        $hasPaid = $hasPaid && ! $saleId;
        $paid = $hasPaid ? round((float) $data['paid_amount'], $decimals) : $price;
        if ($paid < 0 || $paid > $price) {
            throw ValidationException::withMessages(['paid_amount' => 'Số đã thu không được âm và không được lớn hơn giá bán.']);
        }
        $method = $data['payment_method'] ?? null;
        if ($paid > 0 && ! $saleId && ! in_array($method, PaymentMethods::keys(), true)) {
            throw ValidationException::withMessages(['payment_method' => 'Vui lòng chọn phương thức thanh toán.']);
        }
        if ($paid <= 0) {
            $method = null;
        }
        $debt = round($price - $paid, $decimals);

        $purchasedAt = isset($data['purchased_at']) ? Carbon::parse($data['purchased_at']) : now();
        // Hạn theo tháng (ưu tiên) hoặc theo ngày; chụp lại để sửa mẫu sau này không làm đổi gói đã bán
        $months = ($template['validity_months'] ?? null) ?: null;
        $days = $months ? null : (($template['validity_days'] ?? null) ?: null);
        $actor = isset($data['created_by']) ? (int) $data['created_by'] : $soldBy;

        $package = CustomerPackage::create([
            'code' => DocumentNumber::next('customer_package'),
            'customer_id' => $customerId,
            'service_package_id' => $template['id'],
            'type' => $template['type'],
            'name' => $template['name'],
            'list_price' => $list,
            'discount_amount' => $discount,
            'price' => $price,
            'paid_amount' => $paid,
            'debt_amount' => $debt,
            'payment_method' => $method,
            'validity_days' => $days,
            'validity_months' => $months,
            // Bảo hành sau khi dùng hết: chụp theo tháng HOẶC theo ngày như mẫu
            'warranty_months' => ($template['warranty_months'] ?? null) ?: null,
            'warranty_days' => ($template['warranty_months'] ?? null) ? null : $template['warranty_days'],
            'purchased_at' => $purchasedAt,
            // Mua 18/11 hạn 30 ngày: dùng đến hết 18/12. Mua 16/12 hạn 1 tháng: đến hết 16/01; mua 31/01 hạn 1 tháng: đến hết 28/02
            'expires_at' => Validity::until($purchasedAt, $days, $months),
            'sale_commission_type' => $template['sale_commission_type'],
            'sale_commission_value' => $template['sale_commission_value'],
            'sale_commission' => Commission::amount($template['sale_commission_type'], $template['sale_commission_value'], $price),
            'sold_by' => $soldBy,
            'created_by' => $actor,
            'note' => ($data['note'] ?? null) ?: null,
            'idempotency_key' => $key,
            'sale_id' => $saleId,
        ]);

        // Chụp từng dịch vụ: số lần, giá lẻ và định mức hoa hồng khi dùng (đã áp dụng "hoa hồng chung" nếu có)
        foreach ($template['items'] as $item) {
            $package->items()->create([
                'service_id' => $item['service_id'],
                'service_name' => $item['service_name'],
                'service_price' => $item['service_price'],
                'total_qty' => $item['quantity'],
                'used_qty' => 0,
                'commission_type' => $item['commission_type'],
                'commission_value' => $item['commission_value'],
            ]);
        }

        if ($price > 0 && ! $saleId) {
            $this->customers->addSpent($customerId, $price);
        }
        if ($debt > 0) {
            $this->customers->addDebt($customerId, $debt, 'customer_package', $package->id, $actor, "Còn nợ khi mua {$package->code} - {$package->name}");
        }

        PackageAlerts::forget();
        PackageNotices::sold($package, $actor);

        return $package->load('items');
    }

    /**
     * Trừ buổi: khách dùng dịch vụ `$itemId` của gói `$packageId`. Nhân viên thực hiện bắt buộc (để tính hoa hồng).
     * Khóa dòng gói trong transaction nên hai máy bấm cùng lúc không trừ quá số buổi còn lại.
     * Gửi lại cùng `$idempotencyKey` (bấm đúp) thì trả lại lượt đã ghi, không trừ thêm.
     */
    public function consume(int $packageId, int $itemId, int $staffId, int $quantity = 1, ?int $recordedBy = null, ?string $note = null, ?string $idempotencyKey = null): CustomerPackageUse
    {
        $key = $idempotencyKey ?: null;

        try {
            return DB::transaction(fn () => $this->doConsume($packageId, $itemId, $staffId, $quantity, $recordedBy, $note, $key));
        } catch (UniqueConstraintViolationException $e) {
            if ($key && ($existing = CustomerPackageUse::where('idempotency_key', $key)->first())) {
                return $existing;
            }
            throw $e;
        }
    }

    private function doConsume(int $packageId, int $itemId, int $staffId, int $quantity, ?int $recordedBy, ?string $note, ?string $key): CustomerPackageUse
    {
        if ($key && ($existing = CustomerPackageUse::where('idempotency_key', $key)->first())) {
            return $existing;
        }

        if ($quantity < 1 || $quantity > self::MAX_USE_QTY) {
            throw ValidationException::withMessages(['quantity' => 'Số buổi phải từ 1 đến '.self::MAX_USE_QTY.'.']);
        }
        if (! $staffId || ! StaffDirectory::exists($staffId)) {
            throw ValidationException::withMessages(['staff_id' => 'Vui lòng chọn nhân viên thực hiện.']);
        }

        $package = CustomerPackage::whereKey($packageId)->lockForUpdate()->first();
        if (! $package) {
            throw ValidationException::withMessages(['item_id' => 'Không tìm thấy gói.']);
        }
        $item = $package->items()->whereKey($itemId)->lockForUpdate()->first();
        if (! $item) {
            throw ValidationException::withMessages(['item_id' => 'Dịch vụ này không có trong gói.']);
        }

        $status = $package->status();
        if ($status !== CustomerPackage::ACTIVE) {
            throw ValidationException::withMessages(['item_id' => match ($status) {
                CustomerPackage::EXPIRED => 'Gói đã hết hạn.',
                CustomerPackage::CANCELLED => 'Gói đã hủy.',
                default => 'Gói đã dùng hết.',
            }]);
        }

        $remaining = $item->remaining();
        if ($remaining !== null && $quantity > $remaining) {
            throw ValidationException::withMessages(['quantity' => $remaining === 0 ? 'Dịch vụ này đã hết buổi.' : "Chỉ còn {$remaining} buổi."]);
        }

        $use = CustomerPackageUse::create([
            'customer_package_id' => $package->id,
            'customer_package_item_id' => $item->id,
            'type' => CustomerPackageUse::TYPE_USE,
            'quantity' => $quantity,
            'staff_id' => $staffId,
            'recorded_by' => $recordedBy,
            'used_at' => now(),
            // Hoa hồng một lần dùng tính trên giá lẻ của dịch vụ, chốt ngay lúc dùng
            'commission' => round(Commission::amount($item->commission_type, $item->commission_value, $item->service_price) * $quantity, 2),
            'note' => ($note ?? null) ?: null,
            'idempotency_key' => $key,
        ]);

        $item->forceFill(['used_qty' => $item->used_qty + $quantity])->save();
        $this->refreshCompletion($package);
        PackageNotices::used($package, $item, $quantity, $staffId, $recordedBy);

        return $use;
    }

    /**
     * Hoàn lại một lượt dùng buổi bằng dòng đảo (không xóa lượt cũ). Hoa hồng của lượt đó cũng được đảo.
     * `$canAdjust` = người thao tác có quyền điều chỉnh (quản lý): hoàn được bất cứ lúc nào.
     * Người khác chỉ hoàn được lượt do chính mình vừa bấm trong UNDO_WINDOW_MINUTES phút.
     */
    public function undo(int $useId, int $actorId, bool $canAdjust, ?string $reason = null): CustomerPackageUse
    {
        return DB::transaction(function () use ($useId, $actorId, $canAdjust, $reason) {
            $use = CustomerPackageUse::whereKey($useId)->lockForUpdate()->first();
            if (! $use) {
                throw ValidationException::withMessages(['use' => 'Không tìm thấy lượt dùng.']);
            }
            if (! in_array($use->type, [CustomerPackageUse::TYPE_USE, CustomerPackageUse::TYPE_WARRANTY], true)) {
                throw ValidationException::withMessages(['use' => 'Chỉ hoàn được lượt dùng hoặc lượt bảo hành.']);
            }
            if (CustomerPackageUse::where('reverses_id', $use->id)->exists()) {
                throw ValidationException::withMessages(['use' => 'Lượt dùng này đã được hoàn.']);
            }
            if (! $this->canUndo($use, $actorId, $canAdjust)) {
                throw ValidationException::withMessages(['use' => 'Chỉ người vừa bấm mới hoàn tác được trong '.self::UNDO_WINDOW_MINUTES.' phút. Quá thời gian, vui lòng nhờ quản lý.']);
            }

            $package = CustomerPackage::whereKey($use->customer_package_id)->lockForUpdate()->firstOrFail();
            if ($package->cancelled_at) {
                throw ValidationException::withMessages(['use' => 'Gói đã hủy, không hoàn buổi được nữa.']);
            }
            $item = $use->customer_package_item_id ? CustomerPackageItem::whereKey($use->customer_package_item_id)->lockForUpdate()->first() : null;
            if ($item && $use->type === CustomerPackageUse::TYPE_USE) {
                $item->forceFill(['used_qty' => max(0, $item->used_qty - $use->quantity)])->save();
            }

            $reverse = CustomerPackageUse::create([
                'customer_package_id' => $package->id,
                'customer_package_item_id' => $use->customer_package_item_id,
                'type' => CustomerPackageUse::TYPE_REVERSE,
                'quantity' => $use->quantity,
                'staff_id' => $use->staff_id,
                'recorded_by' => $actorId,
                'used_at' => now(),
                'commission' => -$use->commission,
                'reverses_id' => $use->id,
                'note' => ($reason ?? null) ?: null,
            ]);

            $this->refreshCompletion($package);

            return $reverse;
        });
    }

    /** Quy tắc hoàn tác, dùng chung cho nút trên giao diện và khi hoàn thật. */
    public function canUndo(CustomerPackageUse $use, int $actorId, bool $canAdjust): bool
    {
        if ($canAdjust) {
            return true;
        }

        return $use->recorded_by === $actorId
            && $use->created_at !== null
            && $use->created_at->gte(now()->subMinutes(self::UNDO_WINDOW_MINUTES));
    }

    /**
     * Mọi gói của khách, mới mua trước. Xem `packageArray` để biết các khóa; thêm `remind` = {qty, unit}
     * (thời gian gợi ý hẹn khách quay lại, unit 'month' | 'day', lấy từ mẫu combo / liệu trình, null nếu không đặt).
     *
     * @return list<array>
     */
    public function forCustomer(int $customerId): array
    {
        $now = now();
        $packages = CustomerPackage::where('customer_id', $customerId)->with('items')->orderByDesc('purchased_at')->orderByDesc('id')->get();
        $names = StaffDirectory::names($packages->pluck('sold_by')->all());
        $remind = $this->catalog->reminders($packages->pluck('service_package_id')->all());

        return $packages->map(fn (CustomerPackage $p) => $this->packageArray($p, $now, $names) + ['remind' => $remind[$p->service_package_id] ?? null])->all();
    }

    /**
     * Mỗi khách có bao nhiêu gói: combo và liệu trình đang có (còn dùng được hoặc còn bảo hành), và số gói đã kết thúc.
     *
     * @param  list<int>  $customerIds
     * @return array<int, array{combo: int, course: int, ended: int}>
     */
    public function countsFor(array $customerIds): array
    {
        $now = now();
        $out = array_fill_keys($customerIds, ['combo' => 0, 'course' => 0, 'ended' => 0]);
        foreach (CustomerPackage::whereIn('customer_id', $customerIds)->get() as $p) {
            $open = in_array($p->status($now), [CustomerPackage::ACTIVE, CustomerPackage::WARRANTY], true);
            $out[$p->customer_id][$open ? ($p->type === 'combo' ? 'combo' : 'course') : 'ended']++;
        }

        return $out;
    }

    /** Mã GK theo id gói. @param list<int> $ids @return array<int, string> */
    public function codes(array $ids): array
    {
        return CustomerPackage::whereIn('id', array_filter($ids))->pluck('code', 'id')->all();
    }

    /**
     * Một gói dưới dạng mảng thuần.
     * `status`: active | warranty | closed | expired | cancelled (tính khi đọc). `days_left`: số ngày còn dùng được (0 = hết hạn hôm nay),
     * null nếu không hạn hoặc gói không còn dùng. `expires_on`: ngày hết hạn 'Y-m-d' (dùng được hết ngày này), null nếu không hạn.
     * `validity_label`: hạn lúc mua ("1 tháng" / "30 ngày"). `warranty_label`: bảo hành sau khi dùng hết ("3 tháng" / "10 ngày" / null). `sale_id`: hóa đơn POS đã bán gói này (null nếu bán ở trang Gói của khách).
     * `items[].remaining` null = không giới hạn số lần. `can_use` cho biết nút Dùng có bật không.
     * Quan hệ `items` cần nạp sẵn.
     *
     * @param  array<int, string>  $staffNames  tên nhân viên theo id (nếu bỏ trống thì `sold_by_name` là null)
     */
    public function packageArray(CustomerPackage $p, ?CarbonInterface $now = null, array $staffNames = []): array
    {
        $now ??= now();
        $status = $p->status($now);
        $active = $status === CustomerPackage::ACTIVE;
        $today = $now->copy()->startOfDay();

        return [
            'id' => $p->id,
            'code' => $p->code,
            'type' => $p->type,
            'name' => $p->name,
            'status' => $status,
            'status_label' => CustomerPackage::STATUS_LABELS[$status],
            'list_price' => $p->list_price,
            'discount_amount' => $p->discount_amount,
            'price' => $p->price,
            'paid_amount' => $p->paid_amount,
            'debt_amount' => $p->debt_amount,
            'payment_method' => $p->payment_method,
            'purchased_at' => $p->purchased_at?->toIso8601String(),
            'validity_days' => $p->validity_days,
            'validity_months' => $p->validity_months,
            'validity_label' => Validity::label($p->validity_days, $p->validity_months),
            'expires_at' => $p->expires_at?->toIso8601String(),
            'expires_on' => $p->expires_at?->toDateString(),
            'days_left' => $active && $p->expires_at ? max(0, (int) $today->diffInDays($p->expires_at->copy()->startOfDay(), false)) : null,
            'warranty_days' => $p->warranty_days,
            'warranty_months' => $p->warranty_months,
            'warranty_label' => Validity::label($p->warranty_days, $p->warranty_months),
            'warranty_until' => $p->warranty_until?->toIso8601String(),
            'warranty_left_days' => $status === CustomerPackage::WARRANTY ? max(0, (int) $today->diffInDays($p->warranty_until->copy()->startOfDay(), false)) : null,
            'completed_at' => $p->completed_at?->toIso8601String(),
            'sale_commission' => $p->sale_commission,
            'note' => $p->note,
            'sold_by' => $p->sold_by,
            'sold_by_name' => $staffNames[$p->sold_by] ?? null,
            'sale_id' => $p->sale_id,
            'can_use' => $active,
            'can_warranty' => $status === CustomerPackage::WARRANTY,
            'cancelled_at' => $p->cancelled_at?->toIso8601String(),
            'refund_amount' => $p->refund_amount,
            'cancel_reason' => $p->cancel_reason,
            'items' => $p->items->map(fn (CustomerPackageItem $i) => [
                'id' => $i->id,
                'service_id' => $i->service_id,
                'service_name' => $i->service_name,
                'total_qty' => $i->total_qty,
                'used_qty' => $i->used_qty,
                'remaining' => $i->remaining(),
                'unlimited' => $i->total_qty === null,
                'can_use' => $active && ($i->remaining() === null || $i->remaining() > 0),
                'can_grant' => $i->total_qty !== null,
            ])->values()->all(),
        ];
    }

    /**
     * Lịch sử dùng của một gói, mới nhất trước, kèm cờ `can_undo` theo người đang xem.
     *
     * @return list<array>
     */
    public function history(int $packageId, int $actorId, bool $canAdjust, int $limit = 100): array
    {
        $limit = max(1, $limit);
        $uses = CustomerPackageUse::where('customer_package_id', $packageId)->orderByDesc('id')->limit($limit)->get();
        $adjustments = CustomerPackageAdjustment::where('customer_package_id', $packageId)->orderByDesc('id')->limit($limit)->get();
        $reversed = CustomerPackageUse::where('customer_package_id', $packageId)->whereNotNull('reverses_id')->pluck('reverses_id')->all();
        $itemNames = CustomerPackageItem::where('customer_package_id', $packageId)->pluck('service_name', 'id')->all();
        $names = StaffDirectory::names(
            $uses->pluck('staff_id')->merge($uses->pluck('recorded_by'))->merge($adjustments->pluck('created_by'))->all()
        );
        $undoable = [CustomerPackageUse::TYPE_USE, CustomerPackageUse::TYPE_WARRANTY];

        $rows = $uses->map(fn (CustomerPackageUse $u) => [
            'key' => 'u'.$u->id,
            'id' => $u->id,
            'type' => $u->type,
            'quantity' => $u->quantity,
            'unit' => null,
            'amount' => null,
            'service_name' => $itemNames[$u->customer_package_item_id] ?? null,
            'staff' => $names[$u->staff_id] ?? null,
            'recorded_by' => $names[$u->recorded_by] ?? null,
            'used_at' => $u->used_at?->toIso8601String(),
            'commission' => $u->commission,
            'note' => $u->note,
            'reversed' => in_array($u->type, $undoable, true) && in_array($u->id, $reversed, true),
            'can_undo' => in_array($u->type, $undoable, true) && ! in_array($u->id, $reversed, true) && $this->canUndo($u, $actorId, $canAdjust),
        ])->concat($adjustments->map(fn (CustomerPackageAdjustment $a) => [
            'key' => 'a'.$a->id,
            'id' => $a->id,
            'type' => $a->type, // extend | grant | cancel
            'quantity' => $a->quantity,
            // Gia hạn: số tháng hoặc số ngày (dữ liệu cũ không có đơn vị là ngày)
            'unit' => $a->type === CustomerPackageAdjustment::EXTEND ? ($a->unit ?: Validity::DAY) : null,
            'amount' => $a->amount,
            'service_name' => $itemNames[$a->customer_package_item_id] ?? null,
            'staff' => null,
            'recorded_by' => $names[$a->created_by] ?? null,
            'used_at' => $a->created_at?->toIso8601String(),
            'commission' => 0,
            'note' => $a->reason,
            'reversed' => false,
            'can_undo' => false,
        ]));

        return $rows->sortByDesc('used_at')->values()->take($limit)->all();
    }

    /**
     * Dùng một lượt bảo hành: chỉ khi gói đã dùng hết và còn hạn bảo hành. Chỉ ghi lịch sử, không trừ buổi, không hoa hồng.
     */
    public function useWarranty(int $packageId, int $itemId, int $staffId, ?int $recordedBy = null, ?string $note = null, ?string $idempotencyKey = null): CustomerPackageUse
    {
        $key = $idempotencyKey ?: null;

        try {
            return DB::transaction(function () use ($packageId, $itemId, $staffId, $recordedBy, $note, $key) {
                if ($key && ($existing = CustomerPackageUse::where('idempotency_key', $key)->first())) {
                    return $existing;
                }
                if (! $staffId || ! StaffDirectory::exists($staffId)) {
                    throw ValidationException::withMessages(['staff_id' => 'Vui lòng chọn nhân viên thực hiện.']);
                }
                $package = CustomerPackage::whereKey($packageId)->lockForUpdate()->first();
                if (! $package) {
                    throw ValidationException::withMessages(['item_id' => 'Không tìm thấy gói.']);
                }
                $item = $package->items()->whereKey($itemId)->first();
                if (! $item) {
                    throw ValidationException::withMessages(['item_id' => 'Dịch vụ này không có trong gói.']);
                }
                if ($package->status() !== CustomerPackage::WARRANTY) {
                    throw ValidationException::withMessages(['item_id' => 'Gói không còn trong thời gian bảo hành.']);
                }

                return CustomerPackageUse::create([
                    'customer_package_id' => $package->id,
                    'customer_package_item_id' => $item->id,
                    'type' => CustomerPackageUse::TYPE_WARRANTY,
                    'quantity' => 1,
                    'staff_id' => $staffId,
                    'recorded_by' => $recordedBy,
                    'used_at' => now(),
                    'commission' => 0,
                    'note' => ($note ?? null) ?: null,
                    'idempotency_key' => $key,
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($key && ($existing = CustomerPackageUse::where('idempotency_key', $key)->first())) {
                return $existing;
            }
            throw $e;
        }
    }

    /**
     * Gia hạn: cộng thêm `$quantity` tháng hoặc ngày (`$unit`, xem Core\Support\Validity) vào hạn dùng, tính từ hạn cũ,
     * hoặc từ hôm nay nếu đã quá hạn. Gói quá hạn được dùng lại. Chỉ gói có hạn, chưa dùng hết, chưa hủy. Luôn có lý do.
     * Quyền do nơi gọi kiểm tra.
     */
    public function extend(int $packageId, int $quantity, string $reason, int $actorId, string $unit = Validity::DAY): CustomerPackage
    {
        $reason = $this->requireReason($reason);
        if (! in_array($unit, Validity::UNITS, true)) {
            throw ValidationException::withMessages(['unit' => 'Đơn vị gia hạn không hợp lệ.']);
        }
        $max = Validity::MAX[$unit];
        if ($quantity < 1 || $quantity > $max) {
            throw ValidationException::withMessages(['quantity' => 'Số '.Validity::unitLabel($unit)." gia hạn phải từ 1 đến {$max}."]);
        }

        return DB::transaction(function () use ($packageId, $quantity, $unit, $reason, $actorId) {
            $package = $this->lockOpen($packageId, 'quantity');
            if (! $package->expires_at) {
                throw ValidationException::withMessages(['quantity' => 'Gói này không có hạn sử dụng nên không cần gia hạn.']);
            }
            $base = $package->expires_at->gt(now()) ? $package->expires_at : now();
            $package->forceFill(['expires_at' => Validity::add($base, $quantity, $unit)])->save();
            PackageAlerts::forget();

            CustomerPackageAdjustment::create([
                'customer_package_id' => $package->id, 'type' => CustomerPackageAdjustment::EXTEND,
                'quantity' => $quantity, 'unit' => $unit, 'reason' => $reason, 'created_by' => $actorId,
            ]);

            return $package->load('items');
        });
    }

    /**
     * Tặng thêm buổi cho một dịch vụ (chỉ dịch vụ có số lần). Gói đã dùng hết sẽ mở lại. Luôn có lý do.
     */
    public function grant(int $packageId, int $itemId, int $quantity, string $reason, int $actorId): CustomerPackage
    {
        $reason = $this->requireReason($reason);
        if ($quantity < 1 || $quantity > self::MAX_USE_QTY) {
            throw ValidationException::withMessages(['quantity' => 'Số buổi tặng phải từ 1 đến '.self::MAX_USE_QTY.'.']);
        }

        return DB::transaction(function () use ($packageId, $itemId, $quantity, $reason, $actorId) {
            $package = CustomerPackage::whereKey($packageId)->lockForUpdate()->first();
            if (! $package) {
                throw ValidationException::withMessages(['item_id' => 'Không tìm thấy gói.']);
            }
            if ($package->cancelled_at) {
                throw ValidationException::withMessages(['item_id' => 'Gói đã hủy.']);
            }
            $item = $package->items()->whereKey($itemId)->lockForUpdate()->first();
            if (! $item) {
                throw ValidationException::withMessages(['item_id' => 'Dịch vụ này không có trong gói.']);
            }
            if ($item->total_qty === null) {
                throw ValidationException::withMessages(['item_id' => 'Dịch vụ này không giới hạn số lần.']);
            }
            $item->forceFill(['total_qty' => $item->total_qty + $quantity])->save();
            $this->refreshCompletion($package);

            CustomerPackageAdjustment::create(['customer_package_id' => $package->id, 'type' => CustomerPackageAdjustment::GRANT, 'customer_package_item_id' => $item->id, 'quantity' => $quantity, 'reason' => $reason, 'created_by' => $actorId]);

            return $package->load('items');
        });
    }

    /**
     * Hủy gói và hoàn tiền. Số tiền hoàn do quản lý tự nhập (0 đến giá bán). Chi tiêu của khách giảm đúng giá bán.
     * Công nợ phát sinh lúc bán KHÔNG tự xóa (xử lý riêng). Hoa hồng đã chốt giữ nguyên trong gói để báo cáo xử lý.
     * Gói bán qua hóa đơn POS (`sale_id`) cũng hủy ở đây: giá bán của gói là số khách trả cho dòng gói trên hóa đơn
     * (đã cộng vào chi tiêu khách lúc thanh toán), tiền hoàn ghi ở gói và vào báo cáo theo ngày hủy; hóa đơn giữ nguyên.
     */
    public function cancel(int $packageId, float $refund, ?string $method, string $reason, int $actorId): CustomerPackage
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($packageId, $refund, $method, $reason, $actorId) {
            $package = CustomerPackage::whereKey($packageId)->lockForUpdate()->first();
            if (! $package) {
                throw ValidationException::withMessages(['refund_amount' => 'Không tìm thấy gói.']);
            }
            if ($package->cancelled_at) {
                throw ValidationException::withMessages(['refund_amount' => 'Gói này đã hủy rồi.']);
            }
            $decimals = (int) (Setting::finance()['decimals'] ?? 0);
            $refund = round($refund, $decimals);
            if ($refund < 0 || $refund > $package->price) {
                throw ValidationException::withMessages(['refund_amount' => 'Số tiền hoàn phải từ 0 đến giá bán của gói.']);
            }
            if ($refund > 0 && ! in_array($method, PaymentMethods::keys(), true)) {
                throw ValidationException::withMessages(['refund_method' => 'Vui lòng chọn phương thức hoàn tiền.']);
            }

            $package->forceFill([
                'cancelled_at' => now(),
                'refund_amount' => $refund,
                'refund_method' => $refund > 0 ? $method : null,
                'cancel_reason' => $reason,
                'cancelled_by' => $actorId,
            ])->save();
            PackageAlerts::forget();

            if ($package->price > 0) {
                $this->customers->subtractSpent($package->customer_id, $package->price);
            }

            CustomerPackageAdjustment::create(['customer_package_id' => $package->id, 'type' => CustomerPackageAdjustment::CANCEL, 'amount' => $refund, 'reason' => $reason, 'created_by' => $actorId]);
            PackageNotices::cancelled($package, $actorId);

            return $package->load('items');
        });
    }

    private function requireReason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'Vui lòng nhập lý do (ít nhất 3 ký tự).']);
        }

        return mb_substr($reason, 0, 500);
    }

    /** Khóa gói còn "mở" (chưa hủy, chưa dùng hết) để gia hạn. */
    private function lockOpen(int $packageId, string $field): CustomerPackage
    {
        $package = CustomerPackage::whereKey($packageId)->lockForUpdate()->first();
        if (! $package) {
            throw ValidationException::withMessages([$field => 'Không tìm thấy gói.']);
        }
        if ($package->cancelled_at) {
            throw ValidationException::withMessages([$field => 'Gói đã hủy.']);
        }
        if ($package->completed_at) {
            throw ValidationException::withMessages([$field => 'Gói đã dùng hết, không cần gia hạn.']);
        }

        return $package;
    }

    /**
     * Cập nhật mốc "đã dùng hết" sau mỗi lượt dùng / hoàn: dùng hết khi MỌI dịch vụ đều có số lần và đã dùng đủ.
     * Lúc đó bắt đầu tính bảo hành. Hoàn lại buổi thì mở lại gói và bỏ mốc bảo hành.
     */
    private function refreshCompletion(CustomerPackage $package): void
    {
        PackageAlerts::forget();
        $items = $package->items()->get();
        $done = $items->isNotEmpty() && $items->every(fn (CustomerPackageItem $i) => $i->total_qty !== null && $i->used_qty >= $i->total_qty);

        if ($done && ! $package->completed_at) {
            $now = now();
            $package->forceFill([
                'completed_at' => $now,
                // Dùng hết 10/01, bảo hành 1 tháng: đến hết 10/02 (tháng không tràn, như hạn sử dụng)
                'warranty_until' => Validity::until($now, $package->warranty_days, $package->warranty_months),
            ])->save();
        } elseif (! $done && $package->completed_at) {
            $package->forceFill(['completed_at' => null, 'warranty_until' => null])->save();
        }
    }
}
