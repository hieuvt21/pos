<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Quản lý xử lý lượt chấm công: thêm công, sửa giờ, xác nhận, đổi phân loại, từ chối, bỏ từ chối. */
class RecordController extends Controller
{
    private const TIME = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';

    public function __construct(private readonly AttendanceService $attendance) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'check_in' => ['required', self::TIME],
            'check_out' => ['nullable', self::TIME],
            'shift_id' => ['nullable', 'integer'],
            'place' => ['required', 'in:office,away'],
            'reason' => ['required', 'string', 'max:250'],
        ], $this->messages());

        $record = $this->attendance->addManual($data, $data['reason'], $request->user());

        return back()->with('success', 'Đã thêm công cho '.$record->user_name.' ngày '.$record->work_date->format('d/m').'.');
    }

    public function update(Request $request, AttendanceRecord $record): RedirectResponse
    {
        $data = $request->validate([
            'check_in' => ['required', self::TIME],
            'check_out' => ['nullable', self::TIME],
            'shift_id' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'max:250'],
        ], $this->messages());

        $this->attendance->updateTimes($record, $data, $data['reason'], $request->user());

        return back()->with('success', 'Đã sửa giờ công của '.$record->user_name.'.');
    }

    public function review(Request $request, AttendanceRecord $record): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:confirm,office,away,reject,restore'],
            'note' => ['nullable', 'string', 'max:250', 'required_if:action,reject', 'required_if:action,office', 'required_if:action,away'],
        ], [
            'action.*' => 'Thao tác không hợp lệ.',
            'note.required_if' => 'Vui lòng nhập lý do.',
            'note.max' => 'Lý do tối đa 250 ký tự.',
        ]);

        $actor = $request->user();
        $msg = match ($data['action']) {
            'confirm' => [$this->attendance->confirm($record, $actor, $data['note'] ?? null), 'Đã xác nhận.'][1],
            'office' => [$this->attendance->setPlace($record, AttendanceRecord::OFFICE, $data['note'], $actor), 'Đã chuyển thành tại cửa hàng.'][1],
            'away' => [$this->attendance->setPlace($record, AttendanceRecord::AWAY, $data['note'], $actor), 'Đã chuyển thành công tác.'][1],
            'reject' => [$this->attendance->reject($record, $data['note'], $actor), 'Đã từ chối lượt chấm công.'][1],
            'restore' => [$this->attendance->restore($record, $actor), 'Đã bỏ từ chối.'][1],
        };

        return back()->with('success', $msg);
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'user_id.*' => 'Vui lòng chọn nhân viên.',
            'date.required' => 'Vui lòng chọn ngày.',
            'date.date_format' => 'Ngày không hợp lệ.',
            'date.before_or_equal' => 'Không thêm công cho ngày trong tương lai.',
            'check_in.required' => 'Vui lòng nhập giờ vào.',
            'check_in.regex' => 'Giờ vào không hợp lệ.',
            'check_out.regex' => 'Giờ ra không hợp lệ.',
            'place.*' => 'Vui lòng chọn nơi làm việc.',
            'reason.required' => 'Vui lòng nhập lý do.',
            'reason.max' => 'Lý do tối đa 250 ký tự.',
        ];
    }
}
