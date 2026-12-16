<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Services\AttendanceReport;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Core\Support\Xlsx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Bảng công tháng + xuất Excel. */
class TimesheetController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance, private readonly AttendanceReport $report) {}

    public function index(Request $request): Response
    {
        $month = $this->month($request);
        $canManage = $request->user()->can('attendance.manage');

        return Inertia::render('Attendance/Timesheet', [
            'month' => $month,
            'current' => now()->format('Y-m'),
            'data' => $this->report->month($month),
            'canManage' => $canManage,
            'shifts' => $canManage ? $this->attendance->shifts(false)->map(fn (Shift $s) => $s->toOption())->values() : [],
            'modeLabels' => AttendanceRecord::MODE_LABELS,
        ]);
    }

    /** Các lượt của một nhân viên trong tháng (khung chi tiết). */
    public function user(Request $request, User $user): JsonResponse
    {
        return response()->json([
            'records' => $this->report->userMonth($user->id, $this->month($request), $request->user()->can('attendance.manage')),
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
