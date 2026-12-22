<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Services\AttendanceLocks;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\ClosedDays;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Chấm công mẫu cho 5 nhân viên mẫu (phần của DemoData): đi làm đúng giờ, đi muộn, vắng, công tác (có địa chỉ),
 * một lượt bấm nhầm bị từ chối, một lượt công tác cần xem lại, yêu cầu sửa giờ chờ duyệt / đã duyệt / không duyệt,
 * chốt công tháng trước cho 3 người. Theo cài đặt chấm công hiện tại (kiểu chấm, giờ vào, ngày nghỉ).
 *
 * Lượt tạo bằng `AttendanceService::addManual` (tính công, trễ như thật) rồi ghi lại như nhân viên tự chấm.
 */
final class DemoAttendance
{
    /** Nơi công tác mẫu (địa chỉ như lúc tra được từ GPS). */
    private const AWAY = [
        '12 Phố Huế, Phường Hai Bà Trưng, Thành phố Hà Nội',
        '45 Đường Láng, Phường Láng, Thành phố Hà Nội',
        '8 Đường Nguyễn Văn Cừ, Phường Bồ Đề, Thành phố Hà Nội',
        '102 Đường Hùng Vương, Phường Việt Trì, Tỉnh Phú Thọ',
    ];

    private const NOTE = 'Dữ liệu mẫu';

    public function __construct(private readonly AttendanceService $service, private readonly AttendanceLocks $locks) {}

    /**
     * @param  array<string, User>  $staff  khóa: quanly, thungan1, thungan2, kho, ktv
     * @return int số lượt chấm đã tạo
     */
    public function build(array $staff, CarbonImmutable $start): int
    {
        $settings = AttendanceSettings::get();
        $shift = null;
        if ($settings['mode'] === AttendanceRecord::SHIFT) {
            $shift = $this->service->shifts()->first();
            if (! $shift) {
                return 0; // chấm theo ca mà chưa khai ca nào: bỏ qua phần chấm công
            }
        }
        // Bắt đầu làm từ ngày đầu của dữ liệu (trước đó không tính vắng); quản lý và nhân viên kho được đi công tác
        // (chấm ngoài cửa hàng không cần xem lại)
        foreach ($staff as $key => $user) {
            StaffSetting::updateOrCreate(['user_id' => $user->id], ['start_date' => $start->toDateString(), 'allow_away' => in_array($key, ['quanly', 'kho'], true)]);
        }
        $manager = $staff['quanly'];
        $profiles = array_map(fn (User $u) => $this->service->profile($u->id), $staff);

        $now = CarbonImmutable::now();
        $closed = ClosedDays::between($start, $now);
        $made = []; // [khóa nhân viên][ngày] => lượt
        $count = 0;
        for ($day = $start; $day->lte($now); $day = $day->addDay()) {
            $date = $day->toDateString();
            if (isset($closed[$date])) {
                continue;
            }
            foreach ($staff as $key => $user) {
                $profile = $profiles[$key];
                if (! $profile['tracked'] || mt_rand(1, 100) <= 4) {
                    continue; // vắng
                }
                [$h, $m] = array_map('intval', explode(':', $shift ? $shift->startLabel() : $profile['start_time']));
                $expected = $day->setTime($h, $m);
                $in = mt_rand(1, 100) <= 12
                    ? $expected->addMinutes(mt_rand($settings['grace_minutes'] + 3, 45)) // đi muộn
                    : $expected->subMinutes(mt_rand(0, 15));
                if ($in->greaterThan($now->subMinutes(5))) {
                    continue; // hôm nay chưa tới giờ
                }
                $out = match ($profile['mode']) {
                    AttendanceRecord::DAILY => null,
                    AttendanceRecord::SHIFT => $day->setTimeFromTimeString($shift->endLabel()),
                    default => $in->addMinutes(mt_rand(470, 540)),
                };
                if ($out && $out->greaterThan($now)) {
                    $out = null; // đang làm
                }
                $away = ($key === 'kho' && mt_rand(1, 100) <= 15) || ($key === 'quanly' && mt_rand(1, 100) <= 8);

                try {
                    $record = $this->service->addManual([
                        'user_id' => $user->id, 'date' => $date, 'check_in' => $in->format('H:i'), 'check_out' => $out?->format('H:i'),
                        'shift_id' => $shift?->id, 'place' => $away ? AttendanceRecord::AWAY : AttendanceRecord::OFFICE,
                    ], self::NOTE, $manager);
                } catch (ValidationException) {
                    continue;
                }
                $this->asSelf($record, $user, $away);
                $made[$key][$date] = $record;
                $count++;
            }
        }

        $this->extras($staff, $made, $manager, $now);
        $this->lockLastMonth($staff, $start, $manager, $now);

        return $count;
    }

    /** Ghi lượt như nhân viên tự bấm (không chấm vàng, không lịch sử sửa). */
    private function asSelf(AttendanceRecord $record, User $user, bool $away): void
    {
        $address = $away ? self::AWAY[array_rand(self::AWAY)] : null;
        $distance = fn () => $away ? mt_rand(2500, 15000) : mt_rand(5, 60);
        $record->forceFill([
            'source' => 'self', 'created_by' => $user->id, 'history' => null,
            'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null,
            'in_distance' => $distance(), 'in_address' => $address,
            'out_distance' => $record->check_out_at ? $distance() : null, 'out_address' => $record->check_out_at ? $address : null,
        ])->save();
    }

    /**
     * Vài tình huống để thử phần quản lý: bấm nhầm, công tác cần xem, yêu cầu sửa giờ.
     *
     * @param  array<string, User>  $staff
     * @param  array<string, array<string, AttendanceRecord>>  $made
     */
    private function extras(array $staff, array $made, User $manager, CarbonImmutable $now): void
    {
        $today = $now->toDateString();
        // Lượt gần nhất (trừ hôm nay) cách hôm nay từ $from đến $to ngày
        $pick = function (string $key, int $from, int $to) use ($made, $now, $today): ?AttendanceRecord {
            foreach ($made[$key] ?? [] as $date => $record) {
                $ago = (int) CarbonImmutable::parse($date)->diffInDays($now->startOfDay());
                if ($date !== $today && $ago >= $from && $ago <= $to) {
                    $found = $record;
                }
            }

            return $found ?? null;
        };
        $try = function (callable $work): void {
            try {
                $work();
            } catch (ValidationException) {
                // tình huống mẫu không tạo được (vd. ít ngày dữ liệu): bỏ qua
            }
        };

        // Thu ngân 2 chấm ngoài cửa hàng mà chưa được cấp quyền công tác: hiện ở "Cần xem"
        if ($r = $pick('thungan2', 2, 6)) {
            $r->forceFill(['place' => AttendanceRecord::AWAY, 'in_place' => AttendanceRecord::AWAY, 'in_distance' => 3200, 'in_address' => self::AWAY[0]])->save();
        }
        // Thu ngân 1 bấm nhầm: quản lý từ chối
        if ($r = $pick('thungan1', 3, 9)) {
            $try(fn () => $this->service->reject($r, 'Bấm nhầm, hôm đó nghỉ', $manager));
        }
        // Yêu cầu sửa giờ: chờ duyệt (kỹ thuật viên), đã duyệt (thu ngân 2), không duyệt (kho)
        if ($r = $pick('ktv', 1, 6)) {
            $try(fn () => $this->service->requestCorrection($staff['ktv'], [
                'date' => $r->work_date->toDateString(), 'record_id' => $r->id, 'check_in' => $this->earlier($r), 'check_out' => $r->check_out_at?->format('H:i'),
                'shift_id' => $r->shift_id, 'reason' => 'Quên điện thoại ở nhà nên chấm muộn',
            ]));
        }
        if ($r = $pick('thungan2', 8, 20)) {
            $try(function () use ($r, $staff, $manager) {
                $request = $this->service->requestCorrection($staff['thungan2'], [
                    'date' => $r->work_date->toDateString(), 'record_id' => $r->id, 'check_in' => $this->earlier($r), 'check_out' => $r->check_out_at?->format('H:i'),
                    'shift_id' => $r->shift_id, 'reason' => 'Mạng chập chờn, bấm mãi không được',
                ]);
                $this->service->approveCorrection($request, $manager, 'Đã xem camera');
            });
        }
        if ($r = $pick('kho', 8, 20)) {
            $try(function () use ($r, $staff, $manager) {
                $request = $this->service->requestCorrection($staff['kho'], [
                    'date' => $r->work_date->toDateString(), 'record_id' => $r->id, 'check_in' => $this->earlier($r), 'check_out' => $r->check_out_at?->format('H:i'),
                    'shift_id' => $r->shift_id, 'reason' => 'Đi lấy hàng sớm, quên chấm',
                ]);
                $this->service->rejectCorrection($request, 'Không có ai xác nhận', $manager);
            });
        }
    }

    /** Giờ vào sớm hơn giờ đã chấm (để yêu cầu khác giờ cũ). */
    private function earlier(AttendanceRecord $r): string
    {
        return $r->check_in_at->copy()->subMinutes(20)->format('H:i');
    }

    /** Chốt công tháng trước cho 3 người (2 người còn lại để thử nút Chốt). @param array<string, User> $staff */
    private function lockLastMonth(array $staff, CarbonImmutable $start, User $manager, CarbonImmutable $now): void
    {
        $ym = $now->subMonthNoOverflow()->format('Y-m');
        if ($start->toDateString() > AttendanceLocks::lastWorkday($ym) || ! AttendanceLocks::canClose($ym)) {
            return; // dữ liệu không có tháng trước
        }
        foreach (['quanly', 'thungan1', 'kho'] as $key) {
            try {
                $this->locks->lock($staff[$key]->id, $ym, $manager);
            } catch (ValidationException) {
                continue; // còn yêu cầu chờ duyệt trong tháng
            }
        }
    }
}
