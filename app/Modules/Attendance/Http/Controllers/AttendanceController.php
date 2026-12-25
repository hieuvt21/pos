<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Services\AttendanceLocks;
use App\Modules\Attendance\Services\AttendanceReport;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Attendance\Services\PetGame;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\Geo;
use App\Modules\Attendance\Support\Geocoder;
use App\Modules\Core\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

use function Illuminate\Support\defer;

/** Trang Chấm công của nhân viên (dùng chủ yếu trên điện thoại). */
class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AttendanceReport $report,
        private readonly PetGame $pet,
        private readonly AttendanceLocks $locks,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $settings = AttendanceSettings::get();
        $profile = $this->attendance->profile($user->id);
        $today = now()->toDateString();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) && $request->query('month') <= now()->format('Y-m')
            ? $request->query('month') : now()->format('Y-m');

        $records = $this->attendance->dayRecords($user->id, $today);
        $valid = $records->reject(fn (AttendanceRecord $r) => $r->isRejected());
        $open = $valid->filter(fn (AttendanceRecord $r) => $r->isOpen())->sortByDesc('check_in_at')->first();

        $shifts = [];
        $suggested = null;
        if ($profile['mode'] === AttendanceRecord::SHIFT) {
            $list = $this->attendance->shifts();
            $taken = $valid->pluck('shift_id')->filter()->map(fn ($id) => (int) $id)->all();
            $suggested = $this->attendance->suggestShift($list, $taken)?->id;
            $shifts = $list->map(function (Shift $s) use ($valid) {
                $rec = $valid->firstWhere('shift_id', $s->id);

                return $s->toOption() + ['record' => $rec ? $this->attendance->present($rec) : null];
            })->values()->all();
        }

        $next = match ($profile['mode']) {
            AttendanceRecord::DAILY => $valid->isEmpty() ? 'in' : 'done',
            default => $open ? 'out' : 'in',
        };

        // Người tắt "Cần chấm công": chỉ còn thẻ thú (thú tự lớn), không thẻ chấm, không lịch (quyết định #93)
        $tracked = $profile['tracked'];
        $calendar = $tracked ? $this->report->calendar($month, $user->id) : null;
        // Chốt công (quyết định #95): tháng đang xem đã chốt chưa; tháng tự chốt được lúc này (nút "Chốt công tháng M")
        $offer = $tracked ? $this->locks->offer($user->id) : null;

        // Phần "Theo ngày" cuối trang (người có quyền xem): tải sau khi trang đã hiện để chấm công không phải chờ.
        // Đổi ngày thì chỉ tải lại phần này (?date=).
        $date = (string) $request->query('date');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $today || strtotime($date) === false) {
            $date = $today;
        }
        $canBoard = $user->can('attendance.board');

        return Inertia::render('Attendance/Index', [
            'me' => [
                'id' => $user->id,
                'name' => $user->name,
                'mode' => $profile['mode'],
                'mode_label' => AttendanceRecord::MODE_LABELS[$profile['mode']],
                'start_time' => $profile['start_time'],
                'half_after' => $profile['mode'] === AttendanceRecord::DAILY ? $profile['half_after'] : null,
                'allow_away' => $profile['allow_away'], // được chấm ngoài cửa hàng (công tác)
                'tracked' => $tracked,
            ],
            'shop' => [
                'lat' => $settings['lat'],
                'lng' => $settings['lng'],
                'radius' => $settings['radius'],
                'address' => trim((string) (Setting::storeInfo()['address'] ?? '')) ?: null,
                'geocode' => Geocoder::enabled(), // đang bật tra địa chỉ: hiện địa chỉ đang đứng
                'punch_from' => $settings['punch_from'], // giờ cho phép chấm công
                'punch_to' => $settings['punch_to'],
            ],
            'today' => [
                'date' => $today,
                'records' => $records->map(fn (AttendanceRecord $r) => $this->attendance->present($r))->values(),
                'next' => $next,
                'open_id' => $open?->id,
                'open_label' => $open ? ($open->shift_name ?? 'ca').' từ '.$open->check_in_at->format('H:i') : null,
                'shifts' => $shifts,
                'suggested_shift_id' => $suggested,
            ],
            // Lịch tháng: ô từng ngày (trạng thái tính ở server như Bảng công), các lượt và yêu cầu sửa của tháng cho khung chi tiết
            'month' => $tracked ? [
                'value' => $month,
                'current' => now()->format('Y-m'),
                'summary' => $calendar['summary'],
                'days' => $calendar['days'],
                'records' => $this->report->userMonth($user->id, $month),
                'requests' => $this->report->requests($user->id, $month),
                'lock' => $this->locks->present($user->id, $month), // null = chưa từng chốt
            ] : null,
            'lockOffer' => $offer ? [
                'month' => $offer,
                'label' => AttendanceLocks::label($offer),
                'deadline' => date('d/m', strtotime(AttendanceLocks::deadline($offer))),
                'summary' => $offer === $month ? $calendar['summary'] : $this->report->calendar($offer, $user->id)['summary'],
                'pending' => $this->locks->pendingCount($user->id, $offer),
                'remind' => AttendanceLocks::overdue($offer), // đã qua ngày làm việc cuối tháng: dải vàng đầu trang, hộp nhắc sau khi chấm
            ] : null,
            'requests' => $tracked ? $this->report->requests($user->id, limit: 10) : [],
            'requestFrom' => now()->subDays(AttendanceService::REQUEST_DAYS)->toDateString(), // nhân viên chỉ xin sửa trong khoảng này
            'pet' => $this->pet->card($user, $request->boolean('sinhnhat') && $user->can('attendance.settings')), // game nuôi thú (null = tắt / không cần chấm công); ?sinhnhat=1: quản trị xem thử bóng bay
            'serverTime' => now()->toIso8601String(),
            'canBoard' => $canBoard,
            'board' => $canBoard ? Inertia::defer(fn () => $this->report->board($date, $user->can('attendance.manage'))) : null,
            'canSettings' => $user->can('attendance.settings'),
            'canManage' => $user->can('attendance.manage'), // quản lý sửa ngày của mình luôn, không cần gửi yêu cầu
        ]);
    }

    public function punch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:in,out'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'shift_id' => ['nullable', 'integer'],
            'record_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:250'],
        ], [
            'action.*' => 'Thao tác không hợp lệ.',
            'lat.*' => 'Vị trí không hợp lệ.',
            'lng.*' => 'Vị trí không hợp lệ.',
            'note.max' => 'Ghi chú tối đa 250 ký tự.',
        ]);

        $loc = [
            'lat' => isset($data['lat']) ? (float) $data['lat'] : null,
            'lng' => isset($data['lng']) ? (float) $data['lng'] : null,
            'accuracy' => isset($data['accuracy']) ? (float) $data['accuracy'] : null,
        ];

        if ($data['action'] === 'in') {
            $r = $this->attendance->checkIn($request->user(), $loc, $data['shift_id'] ?? null, $data['note'] ?? null, [
                'ip' => $request->ip(),
                'user_agent' => (string) $request->userAgent(),
            ]);
            $msg = ($r->mode === AttendanceRecord::DAILY ? 'Đã chấm công' : 'Đã vào '.($r->shift_name ?? 'ca')).' lúc '.$r->check_in_at->format('H:i')
                .' · '.$this->where($r->in_place, $r->in_distance).($r->late_minutes > 0 ? ' · trễ '.$this->minutes((int) $r->late_minutes) : '');
        } else {
            $r = $this->attendance->checkOut($request->user(), $loc, $data['record_id'] ?? null, $data['note'] ?? null);
            $minutes = (int) $r->worked_minutes;
            $msg = 'Đã ra '.($r->shift_name ?? 'ca').' lúc '.$r->check_out_at->format('H:i').' · làm '.$this->minutes($minutes)
                .($r->early_minutes > 0 ? ' · về sớm '.$this->minutes((int) $r->early_minutes) : '');
        }

        // Thú nở / lớn sau lượt chấm: báo một lần (sau khi đã trả trang)
        $userId = $request->user()->id;
        $this->locks->remindAfterPunch($userId); // chưa chốt công tháng trước: chuông nhắc mỗi ngày một lần (quyết định #96)
        defer(fn () => $this->pet->check($userId));

        return redirect()->route('attendance.index')->with('success', $msg);
    }

    /** Địa chỉ nơi đang đứng (trang Chấm công hiện dưới khoảng cách tới cửa hàng). */
    public function geocode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return response()->json(['address' => Geocoder::lookup((float) $data['lat'], (float) $data['lng'])]);
    }

    /** 812 -> "13 giờ 32 phút", 45 -> "45 phút". */
    private function minutes(int $m): string
    {
        $h = intdiv($m, 60);

        return $h ? $h.' giờ'.($m % 60 ? ' '.($m % 60).' phút' : '') : $m.' phút';
    }

    private function where(string $place, ?int $distance): string
    {
        $label = AttendanceRecord::PLACE_LABELS[$place] ?? '';

        return $place === AttendanceRecord::AWAY && $distance !== null ? $label.' (cách '.Geo::label($distance).')' : $label;
    }
}
