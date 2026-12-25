<?php

namespace App\Modules\Attendance\Support;

/**
 * Danh mục của game nuôi thú chấm công: linh vật (loài thú) từng tháng, cây may mắn cả năm, mốc lớn, khung tên, độ khó.
 * Thêm loài / cây mới: thêm một mục ở đây + phần vẽ trong `Pages/Attendance/pet/petArt.js` / `treeArt.js`;
 * loài mới tự hiện trong Cài đặt game và được thêm vào vòng bốc.
 */
final class PetCatalog
{
    /**
     * Loài thú: khóa => tên loài, tên con thú. Thứ tự = thứ tự gợi ý theo tháng, bắt đầu từ SUGGEST_FROM (1/2027 mèo, 2/2027 thỏ ...),
     * nên loài mới luôn thêm vào cuối để các tháng đã gợi ý không đổi.
     */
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
        'heo' => ['name' => 'Heo con', 'pet' => 'Ủn'],
        'voi' => ['name' => 'Voi con', 'pet' => 'Mít'],
        'ho' => ['name' => 'Hổ con', 'pet' => 'Vằn'],
        'khi' => ['name' => 'Khỉ con', 'pet' => 'Chuối'],
        'ech' => ['name' => 'Ếch', 'pet' => 'Cốm'],
        'hamster' => ['name' => 'Chuột hamster', 'pet' => 'Bơ'],
        'cuu' => ['name' => 'Cừu non', 'pet' => 'Mây'],
        'bo' => ['name' => 'Bò sữa', 'pet' => 'Đốm'],
        'ngua' => ['name' => 'Ngựa con', 'pet' => 'Gió'],
        'huou' => ['name' => 'Hươu cao cổ', 'pet' => 'Nắng'],
        'sutu' => ['name' => 'Sư tử con', 'pet' => 'Bờm'],
        'koala' => ['name' => 'Koala', 'pet' => 'Ú'],
    ];

    /** Tháng đầu của vòng gợi ý (loài đầu danh sách), tính bằng năm × 12 + tháng − 1. */
    public const SUGGEST_FROM = 2027 * 12;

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

    /**
     * Cây may mắn cả năm (trước gọi là cây Tết). Thứ tự = vòng xoay khi cả tiệm trồng chung một cây (2027 Đào, 2028 Mai ... 2040 Lựu, 2041 Kim ngân ... 2044 Xương rồng, 2045 lại Đào),
     * nên cây mới luôn thêm vào cuối. `type`: flower (ra hoa), fruit (ra quả), leaf (chơi lá) quyết định tên hai mốc cuối (TREE_STAGES).
     */
    public const TREES = [
        'dao' => ['name' => 'Đào', 'type' => 'flower'],
        'mai' => ['name' => 'Mai', 'type' => 'flower'],
        'quat' => ['name' => 'Quất', 'type' => 'fruit'],
        'lan' => ['name' => 'Lan hồ điệp', 'type' => 'flower'],
        'cuc' => ['name' => 'Cúc mâm xôi', 'type' => 'flower'],
        'buoi' => ['name' => 'Bưởi', 'type' => 'fruit'],
        'kimtien' => ['name' => 'Kim tiền', 'type' => 'leaf'],
        'truc' => ['name' => 'Trúc phú quý', 'type' => 'leaf'],
        'hoagiay' => ['name' => 'Hoa giấy', 'type' => 'flower'],
        'sung' => ['name' => 'Sung', 'type' => 'fruit'],
        'locvung' => ['name' => 'Lộc vừng', 'type' => 'flower'],
        'maudon' => ['name' => 'Mẫu đơn', 'type' => 'flower'],
        'tung' => ['name' => 'Tùng', 'type' => 'leaf'],
        'luu' => ['name' => 'Lựu', 'type' => 'fruit'],
        // Thêm 25/12/2026 (đợt 2)
        'kimngan' => ['name' => 'Kim ngân', 'type' => 'leaf'],
        'hoahong' => ['name' => 'Hoa hồng', 'type' => 'flower'],
        'cam' => ['name' => 'Cam', 'type' => 'fruit'],
        'xuongrong' => ['name' => 'Xương rồng', 'type' => 'flower'],
    ];

    /** Tên 5 mốc của cây: ba mốc đầu giống nhau, hai mốc cuối theo kiểu cây. */
    public const TREE_STAGES = [
        'flower' => ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra nụ', 'Nở rộ'],
        'fruit' => ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra quả xanh', 'Trĩu quả'],
        'leaf' => ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra chồi lộc', 'Sum suê'],
    ];

    public const TREE_FIRST_YEAR = 2027;

    /** Số chỗ trồng cây trong cảnh Vườn thú (danh sách SPOTS.tree ở pet/zooLand.js, hai số phải bằng nhau). */
    public const TREE_SPOTS = 40;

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

    /** Tên giai đoạn cây theo kiểu cây (hoa, quả, lá). */
    public static function treeStage(string $tree, int $stage): string
    {
        return self::TREE_STAGES[self::TREES[$tree]['type'] ?? 'flower'][$stage] ?? '';
    }

    /**
     * Tên 5 mốc chung cho các cây đang hiện ở Vườn thú: khác kiểu thì ghép, vd "Ra nụ / Ra quả xanh".
     *
     * @param  list<string|null>  $trees  bỏ qua người chưa chọn cây; không có cây nào thì ghi đủ các kiểu
     * @return list<string>
     */
    public static function treeStageNames(array $trees): array
    {
        $types = array_unique(array_filter(array_map(fn ($k) => self::TREES[$k ?? '']['type'] ?? null, $trees)));
        $lists = $types ? array_intersect_key(self::TREE_STAGES, array_flip($types)) : self::TREE_STAGES;

        return array_map(fn (int $i) => implode(' / ', array_unique(array_column($lists, $i))), array_keys(self::TREE_STEPS));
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
