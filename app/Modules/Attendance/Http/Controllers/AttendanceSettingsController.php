<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\Holiday;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\Geocoder;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\StaffDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Cài đặt chấm công: vị trí cửa hàng, kiểu chấm, giờ trừ công, ca làm, ngày nghỉ, mã Google Maps, cài đặt riêng từng nhân viên. */
class AttendanceSettingsController extends Controller
{
    private const SOURCE_LABELS = [
        Geocoder::OSM => 'OpenStreetMap (miễn phí, không cần mã)',
        Geocoder::GOOGLE => 'Google Maps (cần mã + thẻ thanh toán)',
        Geocoder::OFF => 'Tắt (chỉ ghi khoảng cách)',
    ];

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
                    'half_after' => $o?->half_after ? substr((string) $o->half_after, 0, 5) : null,
                    'allow_away' => (bool) ($o?->allow_away ?? false),
                    'start_date' => $o?->start_date?->toDateString(),
                    'tracked' => $o?->tracked ?? true,
                ];
            }, StaffDirectory::profiles($ids)),
            // Ngày lễ từ năm ngoái trở đi (quản lý xem theo năm)
            'holidays' => Holiday::whereDate('end_date', '>=', now()->subYear()->startOfYear()->toDateString())
                ->orderBy('start_date')->get()->map(fn (Holiday $h) => $h->toOption())->values(),
            'thisYear' => (int) now()->year,
            'geocode' => [
                'source' => Geocoder::source(),
                'has_key' => Geocoder::hasKey(),
                'sources' => collect(self::SOURCE_LABELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            ],
            'storeAddress' => trim((string) (Setting::storeInfo()['address'] ?? '')),
            'modes' => collect(AttendanceRecord::MODE_LABELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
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
            'half_after' => ['nullable', self::TIME],
            'punch_from' => ['nullable', self::TIME],
            'punch_to' => ['nullable', self::TIME, 'different:punch_from'],
            'allow_view_others' => ['boolean'],
            'away_no_late' => ['boolean'],
            'notify' => ['boolean'],
            'remind_before' => ['nullable', 'integer', 'min:0', 'max:120'],
        ], [
            'lat.*' => 'Vĩ độ không hợp lệ.',
            'lng.*' => 'Kinh độ không hợp lệ.',
            'radius.*' => 'Bán kính từ 20 đến 5.000 mét.',
            'mode.*' => 'Vui lòng chọn kiểu chấm công.',
            'start_time.*' => 'Giờ vào không hợp lệ.',
            'grace_minutes.*' => 'Số phút cho phép trễ từ 0 đến 180.',
            'half_after.*' => 'Giờ trừ công không hợp lệ.',
            'punch_from.*' => 'Giờ bắt đầu cho chấm công không hợp lệ.',
            'punch_to.different' => 'Giờ kết thúc phải khác giờ bắt đầu.',
            'punch_to.*' => 'Giờ kết thúc cho chấm công không hợp lệ.',
            'remind_before.*' => 'Số phút nhắc trước từ 0 (không nhắc) đến 120.',
        ]);
        $this->guardHalf($data['half_after'] ?? null, $data['start_time']);
        $before = AttendanceSettings::get();
        $awayBefore = $before['away_no_late'];
        $awayNoLate = (bool) ($data['away_no_late'] ?? $awayBefore);

        AttendanceSettings::save([
            'lat' => isset($data['lat']) ? round((float) $data['lat'], 7) : null,
            'lng' => isset($data['lng']) ? round((float) $data['lng'], 7) : null,
            'radius' => (int) $data['radius'],
            'mode' => $data['mode'],
            'start_time' => $data['start_time'],
            'grace_minutes' => (int) $data['grace_minutes'],
            'half_after' => $data['half_after'] ?? null,
            'punch_from' => $data['punch_from'] ?? null,
            'punch_to' => $data['punch_to'] ?? null,
            'allow_view_others' => (bool) ($data['allow_view_others'] ?? false),
            'away_no_late' => $awayNoLate,
            'notify' => (bool) ($data['notify'] ?? false),
            'remind_before' => array_key_exists('remind_before', $data) ? (int) $data['remind_before'] : $before['remind_before'],
        ]);

        // Bật / tắt "Công tác không tính muộn": tính lại các lượt công tác của những tháng chưa chốt công
        if ($awayNoLate !== $awayBefore) {
            $n = $this->attendance->recalcAway();

            return back()->with('success', 'Đã lưu cài đặt chấm công.'.($n ? ' Đã tính lại đi muộn / về sớm của '.$n.' lượt công tác.' : ''));
        }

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
            'half_after' => ['nullable', self::TIME],
            'allow_away' => ['boolean'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'tracked' => ['boolean'],
        ], [
            'mode.*' => 'Kiểu chấm công không hợp lệ.',
            'start_time.*' => 'Giờ vào không hợp lệ.',
            'half_after.*' => 'Giờ trừ công không hợp lệ.',
            'start_date.*' => 'Ngày bắt đầu làm không hợp lệ.',
        ]);
        $this->guardHalf($data['half_after'] ?? null, $data['start_time'] ?? AttendanceSettings::get()['start_time']);

        StaffSetting::updateOrCreate(['user_id' => $user->id], [
            'mode' => $data['mode'] ?? null,
            'start_time' => $data['start_time'] ?? null,
            'half_after' => $data['half_after'] ?? null,
            'allow_away' => (bool) ($data['allow_away'] ?? false),
            'start_date' => $data['start_date'] ?? null,
            'tracked' => (bool) ($data['tracked'] ?? true),
        ]);

        return back()->with('success', 'Đã lưu cài đặt cho '.$user->name.'.');
    }

    /** Nguồn tra địa chỉ: OpenStreetMap (mặc định) / Google Maps / Tắt. */
    public function saveGeoSource(Request $request): RedirectResponse
    {
        $data = $request->validate(['source' => ['required', Rule::in(Geocoder::SOURCES)]], ['source.*' => 'Nguồn tra địa chỉ không hợp lệ.']);
        AttendanceSettings::save(['address_source' => $data['source']]);

        return back()->with('success', match ($data['source']) {
            Geocoder::OSM => 'Đã chọn OpenStreetMap để tra địa chỉ.',
            Geocoder::GOOGLE => Geocoder::hasKey() ? 'Đã chọn Google Maps để tra địa chỉ.' : 'Đã chọn Google Maps. Dán mã API để bắt đầu tra địa chỉ.',
            default => 'Đã tắt tra địa chỉ. Chấm ở ngoài chỉ ghi khoảng cách.',
        });
    }

    /** Lưu mã Google Maps (mã hóa, không gửi lại trình duyệt). */
    public function saveGeocode(Request $request): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:200']], ['key.*' => 'Vui lòng dán mã API của Google Maps.']);
        Geocoder::saveKey($data['key']);

        return back()->with('success', 'Đã lưu mã Google Maps.');
    }

    public function destroyGeocode(): RedirectResponse
    {
        Geocoder::saveKey(null);

        return back()->with('success', 'Đã xóa mã Google Maps.');
    }

    /** Thử tra địa chỉ một tọa độ theo nguồn đang chọn (Google: mã vừa dán hoặc mã đã lưu). Chạy trên máy chủ nên kiểm tra được mạng của hosting. */
    public function testGeocode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'source' => ['nullable', Rule::in(Geocoder::SOURCES)],
            'key' => ['nullable', 'string', 'max:200'],
        ], [
            'lat.*' => 'Cần tọa độ cửa hàng để thử. Hãy lưu vị trí cửa hàng trước.',
            'lng.*' => 'Cần tọa độ cửa hàng để thử. Hãy lưu vị trí cửa hàng trước.',
        ]);

        return response()->json(Geocoder::test(
            (float) $data['lat'],
            (float) $data['lng'],
            $data['source'] ?? null,
            ($data['key'] ?? '') !== '' ? trim($data['key']) : null,
        ));
    }

    /** Giờ trừ công phải sau giờ vào, nếu không mọi lượt chấm đều thành nửa công. */
    private function guardHalf(?string $half, string $start): void
    {
        if ($half !== null && $half <= $start) {
            throw ValidationException::withMessages(['half_after' => 'Giờ trừ công phải sau giờ vào ('.$start.').']);
        }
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
