<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Core\Support\InstallableApps;
use App\Modules\Core\Support\StaffDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Cài đặt chấm công: vị trí cửa hàng, kiểu chấm, ca làm, cài đặt riêng từng nhân viên. */
class AttendanceSettingsController extends Controller
{
    private const TIME = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';

    public function __construct(private readonly AttendanceService $attendance) {}

    public function edit(): Response
    {
        $own = StaffSetting::all()->keyBy('user_id');
        $ids = [...StaffDirectory::idsCan('attendance.checkin'), ...$own->keys()->all()];

        return Inertia::render('Attendance/Settings', [
            'settings' => AttendanceSettings::get(),
            'shifts' => $this->attendance->shifts(false)->map(fn (Shift $s) => $s->toOption())->values(),
            'staff' => array_map(function (array $p) use ($own) {
                $o = $own->get($p['id']);

                return $p + [
                    'mode' => $o?->mode,
                    'start_time' => $o?->start_time ? substr((string) $o->start_time, 0, 5) : null,
                    'tracked' => $o?->tracked ?? true,
                ];
            }, StaffDirectory::profiles($ids)),
            'modes' => collect(AttendanceRecord::MODE_LABELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'app' => app(InstallableApps::class)->settings('attendance'), // app Chấm công cài riêng lên màn hình chính
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'radius' => ['required', 'integer', 'min:20', 'max:5000'],
            'mode' => ['required', Rule::in(AttendanceRecord::MODES)],
            'start_time' => ['required', self::TIME],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'allow_view_others' => ['boolean'],
            'notify' => ['boolean'],
        ], [
            'lat.*' => 'Vĩ độ không hợp lệ.',
            'lng.*' => 'Kinh độ không hợp lệ.',
            'radius.*' => 'Bán kính từ 20 đến 5.000 mét.',
            'mode.*' => 'Vui lòng chọn kiểu chấm công.',
            'start_time.*' => 'Giờ vào không hợp lệ.',
            'grace_minutes.*' => 'Số phút cho phép trễ từ 0 đến 180.',
        ]);

        AttendanceSettings::save([
            'lat' => isset($data['lat']) ? round((float) $data['lat'], 7) : null,
            'lng' => isset($data['lng']) ? round((float) $data['lng'], 7) : null,
            'radius' => (int) $data['radius'],
            'mode' => $data['mode'],
            'start_time' => $data['start_time'],
            'grace_minutes' => (int) $data['grace_minutes'],
            'allow_view_others' => (bool) ($data['allow_view_others'] ?? false),
            'notify' => (bool) ($data['notify'] ?? false),
        ]);

        return back()->with('success', 'Đã lưu cài đặt chấm công.');
    }

    public function storeShift(Request $request): RedirectResponse
    {
        Shift::create($this->validateShift($request) + ['position' => (int) Shift::max('position') + 1]);

        return back()->with('success', 'Đã thêm ca.');
    }

    public function updateShift(Request $request, Shift $shift): RedirectResponse
    {
        $shift->update($this->validateShift($request, $shift));

        return back()->with('success', 'Đã lưu ca.');
    }

    /** Xóa ca: các lượt đã chấm vẫn giữ tên và giờ ca (đã chụp lại). */
    public function destroyShift(Shift $shift): RedirectResponse
    {
        $shift->delete();

        return back()->with('success', 'Đã xóa ca.');
    }

    public function updateStaff(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(AttendanceRecord::MODES)],
            'start_time' => ['nullable', self::TIME],
            'tracked' => ['boolean'],
        ], [
            'mode.*' => 'Kiểu chấm công không hợp lệ.',
            'start_time.*' => 'Giờ vào không hợp lệ.',
        ]);

        StaffSetting::updateOrCreate(['user_id' => $user->id], [
            'mode' => $data['mode'] ?? null,
            'start_time' => $data['start_time'] ?? null,
            'tracked' => (bool) ($data['tracked'] ?? true),
        ]);

        return back()->with('success', 'Đã lưu cài đặt cho '.$user->name.'.');
    }

    /** @return array{name: string, start_time: string, end_time: string, workday: float, is_active: bool} */
    private function validateShift(Request $request, ?Shift $shift = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('attendance_shifts', 'name')->ignore($shift?->id)],
            'start_time' => ['required', self::TIME],
            'end_time' => ['required', self::TIME, 'different:start_time'],
            'workday' => ['required', 'numeric', 'min:0.05', 'max:3'],
            'is_active' => ['boolean'],
        ], [
            'name.required' => 'Vui lòng nhập tên ca.',
            'name.unique' => 'Tên ca này đã có.',
            'name.max' => 'Tên ca tối đa 50 ký tự.',
            'start_time.*' => 'Giờ bắt đầu không hợp lệ.',
            'end_time.different' => 'Giờ kết thúc phải khác giờ bắt đầu.',
            'end_time.*' => 'Giờ kết thúc không hợp lệ.',
            'workday.*' => 'Số công từ 0,05 đến 3.',
        ]);

        return [
            'name' => trim($data['name']),
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'workday' => round((float) $data['workday'], 2),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
