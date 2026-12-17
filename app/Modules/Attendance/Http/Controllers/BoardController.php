<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Services\AttendanceReport;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Attendance\Support\ClosedDays;
use App\Modules\Attendance\Support\Geocoder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Trang "Theo ngày": ai đã vào, ai chưa, ai công tác; danh sách cần xem và yêu cầu sửa giờ cho quản lý. */
class BoardController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance, private readonly AttendanceReport $report) {}

    public function index(Request $request): Response
    {
        $today = now()->toDateString();
        $date = (string) $request->query('date');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $today || strtotime($date) === false) {
            $date = $today;
        }
        $canManage = $request->user()->can('attendance.manage');

        return Inertia::render('Attendance/Board', [
            'date' => $date,
            'today' => $today,
            'day' => $this->report->day($date, $canManage),
            'closed' => ClosedDays::label($date), // tên ngày nghỉ (Chủ nhật, Tết...) nếu cửa hàng nghỉ
            'review' => $canManage ? $this->report->needsReview() : [],
            'requests' => $canManage ? $this->report->requests(pendingOnly: true) : [],
            'canManage' => $canManage,
            'shifts' => $canManage ? $this->attendance->shifts(false)->map(fn (Shift $s) => $s->toOption())->values() : [],
            'staffOptions' => $canManage ? array_map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'mode' => $s['mode']], $this->report->staff()) : [],
            'modeLabels' => AttendanceRecord::MODE_LABELS,
            'geoCredit' => Geocoder::credit(), // ghi nguồn địa chỉ (OpenStreetMap)
        ]);
    }
}
