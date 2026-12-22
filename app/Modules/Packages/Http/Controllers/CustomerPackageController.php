<?php

namespace App\Modules\Packages\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Core\Support\Validity;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Packages\Contracts\SellsPackages;
use App\Modules\Packages\Models\CustomerPackage;
use App\Modules\Packages\Models\CustomerPackageUse;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Packages\Support\PackageAlerts;
use App\Modules\ServiceCatalog\Services\ServiceCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Trang "Gói của khách": tìm khách, xem gói đang có, bấm Dùng để trừ buổi, bán gói. */
class CustomerPackageController extends Controller
{
    public function __construct(
        private readonly PackageService $packages,
        private readonly CustomerService $customers,
        private readonly ServiceCatalogService $catalog,
    ) {}

    public function index(Request $request): Response
    {
        $customer = null;
        $packages = [];
        $debtEntries = [];

        $found = $request->integer('customer') ? $this->customers->find($request->integer('customer')) : null;
        if ($found) {
            $customer = $this->customerArray($found);
            $packages = $this->packages->forCustomer($found->id);
            $debtEntries = $this->customers->debtEntries($found->id, 20);
        }

        $user = $request->user();

        return Inertia::render('Packages/Index', [
            'customer' => $customer,
            'packages' => $packages,
            'debtEntries' => $debtEntries,
            'staff' => StaffDirectory::options(),
            'paymentMethods' => PaymentMethods::options(),
            // Mẫu gói để bán: chỉ gửi cho người có quyền bán
            'templates' => $user->can('customer_packages.sell') ? $this->templates() : [],
            'undoWindow' => PackageService::UNDO_WINDOW_MINUTES,
            'defaultStaffId' => $user->id,
            // Khi chưa chọn khách: gợi ý các gói sắp hết hạn / sắp hết buổi
            'attention' => $customer ? [] : PackageAlerts::list(15),
            // Ngày theo server, cho hộp thoại "Đặt lịch nhắc" sau khi trừ buổi (module Lịch hẹn)
            'today' => now()->toDateString(),
        ]);
    }

    /** Gợi ý khách khi gõ tên, số điện thoại hoặc mã. */
    public function searchCustomers(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if ($term === '') {
            return response()->json([]);
        }

        $found = $this->customers->search($term, 10);
        $counts = $this->packages->countsFor($found->pluck('id')->all());

        return response()->json($found->map(fn (Customer $c) => $this->customerArray($c) + ['packages' => $counts[$c->id]])->values());
    }

    /** Gói đang dùng của một khách, gọn, cho tab Gói trong chi tiết khách. */
    public function forCustomer(Customer $customer): JsonResponse
    {
        $current = collect($this->packages->forCustomer($customer->id))->filter(fn (array $p) => in_array($p['status'], ['active', 'warranty'], true));

        return response()->json($current->map(fn (array $p) => [
            'id' => $p['id'], 'code' => $p['code'], 'name' => $p['name'], 'type' => $p['type'], 'status' => $p['status'], 'status_label' => $p['status_label'],
            'expires_at' => $p['expires_at'], 'days_left' => $p['days_left'], 'warranty_until' => $p['warranty_until'],
            'items' => array_map(fn (array $i) => Arr::only($i, ['service_name', 'total_qty', 'used_qty', 'remaining', 'unlimited']), $p['items']),
        ])->values());
    }

    /** Bán một gói cho khách, có hóa đơn HD như bán ở POS (từ 22/12/2026). Giá, giảm giá, thu tiền, công nợ: xem SellsPackages. */
    public function store(Request $request, SellsPackages $seller): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'service_package_id' => ['required', 'integer'],
            'sold_by' => ['required', 'integer'],
            'discount_type' => ['nullable', Rule::in(['amount', 'percent'])],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'paid_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'payment_method' => ['nullable', Rule::in(PaymentMethods::keys())],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ], [
            'customer_id.required' => 'Vui lòng chọn khách hàng.',
            'service_package_id.required' => 'Vui lòng chọn combo hoặc liệu trình.',
            'sold_by.required' => 'Vui lòng chọn nhân viên bán.',
            'discount_type.in' => 'Kiểu giảm giá không hợp lệ.',
            'discount_value.numeric' => 'Giảm giá phải là số.',
            'discount_value.min' => 'Giảm giá không được âm.',
            'discount_value.max' => 'Giảm giá quá lớn.',
            'discount_value.decimal' => 'Giảm giá tối đa 2 chữ số thập phân.',
            'paid_amount.numeric' => 'Số đã thu phải là số.',
            'paid_amount.min' => 'Số đã thu không được âm.',
            'paid_amount.max' => 'Số đã thu quá lớn.',
            'paid_amount.decimal' => 'Số đã thu tối đa 2 chữ số thập phân.',
            'payment_method.in' => 'Phương thức thanh toán không hợp lệ.',
            'note.max' => 'Ghi chú tối đa 500 ký tự.',
        ]);

        if ((float) ($data['discount_value'] ?? 0) > 0 && ! $request->user()->can('customer_packages.discount')) {
            throw ValidationException::withMessages(['discount_value' => 'Bạn không có quyền giảm giá khi bán gói.']);
        }

        $sold = $seller->sell($data, $request->user()->id);

        return redirect()->route('customer_packages.index', ['customer' => (int) $data['customer_id']])
            ->with('success', "Đã bán \"{$sold['package_name']}\" ({$sold['package_code']}), hóa đơn {$sold['sale_code']}.");
    }

    /** Trừ buổi. */
    public function consume(Request $request, CustomerPackage $package): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'staff_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.PackageService::MAX_USE_QTY],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ], [
            'item_id.required' => 'Vui lòng chọn dịch vụ.',
            'staff_id.required' => 'Vui lòng chọn nhân viên thực hiện.',
            'quantity.integer' => 'Số buổi phải là số nguyên.',
            'quantity.min' => 'Số buổi tối thiểu là 1.',
            'quantity.max' => 'Số buổi tối đa là '.PackageService::MAX_USE_QTY.'.',
            'note.max' => 'Ghi chú tối đa 500 ký tự.',
        ]);

        $this->packages->consume(
            $package->id,
            (int) $data['item_id'],
            (int) $data['staff_id'],
            (int) ($data['quantity'] ?? 1),
            $request->user()->id,
            $data['note'] ?? null,
            $data['idempotency_key'] ?? null,
        );

        return back()->with('success', 'Đã trừ buổi.');
    }

    /** Hoàn một lượt dùng. Quy tắc ai được hoàn: PackageService::undo. */
    public function undo(Request $request, CustomerPackageUse $usage): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']], ['reason.max' => 'Lý do tối đa 500 ký tự.']);

        try {
            $this->packages->undo($usage->id, $request->user()->id, $request->user()->can('customer_packages.adjust'), $data['reason'] ?? null);
        } catch (ValidationException $e) {
            return back()->with('error', (string) collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Đã hoàn lại buổi.');
    }

    /** Dùng một lượt bảo hành (chỉ ghi lịch sử, không trừ buổi). */
    public function warranty(Request $request, CustomerPackage $package): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'staff_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ], [
            'item_id.required' => 'Vui lòng chọn dịch vụ.',
            'staff_id.required' => 'Vui lòng chọn nhân viên thực hiện.',
            'note.max' => 'Ghi chú tối đa 500 ký tự.',
        ]);

        $this->packages->useWarranty($package->id, (int) $data['item_id'], (int) $data['staff_id'], $request->user()->id, $data['note'] ?? null, $data['idempotency_key'] ?? null);

        return back()->with('success', 'Đã ghi lượt bảo hành.');
    }

    /** Gia hạn thêm tháng hoặc ngày (quản lý). Số tối đa theo đơn vị: PackageService::extend. */
    public function extend(Request $request, CustomerPackage $package): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'unit' => ['nullable', Rule::in(Validity::UNITS)],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'quantity.required' => 'Vui lòng nhập thời gian gia hạn.',
            'quantity.integer' => 'Thời gian gia hạn phải là số nguyên.',
            'quantity.min' => 'Thời gian gia hạn tối thiểu là 1.',
            'unit.in' => 'Đơn vị gia hạn không hợp lệ.',
            'reason.required' => 'Vui lòng nhập lý do.',
            'reason.min' => 'Lý do ít nhất 3 ký tự.',
            'reason.max' => 'Lý do tối đa 500 ký tự.',
        ]);

        $extended = $this->packages->extend($package->id, (int) $data['quantity'], $data['reason'], $request->user()->id, $data['unit'] ?? Validity::DAY);

        return back()->with('success', 'Đã gia hạn gói đến hết ngày '.$extended->expires_at->format('d/m/Y').'.');
    }

    /** Tặng thêm buổi (quản lý). */
    public function grant(Request $request, CustomerPackage $package): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.PackageService::MAX_USE_QTY],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'item_id.required' => 'Vui lòng chọn dịch vụ.',
            'quantity.required' => 'Vui lòng nhập số buổi.',
            'quantity.integer' => 'Số buổi phải là số nguyên.',
            'quantity.min' => 'Số buổi tối thiểu là 1.',
            'quantity.max' => 'Số buổi tối đa là '.PackageService::MAX_USE_QTY.'.',
            'reason.required' => 'Vui lòng nhập lý do.',
            'reason.min' => 'Lý do ít nhất 3 ký tự.',
            'reason.max' => 'Lý do tối đa 500 ký tự.',
        ]);

        $this->packages->grant($package->id, (int) $data['item_id'], (int) $data['quantity'], $data['reason'], $request->user()->id);

        return back()->with('success', 'Đã tặng thêm buổi.');
    }

    /** Hủy gói và hoàn tiền (quản lý). Số tiền hoàn tự nhập. */
    public function cancel(Request $request, CustomerPackage $package): RedirectResponse
    {
        $data = $request->validate([
            'refund_amount' => ['required', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'refund_method' => ['nullable', Rule::in(PaymentMethods::keys())],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'refund_amount.required' => 'Vui lòng nhập số tiền hoàn (nhập 0 nếu không hoàn).',
            'refund_amount.numeric' => 'Số tiền hoàn phải là số.',
            'refund_amount.min' => 'Số tiền hoàn không được âm.',
            'refund_amount.max' => 'Số tiền hoàn quá lớn.',
            'refund_amount.decimal' => 'Số tiền hoàn tối đa 2 chữ số thập phân.',
            'refund_method.in' => 'Phương thức hoàn tiền không hợp lệ.',
            'reason.required' => 'Vui lòng nhập lý do.',
            'reason.min' => 'Lý do ít nhất 3 ký tự.',
            'reason.max' => 'Lý do tối đa 500 ký tự.',
        ]);

        $this->packages->cancel($package->id, (float) $data['refund_amount'], $data['refund_method'] ?? null, $data['reason'], $request->user()->id);

        return back()->with('success', 'Đã hủy gói.');
    }

    /** Lịch sử dùng của một gói (mở khi bấm xem lịch sử). */
    public function history(Request $request, CustomerPackage $package): JsonResponse
    {
        return response()->json($this->packages->history($package->id, $request->user()->id, $request->user()->can('customer_packages.adjust')));
    }

    /** @return array<string, mixed> */
    private function customerArray(Customer $c): array
    {
        return [
            'id' => $c->id,
            'code' => $c->code,
            'name' => $c->name,
            'phone' => $c->phone,
            'avatar_url' => $c->avatar_url,
            'debt_balance' => (float) $c->debt_balance,
        ];
    }

    /** Mẫu combo / liệu trình đang bán, gọn để chọn khi bán gói. @return list<array<string, mixed>> */
    private function templates(): array
    {
        return array_map(fn (array $t) => [
            'id' => $t['id'],
            'code' => $t['code'],
            'type' => $t['type'],
            'name' => $t['name'],
            'category' => $t['category'],
            'price' => $t['price'],
            'validity_label' => $t['validity_label'],
            'warranty_label' => $t['warranty_label'],
            'retail_total' => $t['retail_total'],
            'items' => array_map(fn (array $i) => ['service_name' => $i['service_name'], 'quantity' => $i['quantity']], $t['items']),
        ], $this->catalog->searchPackages('', null, true, 300));
    }
}
