<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Portal\Services\BookingRequestService;
use App\Modules\ServiceCatalog\Services\ServiceCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Dịch vụ → Yêu cầu đặt lịch: nhân viên duyệt (thành lịch hẹn) hoặc từ chối yêu cầu khách gửi từ trang khách hàng. */
class BookingRequestController extends Controller
{
    public function __construct(private readonly BookingRequestService $bookings, private readonly AppointmentService $appointments) {}

    public function index(ServiceCatalogService $catalog): Response
    {
        return Inertia::render('BookingRequests/Index', [
            'pending' => $this->bookings->pending(),
            'handled' => $this->bookings->handled(),
            'services' => array_map(fn (array $s) => ['id' => $s['id'], 'name' => $s['name'], 'category' => $s['category']], $catalog->search('', null, true, 1000)),
            'today' => now()->toDateString(),
            'maxDaysAhead' => AppointmentService::MAX_DAYS_AHEAD,
        ]);
    }

    /** Gói còn buổi và lịch sắp tới của khách, cho hộp duyệt. */
    public function options(int $booking): JsonResponse
    {
        $customerId = $this->bookings->customerIdOf($booking);

        return response()->json([
            'packages' => $this->appointments->packageOptions($customerId),
            'upcoming' => $this->appointments->upcomingForCustomer($customerId),
        ]);
    }

    public function approve(Request $request, int $booking): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:'.AppointmentService::MAX_ITEMS],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.customer_package_id' => ['nullable', 'integer'],
        ], [
            'date.*' => 'Vui lòng chọn ngày hẹn.',
            'time.*' => 'Giờ hẹn không hợp lệ (dạng 09:30).',
            'note.max' => 'Ghi chú tối đa 500 ký tự.',
            'items.max' => 'Tối đa '.AppointmentService::MAX_ITEMS.' dịch vụ cho một lịch hẹn.',
            'items.*.*' => 'Dịch vụ không hợp lệ.',
            'items.*' => 'Vui lòng chọn ít nhất một dịch vụ.',
        ]);

        $appointment = $this->bookings->approve($booking, $data, $request->user()->id);
        $when = $appointment->date->format('d/m/Y').($appointment->timeLabel() ? ' lúc '.$appointment->timeLabel() : '');

        return back()->with('success', "Đã duyệt, thêm vào Lịch hẹn ngày {$when}.");
    }

    public function reject(Request $request, int $booking): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [
            'reason.required' => 'Vui lòng nhập lý do để khách biết.',
            'reason.max' => 'Lý do tối đa 500 ký tự.',
        ]);

        $this->bookings->reject($booking, $data['reason'], $request->user()->id);

        return back()->with('success', 'Đã từ chối yêu cầu.');
    }
}
