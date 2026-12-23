<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Portal\Services\BookingRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Trang Lịch hẹn của khách: gửi yêu cầu, xem yêu cầu đã gửi và lịch đã đặt. */
class PortalBookingController extends Controller
{
    public function __construct(private readonly BookingRequestService $bookings, private readonly AppointmentService $appointments) {}

    public function index(Request $request): Response
    {
        $id = $request->user('customer')->id;

        return Inertia::render('Portal/Bookings', [
            'requests' => $this->bookings->forCustomer($id),
            'appointments' => $this->appointments->forCustomer($id),
            // Dịch vụ còn buổi trong gói, để chọn khi gửi yêu cầu
            'packages' => array_map(fn (array $p) => [
                'id' => $p['id'], 'name' => $p['name'], 'type' => $p['type'], 'expires_on' => $p['expires_on'], 'days_left' => $p['days_left'], 'items' => $p['items'],
            ], $this->appointments->packageOptions($id)),
            'today' => now()->toDateString(),
            'maxDays' => BookingRequestService::MAX_DAYS_AHEAD,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['nullable', 'array', 'max:'.AppointmentService::MAX_ITEMS],
            'items.*.service_id' => ['required', 'integer', 'min:1'],
            'items.*.customer_package_id' => ['required', 'integer', 'min:1'],
        ], [
            'date.*' => 'Vui lòng chọn ngày mong muốn.',
            'time.*' => 'Giờ không hợp lệ (dạng 09:30).',
            'note.max' => 'Ghi chú tối đa 500 ký tự.',
            'items.max' => 'Tối đa '.AppointmentService::MAX_ITEMS.' dịch vụ.',
            'items.*.*' => 'Dịch vụ không hợp lệ.',
        ]);

        $this->bookings->submit($request->user('customer')->id, $data);

        return redirect()->route('portal.bookings')->with('success', 'Đã gửi yêu cầu. Cửa hàng sẽ xem và trả lời tại trang này.');
    }

    public function cancel(Request $request, int $booking): RedirectResponse
    {
        try {
            $this->bookings->withdraw($request->user('customer')->id, $booking);
        } catch (ValidationException $e) {
            return back()->with('error', (string) collect($e->errors())->flatten()->first());
        }

        return back()->with('success', 'Đã rút yêu cầu.');
    }
}
