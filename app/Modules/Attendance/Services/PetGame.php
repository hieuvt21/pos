<?php

namespace App\Modules\Attendance\Services;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\PetMark;
use App\Modules\Attendance\Models\PetMonth;
use App\Modules\Attendance\Models\PetPick;
use App\Modules\Attendance\Models\PetTree;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\ClosedDays;
use App\Modules\Attendance\Support\PetCatalog;
use App\Modules\Attendance\Support\PetSettings;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\StaffDirectory;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Game nuôi thú chấm công. Mỗi tháng một quả trứng (loài của tháng), lớn lên nhờ đi làm đúng giờ,
 * mất sức khỏe khi vắng / đi muộn; hết sức khỏe thì chết, hôm sau nhận trứng mới. Hết tháng thú trưởng thành
 * và chưa chết lần nào thì được huy hiệu; nhiều tháng liền có khung tên. Lộc từ thú tháng nuôi cây may mắn cả năm (trước gọi là cây Tết, quyết định #91).
 * Mọi điểm tính khi đọc từ lượt chấm công hợp lệ (không lưu, không cron): sửa công thì thú tự tính lại.
 * Người tắt "Cần chấm công" vẫn nuôi thú: mỗi ngày tiệm mở thú tự lớn như đi làm đúng giờ, không ốm, không chết (quyết định #93).
 * Cài đặt "Nhân viên tự chọn": mỗi người chọn thú của mình một lần mỗi tháng (bảng attendance_pet_picks), chỉ đổi hình và tên,
 * điểm giữ nguyên; chưa chọn thì nuôi linh vật của tháng (quyết định #104).
 */
class PetGame
{
    /**
     * Loại ngày: đúng giờ, muộn / về sớm, nửa công / quên chấm ra, đi làm ngày nghỉ, vắng, cửa hàng nghỉ, hôm nay chưa chấm,
     * không đi làm (người chấm theo ca / theo giờ: không lớn, không trừ sức khỏe, quyết định #88),
     * tự tăng (người tắt "Cần chấm công": ngày tiệm mở tính như đúng giờ, quyết định #93).
     */
    public const KINDS = ['ontime', 'late', 'partial', 'bonus', 'absent', 'closed', 'pending', 'rest', 'auto'];

    /* ---------------------------------------------------------------- Người chơi */

    /** Có thú: có quyền chấm công (kể cả người tắt "Cần chấm công": thú tự lớn, quyết định #93). */
    public function plays(User $user): bool
    {
        return $user->can('attendance.checkin');
    }

    /** @return list<array{id: int, name: string, avatar_url: ?string}> */
    public function players(): array
    {
        return StaffDirectory::profiles(StaffDirectory::idsCan('attendance.checkin'));
    }

    /* ---------------------------------------------------------------- Loài của tháng */

    /** Loài của tháng `YYYY-MM`. Tháng này và các tháng trước: chốt lần đầu đọc (không đổi nữa). Tháng sau: dự kiến. */
    public function speciesFor(string $ym): string
    {
        $saved = PetMonth::whereKey($ym)->value('species');
        if ($saved && isset(PetCatalog::SPECIES[$saved])) {
            return $saved;
        }
        if ($ym > now()->format('Y-m')) {
            return $this->planned($ym);
        }

        return Cache::lock('attendance.pet.month', 10)->block(5, function () use ($ym) {
            $saved = PetMonth::whereKey($ym)->value('species');
            if ($saved && isset(PetCatalog::SPECIES[$saved])) {
                return $saved;
            }
            $species = $this->planned($ym);
            PetMonth::updateOrCreate(['month' => $ym], ['species' => $species]);

            return $species;
        });
    }

    /** Loài dự kiến: theo lịch admin (tháng chưa đặt thì theo thứ tự gợi ý; cả khi nhân viên tự chọn) hoặc bốc ngẫu nhiên không trùng. */
    public function planned(string $ym, ?array $s = null): string
    {
        $s ??= PetSettings::get();
        $pool = PetSettings::pool($s);
        if ($s['pick'] !== PetSettings::RANDOM) {
            return $s['schedule'][$ym] ?? $this->suggested($ym, $pool);
        }

        return $this->draw($ym, $pool);
    }

    /**
     * Thứ tự gợi ý: 1/2027 loài đầu danh sách, 2/2027 loài thứ hai... rồi quay vòng (bỏ các loài admin đã bỏ).
     * Đếm từ PetCatalog::SUGGEST_FROM để khi thêm loài vào cuối danh sách, 12 tháng đầu vẫn như cũ.
     */
    public function suggested(string $ym, array $pool): string
    {
        [$y, $m] = array_map('intval', explode('-', $ym));
        $n = count($pool);

        return $pool[(($y * 12 + $m - 1 - PetCatalog::SUGGEST_FROM) % $n + $n) % $n];
    }

    /**
     * Vòng bốc hiện tại: các loài đã dùng trong vòng (dùng hết các loài đang dùng thì sang vòng mới).
     *
     * @return array{used: list<string>, last: ?string}
     */
    public function cycle(string $beforeYm, array $pool): array
    {
        $rows = PetMonth::where('month', '<', $beforeYm)->orderBy('month')->pluck('species')->all();
        $used = [];
        foreach ($rows as $sp) {
            if (array_diff($pool, $used) === []) {
                $used = [];
            }
            $used[] = $sp;
        }
        if (array_diff($pool, $used) === []) {
            $used = [];
        }

        return ['used' => array_values(array_unique(array_intersect($used, $pool))), 'last' => $rows === [] ? null : end($rows)];
    }

    /** Bốc một loài chưa dùng trong vòng, không trùng loài tháng trước. */
    private function draw(string $ym, array $pool): string
    {
        $c = $this->cycle($ym, $pool);
        $left = array_values(array_diff($pool, $c['used'], [$c['last']]));
        if ($left === []) {
            $left = array_values(array_diff($pool, [$c['last']])) ?: $pool;
        }

        return $left[random_int(0, count($left) - 1)];
    }

    /**
     * Thú mọi người đã tự chọn trong các tháng [fromYm, toYm]. Đã chọn thì giữ cho tháng đó, kể cả khi sau này đổi cách chọn linh vật.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, string>> userId => ym => loài
     */
    private function picks(array $userIds, string $fromYm, string $toYm): array
    {
        $out = [];
        foreach (PetPick::whereIn('user_id', $userIds)->where('month', '>=', $fromYm)->where('month', '<=', $toYm)->get(['user_id', 'month', 'species']) as $p) {
            if (isset(PetCatalog::SPECIES[$p->species])) {
                $out[(int) $p->user_id][$p->month] = $p->species;
            }
        }

        return $out;
    }

    /**
     * Nút "Chọn thú tháng này" trên thẻ thú: null = không tự chọn được (cài đặt khác, hoặc tháng này đã chọn).
     *
     * @return array{options: list<array{value: string, label: string, pet: string}>}|null
     */
    private function pickOffer(int $userId, string $ym, array $s): ?array
    {
        if ($s['pick'] !== PetSettings::SELF || PetPick::where('user_id', $userId)->where('month', $ym)->exists()) {
            return null;
        }

        return ['options' => array_map(fn (string $k) => ['value' => $k, 'label' => PetCatalog::speciesName($k), 'pet' => PetCatalog::petName($k)], PetSettings::pool($s))];
    }

    /** Nhân viên chọn thú của tháng này: một lần duy nhất, chỉ khi cài đặt "Nhân viên tự chọn". */
    public function pickSpecies(User $user, string $species): void
    {
        $s = PetSettings::get();
        $ym = now()->format('Y-m');
        $fail = fn (string $msg) => throw ValidationException::withMessages(['species' => $msg]);
        if ($s['pick'] !== PetSettings::SELF) {
            $fail('Cửa hàng đang chọn linh vật chung cho cả tiệm, không tự chọn được.');
        }
        if (! in_array($species, PetSettings::pool($s), true)) {
            $fail('Loài này hiện không dùng, vui lòng chọn loài khác.');
        }
        if (($this->months([$user->id], $ym, $ym)[$user->id][$ym] ?? null) === null) {
            $fail('Bạn chưa bắt đầu nuôi thú trong tháng này.');
        }
        // Khóa duy nhất (người, tháng): bấm hai lần hoặc hai máy cùng lúc thì chỉ lần đầu được ghi
        if (PetPick::query()->insertOrIgnore(['user_id' => $user->id, 'month' => $ym, 'species' => $species, 'created_at' => now(), 'updated_at' => now()]) === 0) {
            $fail('Bạn đã chọn thú tháng này rồi, sang tháng mới chọn lại.');
        }
    }

    /* ---------------------------------------------------------------- Tính điểm */

    /**
     * Mốc lớn (điểm lớn lên) của tháng có `$workdays` ngày làm việc: [Thú con, Thú nhỡ, Trưởng thành].
     *
     * @return list<int>
     */
    public static function steps(int $workdays): array
    {
        $w = max(1, $workdays);
        $out = [];
        $prev = 0;
        foreach (PetCatalog::STAGE_DAYS as $days) {
            $prev = max($prev, max(1, (int) round($days * $w / PetCatalog::BASE_WORKDAYS)) * PetCatalog::EXP['ontime']);
            $out[] = $prev;
        }

        return $out;
    }

    /**
     * Chạy từng ngày của một tháng. Ngày theo thứ tự, từ ngày bắt đầu tới hôm nay (hoặc cuối tháng).
     * Hết sức khỏe thì thú chết; ngày hôm sau nhận trứng mới (sức khỏe 100, lớn lên 0). Ốm (dưới 40) thì ngừng lớn.
     *
     * @param  list<array{date: string, kind: string}>  $days
     * @param  array{absent: int, late: int, partial: int}  $level
     * @param  list<int>  $steps
     * @return array{hp: int, exp: int, stage: int, deaths: int, dead: bool, late_days: int, worked: int, free_used: int, log: list<array{date: string, kind: string, hp: int, exp: int, free: bool}>}
     */
    public static function simulate(array $days, array $level, int $free, array $steps): array
    {
        $hp = 100;
        $exp = 0;
        $deaths = 0;
        $deadOn = null;
        $freeLeft = $free;
        $lateDays = 0;
        $worked = 0;
        $log = [];

        foreach ($days as $d) {
            if ($deadOn !== null && $d['date'] > $deadOn) {
                [$hp, $exp, $deadOn] = [100, 0, null]; // trứng mới
            }
            $dHp = 0;
            $dExp = 0;
            $isFree = false;
            switch ($d['kind']) {
                case 'ontime':
                case 'auto': // người tắt "Cần chấm công": ngày tiệm mở tính như đúng giờ
                    [$dHp, $dExp] = [PetCatalog::HP_ONTIME, PetCatalog::EXP['ontime']];
                    break;
                case 'late':
                    [$dHp, $dExp] = [-$level['late'], PetCatalog::EXP['late']];
                    $lateDays++;
                    break;
                case 'partial':
                    [$dHp, $dExp] = [-$level['partial'], PetCatalog::EXP['partial']];
                    break;
                case 'bonus':
                    $dExp = PetCatalog::EXP['bonus'];
                    break;
                case 'absent':
                    if ($freeLeft > 0) {
                        $freeLeft--;
                        $isFree = true;
                    } else {
                        $dHp = -$level['absent'];
                    }
                    break;
            }
            if (in_array($d['kind'], ['ontime', 'late', 'partial', 'bonus', 'auto'], true)) {
                $worked++;
            }
            $hp = max(0, min(100, $hp + $dHp));
            $gain = $hp >= 40 ? $dExp : 0;
            $exp += $gain;
            if ($hp === 0) {
                $deaths++;
                $deadOn = $d['date'];
            }
            $log[] = ['date' => $d['date'], 'kind' => $d['kind'], 'hp' => $dHp, 'exp' => $gain, 'free' => $isFree];
        }

        $stage = 0;
        foreach ($steps as $i => $t) {
            if ($exp >= $t) {
                $stage = $i + 1;
            }
        }

        return [
            'hp' => $hp, 'exp' => $exp, 'stage' => $stage, 'deaths' => $deaths, 'dead' => $deadOn !== null,
            'late_days' => $lateDays, 'worked' => $worked, 'free_used' => $free - $freeLeft, 'log' => $log,
        ];
    }

    /**
     * Lộc của một tháng đã chốt (null = không tham gia tháng đó).
     * Thú chết trong tháng: 0 (hai tháng liền chết: −2). Còn lại: trưởng thành +3, chỉ tới Thú nhỡ +1,
     * cả tháng không muộn (từ Thú nhỡ trở lên) +2. Tối đa 5.
     */
    public static function monthLoc(?array $m, ?array $prev): int
    {
        if ($m === null) {
            return 0;
        }
        if ($m['deaths'] > 0) {
            return $prev !== null && $prev['deaths'] > 0 ? -2 : 0;
        }
        $base = match ($m['stage']) {
            3 => 3,
            2 => 1,
            default => 0,
        };

        return $base + ($m['stage'] >= 2 && $m['late_days'] === 0 ? 2 : 0);
    }

    /**
     * Mốc lộc của cây năm `$year` cho người bắt đầu từ tháng `$firstMonth` (vào giữa năm thì mốc rút ngắn).
     *
     * @return list<int>
     */
    public static function treeSteps(int $firstMonth): array
    {
        $months = max(1, 13 - max(1, min(12, $firstMonth)));
        $out = [];
        $prev = -1;
        foreach (PetCatalog::TREE_STEPS as $step) {
            $v = $step === 0 ? 0 : max($prev + 1, (int) round($step * $months / 12));
            $out[] = $v;
            $prev = $v;
        }

        return $out;
    }

    /* ---------------------------------------------------------------- Đọc dữ liệu */

    /**
     * Tính thú của nhiều người trong các tháng [fromYm, toYm] bằng một lần đọc lượt chấm công.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, array<string, mixed>|null>> userId => ym => tháng (null = chưa tham gia)
     */
    public function months(array $userIds, string $fromYm, string $toYm): array
    {
        $s = PetSettings::get();
        $today = now()->toDateString();
        $gameStart = PetSettings::start();
        $from = $fromYm.'-01';
        $to = Carbon::parse($toYm.'-01')->endOfMonth()->toDateString();
        $closed = ClosedDays::between(Carbon::parse($from), Carbon::parse($to));
        // Ngày bắt đầu làm + kiểu chấm hiệu lực của từng người (riêng, trống thì theo cài đặt chung) + "Cần chấm công", đọc một lần
        $starts = [];
        $flex = [];
        $auto = [];
        $staff = StaffSetting::whereIn('user_id', $userIds)->get(['user_id', 'mode', 'start_date', 'tracked'])->keyBy('user_id');
        $defaultMode = AttendanceSettings::get()['mode'];
        foreach ($userIds as $uid) {
            $own = $staff->get($uid);
            if ($own?->start_date) {
                $starts[$uid] = $own->start_date->toDateString();
            }
            $mode = $own && in_array($own->mode, AttendanceRecord::MODES, true) ? $own->mode : $defaultMode;
            $flex[$uid] = $mode !== AttendanceRecord::DAILY; // theo ca / theo giờ
            $auto[$uid] = $own !== null && $own->tracked === false; // tắt "Cần chấm công": thú tự lớn
        }

        $recs = [];
        if ($userIds !== []) {
            $rows = AttendanceRecord::query()->toBase()
                ->whereIn('user_id', $userIds)->where('status', AttendanceRecord::VALID)
                ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', min($to, $today))
                ->orderBy('check_in_at')
                ->get(['user_id', 'work_date', 'mode', 'check_in_at', 'check_out_at', 'late_minutes', 'early_minutes', 'workday']);
            foreach ($rows as $r) {
                $recs[(int) $r->user_id][substr((string) $r->work_date, 0, 10)][] = $r;
            }
        }

        $yms = [];
        for ($m = Carbon::parse($from); $m->format('Y-m') <= $toYm; $m->addMonth()) {
            $yms[] = $m->format('Y-m');
        }
        $saved = PetMonth::where('month', '>=', $fromYm)->where('month', '<=', $toYm)->pluck('species', 'month')->all();
        $species = [];
        foreach ($yms as $ym) {
            if ($ym <= now()->format('Y-m') && $ym >= substr($gameStart, 0, 7)) { // trước khi có game: không chốt loài
                $species[$ym] = isset($saved[$ym], PetCatalog::SPECIES[$saved[$ym]]) ? $saved[$ym] : $this->speciesFor($ym);
            }
        }

        $picks = $this->picks($userIds, $fromYm, $toYm); // tự chọn thì dùng thú của người đó, không thì linh vật của tháng
        $out = [];
        foreach ($userIds as $uid) {
            foreach ($yms as $ym) {
                $out[$uid][$ym] = isset($species[$ym])
                    ? $this->evaluate($ym, $picks[$uid][$ym] ?? $species[$ym], $recs[$uid] ?? [], $closed, max($gameStart, $starts[$uid] ?? ''), $s, $today, $flex[$uid], $auto[$uid])
                    : null;
            }
        }

        return $out;
    }

    /**
     * Một tháng của một người.
     *
     * @param  array<string, list<object>>  $recs  ngày => lượt hợp lệ
     * @param  array<string, mixed>  $closed  ngày cửa hàng nghỉ
     * @param  bool  $flex  chấm theo ca / theo giờ: ngày không đi làm là 'rest' (không trừ), không phải vắng
     * @param  bool  $auto  tắt "Cần chấm công": mỗi ngày tiệm mở tới hết hôm nay là 'auto' (như đúng giờ), không xét lượt chấm
     */
    private function evaluate(string $ym, string $species, array $recs, array $closed, string $startDate, array $s, string $today, bool $flex = false, bool $auto = false): ?array
    {
        $monthStart = $ym.'-01';
        $monthEnd = Carbon::parse($monthStart)->endOfMonth()->toDateString();
        $from = max($monthStart, $startDate);
        if ($from > $monthEnd || $monthStart > $today) {
            return null;
        }
        $to = min($monthEnd, $today);

        $days = [];
        $workdays = 0;
        foreach (CarbonPeriod::create($from, $monthEnd) as $d) {
            $date = $d->toDateString();
            $isClosed = isset($closed[$date]);
            if (! $isClosed) {
                $workdays++;
            }
            if ($date <= $to) {
                $days[] = ['date' => $date, 'kind' => $auto
                    ? ($isClosed ? 'closed' : 'auto')
                    : $this->kindOf($recs[$date] ?? [], $date, $isClosed, $today, $flex)];
            }
        }

        $steps = self::steps($workdays);
        $sim = self::simulate($days, PetCatalog::LEVELS[$s['level']], $s['free_absences'], $steps);
        $complete = $monthEnd < $today;
        $badge = $complete && $sim['stage'] === 3 && $sim['deaths'] === 0;

        return $sim + [
            'ym' => $ym,
            'species' => $species,
            'from' => $from,
            'workdays' => $workdays,
            'steps' => $steps,
            'complete' => $complete,
            'badge' => $badge,
            'gold' => $badge && $sim['late_days'] === 0,
            'today' => $today >= $from && $today <= $monthEnd ? ($recs[$today] ?? []) : [],
            'closed_today' => isset($closed[$today]),
            'flex' => $flex,
            'auto' => $auto,
        ];
    }

    /** Loại ngày từ các lượt hợp lệ của ngày đó. Người chấm theo ca / theo giờ (`$flex`) không có lượt thì là 'rest', không phải vắng. */
    private function kindOf(array $recs, string $date, bool $closed, string $today, bool $flex = false): string
    {
        if ($recs === []) {
            return $closed ? 'closed' : ($date >= $today ? 'pending' : ($flex ? 'rest' : 'absent'));
        }
        if ($closed) {
            return 'bonus';
        }
        $late = false;
        $partial = false;
        foreach ($recs as $r) {
            if ((int) $r->late_minutes > 0 || (int) $r->early_minutes > 0) {
                $late = true;
            }
            if ($r->mode === AttendanceRecord::DAILY && $r->workday !== null && (float) $r->workday < 1) {
                $partial = true;
            }
            if ($r->mode !== AttendanceRecord::DAILY && $r->check_out_at === null && $date < $today) {
                $partial = true; // quên chấm ra
            }
        }

        return $late ? 'late' : ($partial ? 'partial' : 'ontime');
    }

    /* ---------------------------------------------------------------- Trình bày */

    /** Tình trạng: chết / ngủ (hôm nay cửa hàng nghỉ) / khỏe / mệt / ốm. */
    private function mood(array $m): string
    {
        return match (true) {
            $m['dead'] => 'chet',
            $m['closed_today'] && ! $m['complete'] && $m['today'] === [] => 'ngu', // cửa hàng nghỉ, không ai đi làm
            $m['hp'] >= 70 => 'khoe',
            $m['hp'] >= 40 => 'met',
            default => 'om',
        };
    }

    /** Số tháng liên tiếp đạt huy hiệu, tính lùi từ tháng gần nhất đã chốt (tháng đang nuôi chưa tính). */
    private function streak(array $months): int
    {
        $n = 0;
        $current = now()->format('Y-m');
        foreach (array_reverse($months, true) as $ym => $m) {
            if ($ym >= $current) {
                continue;
            }
            if ($m === null || ! $m['badge']) {
                break;
            }
            $n++;
        }

        return $n;
    }

    /**
     * Thú tháng này của một người (dạng gửi lên giao diện).
     *
     * @param  array<string, array<string, mixed>|null>  $months  ym => tháng (đủ 13 tháng gần nhất)
     */
    private function present(array $m, array $months): array
    {
        $mood = $this->mood($m);
        $st = $m['stage'];
        $steps = $m['steps'];
        $lo = $st === 0 ? 0 : $steps[$st - 1];
        $hi = $steps[$st] ?? null;
        $grow = $hi === null ? 100 : (int) floor(max(0, $m['exp'] - $lo) * 100 / max(1, $hi - $lo));
        $next = PetCatalog::STAGES[$st + 1] ?? null;
        $frame = PetCatalog::frame($this->streak($months));

        return [
            'ym' => $m['ym'],
            'species' => $m['species'],
            'species_name' => PetCatalog::speciesName($m['species']),
            'pet_name' => PetCatalog::petName($m['species']),
            'stage' => $st,
            'stage_name' => PetCatalog::STAGES[$st],
            'mood' => $mood,
            'mood_name' => PetCatalog::MOODS[$mood],
            'hp' => $m['dead'] ? 0 : $m['hp'],
            'exp' => $m['exp'],
            'grow' => $grow,
            'grow_text' => match (true) {
                $hi === null => 'Đã trưởng thành',
                $st === 0 => $grow.'% tới lúc nở',
                $mood === 'om' => $grow.'% · đang ngừng tiến hóa',
                default => $grow.'% tới '.$next,
            },
            'deaths' => $m['deaths'],
            'frame' => $frame,
        ];
    }

    /** Câu thú "nói" trên thẻ. */
    private function say(array $m, array $p): string
    {
        $name = $p['pet_name'];
        $last = end($m['log']) ?: null;
        $today = $last && $last['date'] === now()->toDateString() ? $last : null;
        $first = $m['today'][0] ?? null;
        $at = $first ? Carbon::parse($first->check_in_at)->format('H:i') : '';

        if ($p['mood'] === 'chet') {
            return $name.' đã thành hồn vì thiếu sức khỏe. Ngày mai bạn nhận trứng mới và ấp lại từ đầu.';
        }
        if ($p['mood'] === 'ngu' && ($today['kind'] ?? '') !== 'bonus') {
            return 'Hôm nay cửa hàng nghỉ, '.$name.' ngủ. Không cộng, không trừ điểm.';
        }
        if ($m['auto'] ?? false) {
            return $p['stage'] === 3
                ? 'Bạn không cần chấm công. '.$name.' đã trưởng thành, cuối tháng nhận huy hiệu.'
                : 'Bạn không cần chấm công, '.($p['stage'] === 0 ? 'trứng' : $name).' tự lớn mỗi ngày tiệm mở.';
        }
        $who = $p['stage'] === 0 ? 'Trứng' : $name;
        $grow = ($today['exp'] ?? 0) > 0 ? '+'.$today['exp'].' tiến hóa' : 'chưa tiến hóa thêm vì đang yếu';
        $hp = $today['hp'] ?? 0;
        // Ngày nhiều lượt (theo ca / theo giờ): cộng phút trễ, phút về sớm của mọi lượt trong ngày
        $lateMin = array_sum(array_map(fn ($r) => (int) $r->late_minutes, $m['today']));
        $earlyMin = array_sum(array_map(fn ($r) => (int) $r->early_minutes, $m['today']));
        $why = $lateMin > 0 ? 'trễ '.$lateMin.' phút' : 'về sớm'.($earlyMin > 0 ? ' '.$earlyMin.' phút' : '');
        $msg = match ($today['kind'] ?? 'pending') {
            'ontime' => 'Chấm công lúc '.$at.', đúng giờ! '.$who.' được '.$grow.', +'.$hp.' sức khỏe.',
            'late' => 'Hôm nay '.$why.', '.$who.' '.$grow.' nhưng mất '.abs($hp).' sức khỏe.',
            'partial' => 'Hôm nay chỉ được nửa công, '.$who.' '.$grow.' nhưng mất '.abs($hp).' sức khỏe.',
            'bonus' => 'Đi làm cả ngày nghỉ! '.$who.' được +'.($today['exp'] ?? 0).' tiến hóa.',
            default => null,
        };
        if ($msg !== null) {
            return $p['stage'] === 3 ? $msg.' '.$name.' đã trưởng thành, giữ tới cuối tháng để nhận huy hiệu.' : $msg;
        }

        return match (true) {
            $p['mood'] === 'om' => $name.' đang ốm nên ngừng tiến hóa. Đi làm đúng giờ vài ngày để '.$name.' khỏe lại.',
            $p['mood'] === 'met' => $name.' hơi mệt. Hôm nay đến đúng giờ nhé!',
            $p['stage'] === 0 => 'Trứng đang được ấp. Đi làm đều và đúng giờ để trứng nở nhé!',
            $p['stage'] === 3 => $name.' đã trưởng thành! Giữ tới cuối tháng, không để chết là có huy hiệu.',
            default => $name.' đang chờ bạn chấm công hôm nay.',
        };
    }

    /**
     * 7 ngày gần nhất (tới hôm nay): Đ đúng giờ, M muộn / về sớm / thiếu công, V vắng, N nghỉ.
     *
     * @return list<array{date: string, label: string, mark: string, kind: string, title: string}>
     */
    private function lastDays(array $months): array
    {
        $kinds = [];
        foreach ($months as $m) {
            foreach ($m['log'] ?? [] as $d) {
                $kinds[$d['date']] = $d;
            }
        }
        $labels = [1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN'];
        $marks = [
            'ontime' => ['Đ', 'Đúng giờ'], 'bonus' => ['Đ', 'Đi làm ngày nghỉ'], 'late' => ['M', 'Đi muộn / về sớm'],
            'partial' => ['M', 'Nửa công / quên chấm ra'], 'absent' => ['V', 'Vắng'], 'closed' => ['N', 'Cửa hàng nghỉ'],
            'pending' => ['?', 'Chưa chấm công'], 'off' => ['–', 'Chưa bắt đầu'], 'rest' => ['–', 'Không đi làm (theo ca / giờ: không trừ)'],
            'auto' => ['Đ', 'Tự tăng (không cần chấm công)'],
        ];
        $out = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $date = $d->toDateString();
            $info = $kinds[$date] ?? null;
            $kind = $info['kind'] ?? 'off';
            $title = $marks[$kind][1].($info['free'] ?? false ? ' (ngày miễn, không trừ sức khỏe)' : '');
            $out[] = ['date' => $date, 'label' => $labels[$d->dayOfWeekIso], 'mark' => $marks[$kind][0], 'kind' => $kind,
                'title' => $labels[$d->dayOfWeekIso].' '.$d->format('d/m').': '.$title];
        }

        return $out;
    }

    /**
     * Cây may mắn năm nay của một người.
     *
     * @param  array<string, array<string, mixed>|null>  $months
     */
    private function tree(int $userId, array $months, array $s, ?string $pick): ?array
    {
        if (! $s['tree']) {
            return null;
        }
        $year = (int) now()->year;
        if ($year < PetCatalog::TREE_FIRST_YEAR) {
            return ['upcoming' => PetCatalog::TREE_FIRST_YEAR];
        }

        $loc = 0;
        $prev = $months[($year - 1).'-12'] ?? null;
        $first = null;
        foreach ($months as $ym => $m) {
            if ((int) substr($ym, 0, 4) !== $year) {
                continue;
            }
            if ($m !== null && $first === null) {
                $first = (int) substr($m['from'], 5, 2);
            }
            if ($m !== null && $m['complete']) {
                $loc = max(0, $loc + self::monthLoc($m, $prev));
            }
            $prev = $m;
        }
        $steps = self::treeSteps($first ?? (int) now()->month);
        $stage = 0;
        foreach ($steps as $i => $v) {
            if ($loc >= $v) {
                $stage = $i;
            }
        }
        $shared = $s['tree_mode'] === PetSettings::SHARED;
        $tree = $shared ? PetCatalog::sharedTree($year) : $pick;
        $nextAt = $steps[$stage + 1] ?? null;

        return [
            'year' => $year,
            'tree' => $tree,
            'name' => $tree ? PetCatalog::treeName($tree) : null,
            'shared' => $shared,
            'stage' => $stage,
            'stage_name' => PetCatalog::treeStage($tree ?? 'dao', $stage),
            'loc' => $loc,
            'goal' => end($steps),
            'next' => $nextAt === null ? null : ['name' => PetCatalog::treeStage($tree ?? 'dao', $stage + 1), 'at' => $nextAt],
            'next_add' => now()->copy()->addMonthNoOverflow()->startOfMonth()->format('j/n'), // ngày cộng lộc tháng này
            'can_pick' => ! $shared && $stage === 0, // chỉ đổi cây khi còn là hạt giống
        ];
    }

    /* ---------------------------------------------------------------- Trang */

    /**
     * Thẻ thú trên trang Chấm công (null = game tắt hoặc không có quyền chấm công).
     *
     * @return array<string, mixed>|null
     */
    /** `$tryBirthday`: quản trị xem thử bóng bay sinh nhật (?sinhnhat=1). */
    public function card(User $user, bool $tryBirthday = false): ?array
    {
        $s = PetSettings::get();
        if (! $s['enabled'] || ! $this->plays($user)) {
            return null;
        }
        $ym = now()->format('Y-m');
        $months = $this->months([$user->id], now()->copy()->subMonthsNoOverflow(12)->format('Y-m'), $ym)[$user->id];
        $m = $months[$ym] ?? null;
        $tree = $this->tree($user->id, $months, $s, $this->pickOf($user->id));
        if ($m === null) {
            return ['waiting' => true, 'species' => $this->speciesFor($ym), 'start' => StaffSetting::find($user->id)?->start_date?->format('d/m/Y'), 'tree' => $tree, 'trees' => PetCatalog::treeOptions()];
        }
        $p = $this->present($m, $months);
        $last = end($m['log']) ?: null;
        $todayKind = $last && $last['date'] === now()->toDateString() ? $last : null;

        return $p + [
            'month' => (int) substr($ym, 5, 2),
            'say' => $this->say($m, $p),
            'days' => $this->lastDays($months),
            'today' => $todayKind ? ['kind' => $todayKind['kind'], 'hp' => $todayKind['hp'], 'exp' => $todayKind['exp']] : null,
            'free_left' => max(0, $s['free_absences'] - $m['free_used']),
            'flex' => $m['flex'], // chấm theo ca / theo giờ: ngày không đi làm không bị trừ
            'auto' => $m['auto'], // tắt "Cần chấm công": thú tự lớn mỗi ngày tiệm mở, không ốm, không chết
            'pick' => $this->pickOffer($user->id, $ym, $s), // nhân viên tự chọn thú, tháng này chưa chọn
            'birthday' => $tryBirthday || StaffDirectory::birthdaysToday([$user->id]) !== [], // chỉ cờ, không gửi ngày sinh
            'tree' => $tree,
            'trees' => PetCatalog::treeOptions(),
        ];
    }

    /**
     * Vườn thú: thú tháng này và cây may mắn của mọi người, bộ sưu tập huy hiệu của mình. Quản trị xem thử: `$tryBirthday` bóng bay
     * sinh nhật (?sinhnhat=1), `$tryTrees` cây mẫu của mọi người, mỗi cây một giai đoạn (?cay=1, xem trước năm có cây).
     */
    public function garden(User $viewer, bool $tryBirthday = false, bool $tryTrees = false): array
    {
        $s = PetSettings::get();
        $ym = now()->format('Y-m');
        $all = $s['garden_public'] || $viewer->can('attendance.view');
        $players = $this->players();
        $treeYear = max((int) now()->year, PetCatalog::TREE_FIRST_YEAR);
        $spots = self::treeSpots(array_column($players, 'id'), $treeYear); // tính trên mọi người (cả khi chỉ xem được cây của mình)
        if (! $all) {
            $players = array_values(array_filter($players, fn ($p) => $p['id'] === $viewer->id));
        }
        $ids = array_column($players, 'id');
        $months = $this->months($ids, now()->copy()->subMonthsNoOverflow(12)->format('Y-m'), $ym);
        $picks = PetTree::where('year', now()->year)->whereIn('user_id', $ids)->pluck('tree', 'user_id')->all();

        $pets = [];
        $trees = [];
        foreach ($players as $n => $pl) {
            $mine = $months[$pl['id']] ?? [];
            $m = $mine[$ym] ?? null;
            $base = ['user_id' => $pl['id'], 'name' => $pl['name'], 'avatar_url' => $pl['avatar_url'], 'me' => $pl['id'] === $viewer->id];
            if ($m !== null) {
                $p = $this->present($m, $mine);
                $pets[] = $base + array_intersect_key($p, array_flip(['species', 'species_name', 'pet_name', 'stage', 'stage_name', 'mood', 'mood_name', 'hp', 'grow', 'grow_text', 'frame']));
            }
            $t = $tryTrees ? self::sampleTree($n, $s, $treeYear) : $this->tree($pl['id'], $mine, $s, $picks[$pl['id']] ?? null);
            if ($t && ! isset($t['upcoming'])) {
                $trees[] = $base + ['tree' => $t['tree'], 'tree_name' => $t['name'], 'stage' => $t['stage'], 'stage_name' => $t['stage_name'], 'loc' => $t['loc'], 'goal' => $t['goal'], 'spot' => $spots[$pl['id']] ?? null];
            }
        }
        usort($pets, fn ($a, $b) => [$b['me'], $b['stage'], $a['name']] <=> [$a['me'], $a['stage'], $b['name']]);
        // Tên ngắn trên đầu thú / chậu cây (tính trên những người đang hiện)
        $short = self::shortNames(array_column([...$pets, ...$trees], 'name', 'user_id'));
        $pets = array_map(fn ($p) => $p + ['short' => $short[$p['user_id']]], $pets);
        // Sinh nhật hôm nay (giờ Việt Nam): chỉ gửi cờ, không gửi ngày sinh. Xem thử: thú của mình, không có thì thú đầu tiên
        $born = array_flip(StaffDirectory::birthdaysToday(array_column($pets, 'user_id')));
        $try = $tryBirthday && $pets !== [] ? (array_search(true, array_column($pets, 'me'), true) ?: 0) : -1;
        $pets = array_map(fn ($p, $i) => $p + ['birthday' => isset($born[$p['user_id']]) || $i === $try], $pets, array_keys($pets));
        $trees = array_map(fn ($t) => $t + ['short' => $short[$t['user_id']]], $trees);

        // Bộ sưu tập năm nay của người xem
        $collection = [];
        $mine = $months[$viewer->id] ?? null;
        if ($mine !== null) {
            $year = (int) now()->year;
            for ($i = 1; $i <= 12; $i++) {
                $key = sprintf('%d-%02d', $year, $i);
                $m = $mine[$key] ?? null;
                $collection[] = [
                    'month' => $i,
                    'species' => $m['species'] ?? null,
                    'name' => $m ? PetCatalog::speciesName($m['species']) : null,
                    'state' => match (true) {
                        $m === null => $key < $ym ? 'none' : 'future',
                        ! $m['complete'] => 'now',
                        $m['badge'] => 'earned',
                        default => 'missed',
                    },
                    'gold' => (bool) ($m['gold'] ?? false),
                ];
            }
        }

        return [
            'month' => [
                'ym' => $ym,
                'label' => 'Tháng '.now()->month.'/'.now()->year,
                'species' => $this->speciesFor($ym),
                'species_name' => PetCatalog::speciesName($this->speciesFor($ym)),
                'self' => $s['pick'] === PetSettings::SELF, // mỗi người tự chọn thú
                'left' => $this->workdaysLeft(),
            ],
            'pets' => $pets,
            'trees' => $tryTrees || ($s['tree'] && now()->year >= PetCatalog::TREE_FIRST_YEAR) ? $trees : [],
            'treeYear' => $treeYear,
            'treeOn' => $s['tree'] || $tryTrees,
            'treeTry' => $tryTrees,
            'sharedTree' => $s['tree_mode'] === PetSettings::SHARED ? PetCatalog::treeName(PetCatalog::sharedTree((int) now()->year)) : null,
            'treeSteps' => PetCatalog::TREE_STEPS,
            'treeStages' => PetCatalog::treeStageNames(array_column($trees, 'tree')), // tên mốc đúng kiểu các cây đang hiện
            'collection' => $collection,
            'frames' => PetCatalog::FRAMES,
            'all' => $all,
        ];
    }

    /**
     * Chỗ trồng cây may mắn trong cảnh Vườn thú: số thứ tự 0 … TREE_SPOTS − 1 trong danh sách SPOTS.tree (pet/zooLand.js).
     * Ngẫu nhiên nhưng cố định theo năm + người (băm crc32): mở lại trang cây vẫn ở chỗ cũ, sang năm mới thì đổi chỗ.
     * Xếp theo id tăng dần, trùng chỗ thì lấy chỗ trống kế tiếp, nên người mới (id lớn hơn) không làm cây của người cũ đổi chỗ.
     * Nhiều người hơn số chỗ thì người sau nhận null (cảnh tự tìm chỗ cỏ trống).
     *
     * @param  list<int>  $ids
     * @return array<int, int|null> user_id => chỗ
     */
    public static function treeSpots(array $ids, int $year): array
    {
        $n = PetCatalog::TREE_SPOTS;
        sort($ids);
        $used = [];
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = null;
            $start = crc32($year.':'.$id) % $n;
            for ($k = 0; $k < $n; $k++) {
                $spot = ($start + $k) % $n;
                if (! isset($used[$spot])) {
                    $used[$spot] = true;
                    $out[$id] = $spot;
                    break;
                }
            }
        }

        return $out;
    }

    /** Cây mẫu cho quản trị xem thử (?cay=1): người thứ `$i` một loài, một giai đoạn khác nhau; cứ 6 người có 1 người chưa chọn cây. */
    private static function sampleTree(int $i, array $s, int $year): array
    {
        $keys = array_keys(PetCatalog::TREES);
        $tree = $s['tree_mode'] === PetSettings::SHARED ? PetCatalog::sharedTree($year) : ($i % 6 === 5 ? null : $keys[($i * 7) % count($keys)]);
        $stage = $tree === null ? 0 : $i % 5;
        $steps = PetCatalog::TREE_STEPS;

        return ['tree' => $tree, 'name' => $tree ? PetCatalog::treeName($tree) : null, 'stage' => $stage, 'stage_name' => PetCatalog::treeStage($tree ?? 'dao', $stage), 'loc' => $steps[$stage], 'goal' => $steps[count($steps) - 1]];
    }

    /**
     * Tên ngắn hiện trên đầu thú / chậu cây ở Vườn thú: chữ cuối của tên ("Nguyễn Văn An" → "An").
     * Trùng nhau thì thêm chữ đầu các chữ trước ("An (N.V.)"), vẫn trùng thì thêm số thứ tự ("An 2").
     * Chữ cuối viết thường (không phải tên người, vd "Quản trị viên") thì giữ cả tên.
     *
     * @param  array<int, string>  $names  user_id => tên đầy đủ
     * @return array<int, string> user_id => tên ngắn
     */
    public static function shortNames(array $names): array
    {
        $words = [];
        $short = [];
        foreach ($names as $id => $name) {
            $w = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
            $last = end($w);
            $words[$id] = $w;
            $short[$id] = count($w) > 1 && mb_strtolower($last) === $last && mb_strtoupper($last) !== $last ? implode(' ', $w) : $last;
        }
        $key = fn (string $s) => mb_strtolower($s);
        $count = array_count_values(array_map($key, $short));
        foreach ($short as $id => $s) {
            $w = $words[$id];
            if ($count[$key($s)] > 1 && count($w) > 1 && $s === end($w)) {
                $short[$id] = $s.' ('.implode('', array_map(fn ($x) => mb_strtoupper(mb_substr($x, 0, 1)).'.', array_slice($w, 0, -1))).')';
            }
        }
        $seen = [];
        foreach ($short as $id => $s) {
            $n = $seen[$key($s)] = ($seen[$key($s)] ?? 0) + 1;
            if ($n > 1) {
                $short[$id] = $s.' '.$n;
            }
        }

        return $short;
    }

    /** Số ngày làm việc còn lại trong tháng (tính cả hôm nay). */
    private function workdaysLeft(): int
    {
        $from = now()->startOfDay();
        $to = now()->endOfMonth()->startOfDay();
        $closed = ClosedDays::between($from, $to);
        $n = 0;
        foreach (CarbonPeriod::create($from->toDateString(), $to->toDateString()) as $d) {
            $n += isset($closed[$d->toDateString()]) ? 0 : 1;
        }

        return $n;
    }

    private function pickOf(int $userId): ?string
    {
        $tree = PetTree::where('user_id', $userId)->where('year', now()->year)->value('tree');

        return $tree && isset(PetCatalog::TREES[$tree]) ? $tree : null;
    }

    /** Nhân viên chọn cây may mắn năm nay (chỉ khi mỗi người tự chọn, và cây còn là hạt giống). */
    public function pickTree(User $user, string $tree): void
    {
        $s = PetSettings::get();
        $card = $this->card($user);
        $t = $card['tree'] ?? null;
        if (! isset(PetCatalog::TREES[$tree]) || $t === null || isset($t['upcoming'])) {
            throw ValidationException::withMessages(['tree' => 'Chưa chọn được cây lúc này.']);
        }
        if ($s['tree_mode'] === PetSettings::SHARED) {
            throw ValidationException::withMessages(['tree' => 'Năm nay cả tiệm trồng chung cây '.mb_strtolower($t['name']).'.']);
        }
        if (! $t['can_pick']) {
            throw ValidationException::withMessages(['tree' => 'Cây đã nảy mầm nên không đổi được nữa.']);
        }
        PetTree::updateOrCreate(['user_id' => $user->id, 'year' => (int) now()->year], ['tree' => $tree]);
    }

    /* ---------------------------------------------------------------- Thông báo */

    /** Báo cho chủ thú khi trứng nở, thú lớn, ốm, chết (mỗi mốc một lần). Gọi sau khi chấm công và mỗi sáng. */
    public function check(int $userId): void
    {
        $user = User::find($userId);
        if (! $user || ! PetSettings::get()['enabled'] || ! $this->plays($user)) {
            return;
        }
        $ym = now()->format('Y-m');
        $months = $this->months([$userId], now()->copy()->subMonthNoOverflow()->format('Y-m'), $ym)[$userId];
        $m = $months[$ym] ?? null;
        if ($m === null) {
            return;
        }
        $p = $this->present($m, $months);
        $health = $m['dead'] ? 'chet' : ($m['hp'] >= 70 ? 'khoe' : ($m['hp'] >= 40 ? 'met' : 'om')); // bỏ qua "ngủ" ngày nghỉ
        $mark = PetMark::where('user_id', $userId)->where('month', $ym)->first();

        if ($mark) {
            $name = $p['pet_name'];
            $url = route('attendance.index', [], false);
            [$title, $body] = match (true) {
                $m['deaths'] > (int) $mark->deaths => [$name.' đã chết vì thiếu sức khỏe', 'Ngày mai bạn nhận trứng mới. Đi làm đều, đúng giờ để thú khỏe.'],
                $p['stage'] > (int) $mark->stage && $m['deaths'] === (int) $mark->deaths => match ($p['stage']) {
                    1 => ['Trứng đã nở: chào '.$name.'!', 'Đi làm đúng giờ để '.$name.' tiến hóa nhanh.'],
                    3 => [$name.' đã trưởng thành!', 'Giữ tới cuối tháng, không để chết là có huy hiệu tháng.'],
                    default => [$name.' đã tiến hóa thành '.$p['stage_name'], 'Còn '.(PetCatalog::STAGES[$p['stage'] + 1] ?? '').' nữa là xong tháng.'],
                },
                $health === 'om' && $mark->mood !== 'om' => [$name.' đang ốm', 'Ốm thì thú ngừng tiến hóa. Đi làm đúng giờ vài ngày để '.$name.' khỏe lại.'],
                default => [null, null],
            };
            if ($title !== null) {
                Notifier::send([$userId], 'attendance.pet', $title, $body, $url, ['month' => $ym]);
            }
        }

        PetMark::query()->upsert(
            [['user_id' => $userId, 'month' => $ym, 'stage' => $p['stage'], 'mood' => $health, 'deaths' => $m['deaths'], 'created_at' => now(), 'updated_at' => now()]],
            ['user_id', 'month'],
            ['stage', 'mood', 'deaths', 'updated_at'],
        );
    }

    /* ---------------------------------------------------------------- Cài đặt */

    /** Dữ liệu trang Cài đặt game. */
    public function settingsPage(): array
    {
        $s = PetSettings::get();
        $ym = now()->format('Y-m');
        $year = (int) now()->year;
        $pool = PetSettings::pool($s);

        // Lịch 12 tháng từ tháng đang nuôi (tháng 12 vẫn đặt được các tháng của năm sau)
        $months = [];
        $first = now()->copy()->startOfMonth();
        for ($i = 0; $i < 12; $i++) {
            $d = $first->copy()->addMonthsNoOverflow($i);
            $key = $d->format('Y-m');
            $months[] = [
                'ym' => $key,
                'month' => (int) $d->month,
                'year' => (int) $d->year,
                'species' => $i === 0 ? $this->speciesFor($ym) : ($s['schedule'][$key] ?? $this->suggested($key, $pool)),
                'locked' => $i === 0,
                'now' => $i === 0,
            ];
        }
        $cycle = $this->cycle(now()->copy()->addMonthNoOverflow()->format('Y-m'), $pool);
        $treeYear = max($year, PetCatalog::TREE_FIRST_YEAR);

        return [
            'settings' => $s,
            'months' => $months,
            'year' => $year,
            'current' => ['ym' => $ym, 'species' => $this->speciesFor($ym)],
            'cycle' => ['used' => $cycle['used'], 'left' => count(array_diff($pool, $cycle['used'])), 'next' => now()->copy()->addMonthNoOverflow()->startOfMonth()->format('j/n')],
            'species' => PetCatalog::speciesOptions(),
            'trees' => PetCatalog::treeOptions(),
            'levels' => collect(PetCatalog::LEVELS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l['label'], 'note' => $l['note']])->values(),
            'sharedOrder' => collect(range(0, count(PetCatalog::TREES) - 1))
                ->map(fn ($i) => ($treeYear + $i).' '.PetCatalog::treeName(PetCatalog::sharedTree($treeYear + $i)))->implode(', '),
        ];
    }
}
