<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\Holiday;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\VietnamHolidays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Ngày nghỉ của cửa hàng: thứ đóng cửa hằng tuần, danh sách ngày lễ (điền nhanh ngày lễ Việt Nam, sửa tay được). */
class HolidayController extends Controller
{
    public function closedDays(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'closed_weekdays' => ['present', 'array'],
            'closed_weekdays.*' => ['integer', 'between:1,7'],
        ], ['closed_weekdays.*' => 'Ngày trong tuần không hợp lệ.']);

        AttendanceSettings::save(['closed_weekdays' => AttendanceSettings::weekdays($data['closed_weekdays'])]);

        return back()->with('success', 'Đã lưu ngày đóng cửa.');
    }

    public function store(Request $request): RedirectResponse
    {
        Holiday::create($this->validated($request));

        return back()->with('success', 'Đã thêm ngày nghỉ.');
    }

    public function update(Request $request, Holiday $holiday): RedirectResponse
    {
        $holiday->update($this->validated($request));

        return back()->with('success', 'Đã lưu ngày nghỉ.');
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('success', 'Đã xóa ngày nghỉ.');
    }

    /** Điền các ngày lễ Việt Nam của một năm; ngày đã có (trùng khoảng) thì bỏ qua. */
    public function fill(Request $request): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2020,2100']], ['year.*' => 'Năm không hợp lệ.'])['year'];

        $added = 0;
        foreach (VietnamHolidays::for($year) as $h) {
            $overlap = Holiday::whereDate('start_date', '<=', $h['end'])->whereDate('end_date', '>=', $h['start'])->exists();
            if (! $overlap) {
                Holiday::create(['name' => $h['name'], 'start_date' => $h['start'], 'end_date' => $h['end']]);
                $added++;
            }
        }

        return back()->with('success', $added ? "Đã thêm $added ngày lễ năm $year. Kiểm tra lại theo thông báo nghỉ lễ của Nhà nước." : "Các ngày lễ năm $year đã có đủ.");
    }

    /** @return array{name: string, start_date: string, end_date: string} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ], [
            'name.required' => 'Vui lòng nhập tên ngày nghỉ.',
            'name.max' => 'Tên tối đa 100 ký tự.',
            'start_date.*' => 'Vui lòng chọn ngày bắt đầu.',
            'end_date.after_or_equal' => 'Ngày kết thúc phải từ ngày bắt đầu trở đi.',
            'end_date.*' => 'Ngày kết thúc không hợp lệ.',
        ]);

        $end = $data['end_date'] ?? $data['start_date'];
        if ((strtotime($end) - strtotime($data['start_date'])) / 86400 > 30) {
            throw ValidationException::withMessages(['end_date' => 'Một lần nghỉ tối đa 31 ngày.']);
        }

        return ['name' => trim($data['name']), 'start_date' => $data['start_date'], 'end_date' => $end];
    }
}
