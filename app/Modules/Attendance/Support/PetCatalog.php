<?php

namespace App\Modules\Attendance\Support;

/**
 * Danh mục của game nuôi thú chấm công: linh vật (loài thú) từng tháng, cây may mắn cả năm, mốc lớn, khung tên, độ khó.
 * Thêm loài / cây mới: thêm một mục ở đây + phần vẽ trong `Pages/Attendance/pet/petArt.js` / `treeArt.js`;
 * loài mới tự hiện trong Cài đặt game và được thêm vào vòng bốc.
 */
final class PetCatalog
{
    /** Loài thú: khóa => tên loài, tên con thú. Thứ tự = thứ tự gợi ý theo tháng (tháng 1 mèo ...). */
    public const SPECIES = [
        'meo' => ['name' => 'Mèo', 'pet' => 'Mướp'],
        'tho' => ['name' => 'Thỏ', 'pet' => 'Bông'],
        'cun' => ['name' => 'Cún', 'pet' => 'Mực'],
        'nhim' => ['name' => 'Nhím', 'pet' => 'Hạt Dẻ'],
        'cu' => ['name' => 'Cú', 'pet' => 'Tròn'],
        'rua' => ['name' => 'Rùa', 'pet' => 'Chậm'],
        'canhcut' => ['name' => 'Chim cánh cụt', 'pet' => 'Băng'],
        'soc' => ['name' => 'Sóc', 'pet' => 'Hạt Điều'],
        'gautruc' => ['name' => 'Gấu trúc', 'pet' => 'Tre'],
        'cao' => ['name' => 'Cáo', 'pet' => 'Lửa'],
        'raica' => ['name' => 'Rái cá', 'pet' => 'Sò'],
        'vit' => ['name' => 'Vịt con', 'pet' => 'Kem'],
    ];

    public const STAGES = ['Trứng', 'Thú con', 'Thú nhỡ', 'Trưởng thành'];

    /** Mốc lớn tính theo số ngày đi làm đúng giờ của tháng có 26 ngày làm việc; tháng ít ngày thì mốc rút ngắn theo tỉ lệ. */
    public const STAGE_DAYS = [1 => 3, 2 => 10, 3 => 20];

    public const BASE_WORKDAYS = 26;

    public const MOODS = ['khoe' => 'Khỏe', 'met' => 'Mệt', 'om' => 'Ốm', 'chet' => 'Đã chết', 'ngu' => 'Đang ngủ'];

    /** Điểm mỗi ngày: lớn lên (exp) và sức khỏe (hp). Mức trừ sức khỏe theo độ khó ở LEVELS. */
    public const EXP = ['ontime' => 10, 'late' => 5, 'partial' => 5, 'bonus' => 15];

    public const HP_ONTIME = 5;

    /** Độ khó: số sức khỏe bị trừ khi vắng / đi muộn hoặc về sớm / nửa công hoặc quên chấm ra. */
    public const LEVELS = [
        'easy' => ['label' => 'Dễ', 'absent' => 15, 'late' => 5, 'partial' => 3, 'note' => 'Trừ sức khỏe nhẹ tay: vắng −15, muộn −5.'],
        'normal' => ['label' => 'Vừa', 'absent' => 25, 'late' => 10, 'partial' => 5, 'note' => 'Mức đề xuất: vắng −25, muộn −10.'],
        'hard' => ['label' => 'Khó', 'absent' => 35, 'late' => 15, 'partial' => 8, 'note' => 'Trừ nặng: vắng −35, muộn −15.'],
    ];

    /** Cây may mắn cả năm (trước gọi là cây Tết). Thứ tự = vòng xoay khi cả tiệm trồng chung một cây (2027 Đào, 2028 Mai ...). */
    public const TREES = [
        'dao' => ['name' => 'Đào', 'fruit' => false],
        'mai' => ['name' => 'Mai', 'fruit' => false],
        'quat' => ['name' => 'Quất', 'fruit' => true],
        'lan' => ['name' => 'Lan hồ điệp', 'fruit' => false],
        'cuc' => ['name' => 'Cúc mâm xôi', 'fruit' => false],
        'buoi' => ['name' => 'Bưởi', 'fruit' => true],
    ];

    public const TREE_FIRST_YEAR = 2027;

    /** Mốc lộc của cây (cả năm, người vào giữa năm thì rút ngắn theo số tháng còn lại). */
    public const TREE_STEPS = [0, 5, 15, 30, 52];

    /** Khung tên theo số tháng liên tiếp đạt huy hiệu (lớn trước). */
    public const FRAMES = [
        ['key' => 'kimcuong', 'name' => 'Kim cương', 'months' => 12],
        ['key' => 'vang', 'name' => 'Vàng', 'months' => 6],
        ['key' => 'bac', 'name' => 'Bạc', 'months' => 3],
        ['key' => 'dong', 'name' => 'Đồng', 'months' => 1],
    ];

    public static function speciesName(string $key): string
    {
        return self::SPECIES[$key]['name'] ?? $key;
    }

    public static function petName(string $key): string
    {
        return self::SPECIES[$key]['pet'] ?? '';
    }

    public static function treeName(string $key): string
    {
        return self::TREES[$key]['name'] ?? $key;
    }

    /** Tên giai đoạn cây: quất, bưởi ra quả thay vì ra hoa. */
    public static function treeStage(string $tree, int $stage): string
    {
        $fruit = self::TREES[$tree]['fruit'] ?? false;

        return [0 => 'Hạt giống', 1 => 'Nảy mầm', 2 => 'Cây non', 3 => $fruit ? 'Ra quả xanh' : 'Ra nụ', 4 => $fruit ? 'Trĩu quả' : 'Nở rộ'][$stage] ?? '';
    }

    /** Cây của cả tiệm năm `$year` khi trồng chung (xoay vòng theo thứ tự TREES). */
    public static function sharedTree(int $year): string
    {
        $keys = array_keys(self::TREES);
        $i = (($year - self::TREE_FIRST_YEAR) % count($keys) + count($keys)) % count($keys);

        return $keys[$i];
    }

    /**
     * Khung tên theo số tháng liên tiếp đạt huy hiệu (null = chưa có).
     *
     * @return array{key: string, name: string, months: int}|null
     */
    public static function frame(int $streak): ?array
    {
        foreach (self::FRAMES as $f) {
            if ($streak >= $f['months']) {
                return $f;
            }
        }

        return null;
    }

    /** @return list<array{value: string, label: string}> */
    public static function speciesOptions(): array
    {
        return array_map(fn ($k) => ['value' => $k, 'label' => self::SPECIES[$k]['name']], array_keys(self::SPECIES));
    }

    /** @return list<array{value: string, label: string}> */
    public static function treeOptions(): array
    {
        return array_map(fn ($k) => ['value' => $k, 'label' => self::TREES[$k]['name']], array_keys(self::TREES));
    }
}
