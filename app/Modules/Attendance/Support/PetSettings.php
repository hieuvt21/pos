<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Core\Models\Setting;

/** Cài đặt game nuôi thú chấm công (Setting key `attendance_pet`). */
final class PetSettings
{
    public const SCHEDULE = 'schedule';

    public const RANDOM = 'random';

    /** Nhân viên tự chọn (mỗi tháng một lần); chưa chọn thì nuôi linh vật của tháng theo lịch / thứ tự gợi ý (quyết định #104). */
    public const SELF = 'self';

    public const PICKS = [self::SCHEDULE, self::RANDOM, self::SELF];

    public const OWN = 'own';

    public const SHARED = 'shared';

    public const DEFAULTS = [
        'enabled' => true,
        'pick' => self::SCHEDULE,  // chọn loài mỗi tháng: theo lịch admin / ngẫu nhiên không trùng / nhân viên tự chọn
        'schedule' => [],          // 'YYYY-MM' => loài; tháng chưa đặt thì theo thứ tự gợi ý
        'excluded' => [],          // loài admin bỏ khỏi vòng
        'level' => 'normal',       // độ khó: easy / normal / hard
        'free_absences' => 2,      // số ngày vắng mỗi tháng không trừ sức khỏe thú
        'garden_public' => true,   // Vườn thú cho mọi người xem (tắt: nhân viên chỉ thấy thú của mình)
        'tree' => true,            // cây may mắn cả năm
        'tree_mode' => self::OWN,  // mỗi người tự chọn cây / cả tiệm chung một cây (xoay vòng theo năm)
        'start' => null,           // ngày bắt đầu game: trước ngày này không cộng trừ gì
    ];

    /** @return array{enabled: bool, pick: string, schedule: array<string, string>, excluded: list<string>, level: string, free_absences: int, garden_public: bool, tree: bool, tree_mode: string, start: ?string} */
    public static function get(): array
    {
        $s = Setting::json('attendance_pet', self::DEFAULTS);
        $schedule = [];
        foreach (is_array($s['schedule']) ? $s['schedule'] : [] as $ym => $sp) {
            if (preg_match('/^\d{4}-\d{2}$/', (string) $ym) && isset(PetCatalog::SPECIES[$sp])) {
                $schedule[(string) $ym] = $sp;
            }
        }

        return [
            'enabled' => (bool) $s['enabled'],
            'pick' => in_array($s['pick'], self::PICKS, true) ? $s['pick'] : self::SCHEDULE,
            'schedule' => $schedule,
            'excluded' => array_values(array_intersect(array_keys(PetCatalog::SPECIES), is_array($s['excluded']) ? $s['excluded'] : [])),
            'level' => isset(PetCatalog::LEVELS[$s['level']]) ? $s['level'] : 'normal',
            'free_absences' => max(0, min(6, (int) $s['free_absences'])),
            'garden_public' => (bool) $s['garden_public'],
            'tree' => (bool) $s['tree'],
            'tree_mode' => in_array($s['tree_mode'], [self::OWN, self::SHARED], true) ? $s['tree_mode'] : self::OWN,
            'start' => is_string($s['start']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s['start']) ? $s['start'] : null,
        ];
    }

    public static function save(array $data): void
    {
        Setting::putJson('attendance_pet', array_replace(self::get(), array_intersect_key($data, self::DEFAULTS)));
    }

    /** Ngày bắt đầu game; lần đầu dùng thì lấy hôm nay. */
    public static function start(): string
    {
        $start = self::get()['start'];
        if ($start === null) {
            $start = now()->toDateString();
            self::save(['start' => $start]);
        }

        return $start;
    }

    /**
     * Các loài đang dùng (theo thứ tự danh mục). Còn dưới 2 loài thì dùng tất cả.
     *
     * @return list<string>
     */
    public static function pool(?array $settings = null): array
    {
        $excluded = ($settings ?? self::get())['excluded'];
        $pool = array_values(array_diff(array_keys(PetCatalog::SPECIES), $excluded));

        return count($pool) >= 2 ? $pool : array_keys(PetCatalog::SPECIES);
    }
}
