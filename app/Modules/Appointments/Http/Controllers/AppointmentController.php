<?php

namespace App\Modules\Appointments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\ServiceCatalog\Services\ServiceCatalogService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Trang "Lịch hẹn": xem lịch theo ngày (mặc định hôm nay), đặt / sửa / hủy lịch, đánh dấu khách đã đến. */
class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly CustomerService $customers,
        private readonly ServiceCatalogService $catalog,
    ) {}

    public function index(Request $request): Response
    {
        $date = $this->parseDate($request->query('date')) ?? CarbonImmutable::today();

        return Inertia::render('Appointments/Index', [
            'date' => $date->toDateString(),
            'today' => CarbonImmutable::today()->toDateString(),
            'appointments' => $this->appointments->forDate($date),
            'monthCounts' => $this->appointments->monthCounts($date->year, $date->month),
            // Dịch vụ đang bán để chọn khi đặt lịch (cửa hàng nhỏ nên gửi hết một lần)
            'services' => array_map(fn (array $s) => [
                'id' => $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'category' => $s['category'],
            ], $this->catalog->search('', null, true, 1000)),
            'maxDaysAhead' => AppointmentService::MAX_DAYS_AHEAD,
        ]);
    }

    /** Số lịch từng ngày của một tháng (`?month=YYYY-MM`), để đánh dấu trên lịch tháng. */
    public function month(Request $request): JsonResponse
    {
        $month = (string) $request->query('month', '');
        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $m)) {
            return response()->json([]);
        }

        return response()->json((object) $this->appointments->monthCounts((int) $m[1], (int) $m[2]));
    }

    /** Gợi ý khách khi gõ tên, số điện thoại (kể cả 4 số cuối) hoặc mã. */
    public function searchCustomers(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if ($term === '') {
            return response()->json([]);
        }

        return response()->json($this->customers->search($term, 10)->map(fn (Customer $c) => $this->customerArray($c))->values());
    }

    /** Thêm nhanh khách (họ tên + số điện thoại) ngay trong form đặt lịch. */
    public function storeCustomer(Request $request): JsonResponse
    {
        $customer = $this->customers->quickCreate((string) $request->input('name'), (string) $request->input('phone'));

        return response()->json($this->customerArray($customer), 201);
    }

    /** Gói còn buổi và lịch sắp tới của một khách (form đặt lịch). `?except=` bỏ qua lịch đang sửa. */
    public function customerOptions(Request $request, int $customer): JsonResponse
    {
        abort_if($this->customers->find($customer) === null, 404);

        return response()->json([
            'packages' => $this->appointments->packageOptions($customer),
            'upcoming' => $this->appointments->upcomingForCustomer($customer, $request->integer('except') ?: null),
        ]);
    }

    /** Đặt lịch. Gửi `redirect=index` để chuyển tới ngày vừa hẹn trên trang Lịch hẹn; không gửi thì quay lại trang trước. */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $appointment = $this->appointments->create($data, $request->user()->id);
        $message = $this->bookedMessage($appointment);

        if ($request->input('redirect') === 'index') {
            return redirect()->route('appointments.index', ['date' => $appointment->date->toDateString()])->with('success', $message);
        }

        return back()->with('success', $message);
    }

    public function update(Request $request, Appointment $appointment): RedirectResponse
    {
        $updated = $this->appointments->update($appointment->id, $this->validated($request, false), $request->user()->id);

        return redirect()->route('appointments.index', ['date' => $updated->date->toDateString()])->with('success', 'Đã cập nhật lịch hẹn.');
    }

    public function arrive(Request $request, Appointment $appointment): RedirectResponse
    {
        try {
            $this->appointments->arrive($appointment->id, $request->user()->id);
        } catch (ValidationException $e) {
            return back()->with('error', (string) collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Đã ghi nhận khách đã đến.');
    }

    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'reason.required' => 'Vui lòng nhập lý do hủy.',
            'reason.max' => 'Lý do tối đa 500 ký tự.',
        ]);

        $this->appointments->cancel($appointment->id, $data['reason'], $request->user()->id);

        return back()->with('success', 'Đã hủy lịch hẹn.');
    }

    public function reopen(Appointment $appointment): RedirectResponse
    {
        try {
            $this->appointments->reopen($appointment->id);
        } catch (ValidationException $e) {
            return back()->with('error', (string) collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Đã đưa lịch về trạng thái chờ đến.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'customer_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:500'],
            'source' => $creating ? ['nullable', Rule::in([Appointment::SOURCE_STAFF, Appointment::SOURCE_PACKAGE_USE])] : ['prohibited'],
            'items' => ['required', 'array', 'min:1', 'max:'.AppointmentService::MAX_ITEMS],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.customer_package_id' => ['nullable', 'integer'],
        ], [
            'customer_id.required' => 'Vui lòng chọn khách hàng.',
            'customer_id.integer' => 'Khách hàng không hợp lệ.',
            'date.required' => 'Vui lòng chọn ngày hẹn.',
            'date.date_format' => 'Ngày hẹn không hợp lệ.',
            'time.date_format' => 'Giờ hẹn không hợp lệ (dạng 09:30).',
            'note.max' => 'Ghi chú tối đa 500 ký tự.',
            'source.in' => 'Nguồn lịch hẹn không hợp lệ.',
            'items.required' => 'Vui lòng chọn ít nhất một dịch vụ.',
            'items.min' => 'Vui lòng chọn ít nhất một dịch vụ.',
            'items.max' => 'Tối đa '.AppointmentService::MAX_ITEMS.' dịch vụ cho một lịch hẹn.',
            'items.*.service_id.required' => 'Dịch vụ không hợp lệ.',
            'items.*.service_id.integer' => 'Dịch vụ không hợp lệ.',
            'items.*.customer_package_id.integer' => 'Gói không hợp lệ.',
        ]);
    }

    private function bookedMessage(Appointment $a): string
    {
        $name = $this->customers->find($a->customer_id)?->name ?? 'khách';
        $when = $a->date->format('d/m/Y').($a->timeLabel() ? ' lúc '.$a->timeLabel() : '');

        return "Đã đặt lịch hẹn cho {$name} ngày {$when}.";
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->toDateString() === $value ? $date : null;
    }

    /** @return array{id: int, code: string, name: string, phone: ?string, avatar_url: ?string} */
    private function customerArray(Customer $c): array
    {
        return ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'phone' => $c->phone, 'avatar_url' => $c->avatar_url];
    }
}
