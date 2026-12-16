<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Yêu cầu sửa giờ: nhân viên gửi / hủy, quản lý duyệt / từ chối. */
class RequestController extends Controller
{
    private const TIME = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';

    public function __construct(private readonly AttendanceService $attendance) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.now()->subDays(AttendanceService::REQUEST_DAYS)->toDateString()],
            'record_id' => ['nullable', 'integer'],
            'check_in' => ['required', self::TIME],
            'check_out' => ['nullable', self::TIME],
            'shift_id' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'max:250'],
        ], [
            'date.required' => 'Vui lòng chọn ngày.',
            'date.date_format' => 'Ngày không hợp lệ.',
            'date.before_or_equal' => 'Không xin sửa cho ngày trong tương lai.',
            'date.after_or_equal' => 'Chỉ xin sửa được trong '.AttendanceService::REQUEST_DAYS.' ngày gần nhất.',
            'check_in.required' => 'Vui lòng nhập giờ vào.',
            'check_in.regex' => 'Giờ vào không hợp lệ.',
            'check_out.regex' => 'Giờ ra không hợp lệ.',
            'reason.required' => 'Vui lòng nhập lý do.',
            'reason.max' => 'Lý do tối đa 250 ký tự.',
        ]);

        $this->attendance->requestCorrection($request->user(), $data);

        return back()->with('success', 'Đã gửi yêu cầu. Quản lý duyệt xong bạn sẽ nhận được thông báo.');
    }

    public function cancel(Request $request, CorrectionRequest $correction): RedirectResponse
    {
        $this->attendance->cancelCorrection($correction, $request->user());

        return back()->with('success', 'Đã hủy yêu cầu.');
    }

    public function approve(Request $request, CorrectionRequest $correction): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:250']], ['note.max' => 'Ghi chú tối đa 250 ký tự.']);
        $this->attendance->approveCorrection($correction, $request->user(), $data['note'] ?? null);

        return back()->with('success', 'Đã duyệt yêu cầu của '.$correction->user_name.'.');
    }

    public function reject(Request $request, CorrectionRequest $correction): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:250']], [
            'note.required' => 'Vui lòng nhập lý do không duyệt.',
            'note.max' => 'Lý do tối đa 250 ký tự.',
        ]);
        $this->attendance->rejectCorrection($correction, $data['note'], $request->user());

        return back()->with('success', 'Đã từ chối yêu cầu của '.$correction->user_name.'.');
    }
}
