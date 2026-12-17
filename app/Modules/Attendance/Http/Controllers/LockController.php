<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Attendance\Services\AttendanceLocks;
use App\Modules\Attendance\Services\AttendanceReport;
use App\Modules\Attendance\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Chốt công (quyết định #95): nhân viên tự chốt tháng của mình trên trang Chấm công;
 * quản lý chốt / Mở chốt từng người và "Chốt tất cả" ở Bảng công.
 */
class LockController extends Controller
{
    public function __construct(
        private readonly AttendanceLocks $locks,
        private readonly AttendanceReport $report,
        private readonly AttendanceService $attendance,
    ) {}

    /** Nhân viên tự chốt: chỉ tháng đang trong khung tự chốt (ngày làm việc cuối tháng tới hết ngày 5 tháng sau). */
    public function own(Request $request): RedirectResponse
    {
        $ym = $this->month($request);
        $user = $request->user();
        if (! $this->attendance->profile($user->id)['tracked']) {
            throw ValidationException::withMessages(['month' => 'Bạn không cần chấm công nên không cần chốt công.']);
        }
        if ($this->locks->isLocked($user->id, $ym)) {
            throw ValidationException::withMessages(['month' => AttendanceLocks::label($ym).' đã chốt công rồi.']);
        }
        if ($this->locks->offer($user->id) !== $ym) {
            throw ValidationException::withMessages(['month' => 'Chỉ tự chốt được từ ngày làm việc cuối cùng của tháng tới hết ngày '.AttendanceLocks::LAST_DAY.' tháng sau.']);
        }
        $this->locks->lock($user->id, $ym, $user);

        return back()->with('success', 'Đã chốt công '.mb_strtolower(AttendanceLocks::label($ym)).'.');
    }

    /** Quản lý chốt (hoặc chốt lại sau khi đã mở) công một người. */
    public function store(Request $request, User $user): RedirectResponse
    {
        $ym = $this->closable($request);
        $this->locks->lock($user->id, $ym, $request->user());

        return back()->with('success', 'Đã chốt công '.mb_strtolower(AttendanceLocks::label($ym)).' của '.$user->name.'.');
    }

    /** Mở chốt: cho sửa lại; app không tự chốt lại người này. */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $ym = $this->month($request);
        $this->locks->unlock($user->id, $ym, $request->user());

        return back()->with('success', 'Đã mở chốt công '.mb_strtolower(AttendanceLocks::label($ym)).' của '.$user->name.'. Sửa xong nhớ chốt lại.');
    }

    /** Chốt tất cả người đang Cần chấm công của tháng đang xem; báo ai bị bỏ qua và vì sao. */
    public function all(Request $request): RedirectResponse
    {
        $ym = $this->closable($request);
        $r = $this->locks->lockAll($ym, $request->user(), $this->report->staff());
        $msg = $r['locked'] ? 'Đã chốt công '.mb_strtolower(AttendanceLocks::label($ym)).' cho '.$r['locked'].' người.' : 'Không có ai cần chốt thêm.';
        if ($r['skipped']) {
            $msg .= ' Chưa chốt: '.implode(', ', $r['skipped']).'.';
        }

        return back()->with($r['skipped'] ? 'error' : 'success', $msg); // còn người chưa chốt: báo đỏ, hiện lâu hơn
    }

    private function month(Request $request): string
    {
        $data = $request->validate(['month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']], ['month.*' => 'Tháng không hợp lệ.']);

        return $data['month'];
    }

    /** Tháng chốt được: từ ngày làm việc cuối cùng của tháng trở đi. */
    private function closable(Request $request): string
    {
        $ym = $this->month($request);
        if (! AttendanceLocks::canClose($ym)) {
            throw ValidationException::withMessages(['month' => 'Chỉ chốt được từ ngày làm việc cuối cùng của tháng ('.date('d/m', strtotime(AttendanceLocks::lastWorkday($ym))).').']);
        }

        return $ym;
    }
}
