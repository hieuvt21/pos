<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Services\AttendanceReport;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Attendance\Support\Geocoder;
use App\Modules\Core\Support\Xlsx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Bảng công tháng + xuất Excel. Người xem được của mọi người (cổng attendance.board) thấy cả cửa hàng;
 * nhân viên chỉ thấy dòng của mình và gửi yêu cầu sửa giờ ngay trên bảng.
 */
class TimesheetController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance, private readonly AttendanceReport $report) {}

    public function index(Request $request): Response
    {
        $month = $this->month($request);
        $me = $request->user();
        $canBoard = $me->can('attendance.board');
        $canManage = $me->can('attendance.manage');

        return Inertia::render('Attendance/Timesheet', [
            'month' => $month,
            'current' => now()->format('Y-m'),
            'data' => $this->report->month($month, $canBoard ? null : [$me->id]),
            'me' => ['id' => $me->id, 'mode' => $this->attendance->profile($me->id)['mode']],
            'canBoard' => $canBoard,
            'canManage' => $canManage,
            'requestFrom' => now()->subDays(AttendanceService::REQUEST_DAYS)->toDateString(), // nhân viên chỉ xin sửa trong khoảng này
            'shifts' => $this->attendance->shifts(false)->map(fn (Shift $s) => $s->toOption())->values(),
            'modeLabels' => AttendanceRecord::MODE_LABELS,
            'geoCredit' => Geocoder::credit(), // ghi nguồn địa chỉ (OpenStreetMap)
        ]);
    }

    /** Các lượt và yêu cầu sửa của một nhân viên trong tháng (khung chi tiết). */
    public function user(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        $own = $me->id === $user->id;
        abort_unless($own || $me->can('attendance.board'), 403);
        $canManage = $me->can('attendance.manage');
        $month = $this->month($request);

        return response()->json([
            'records' => $this->report->userMonth($user->id, $month, $canManage || $own),
            'requests' => $canManage || $own ? $this->report->requests($user->id, $month) : [],
            'mode' => $this->attendance->profile($user->id)['mode'],
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $month = $this->month($request);
        $data = $this->report->exportRows($month);
        $path = tempnam(sys_get_temp_dir(), 'bc').'.xlsx';
        Xlsx::write($path, $data['rows'], $data['widths'], $data['numbers'], 'Bảng công '.$month);

        return response()->download($path, 'bang-cong-'.$month.'.xlsx')->deleteFileAfterSend();
    }

    private function month(Request $request): string
    {
        $m = (string) $request->query('month');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) && $m <= now()->format('Y-m') ? $m : now()->format('Y-m');
    }
}
