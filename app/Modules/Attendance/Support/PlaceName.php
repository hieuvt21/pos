<?php

namespace App\Modules\Attendance\Support;

/**
 * Nơi công tác ghi ở phần Diễn giải của Bảng công (quyết định #97, #123): tên đường + phường / xã + tỉnh / thành,
 * bỏ số nhà ("Phố Đinh Tiên Hoàng, Phường Hoàn Kiếm, Hà Nội") để các ngày đi cùng một chỗ vẫn gộp một dòng.
 * Không gọi ra ngoài: chỉ dùng địa chỉ đã lưu.
 */
final class PlaceName
{
    /** Phần có số nhà đứng đầu: "79 Phố X", "12A/3 Lê Lợi", "Số 5 Nguyễn Tất Thành" -> phần sau số nhà. */
    private const NUMBERED = '/^(?:số(?:\s+nhà)?\s+)?\d+[a-z]?(?:[\/\-]\d+[a-z]?)*\s+(\S.*)$/iu';

    /** Phần là tên đường (hoặc thôn, xóm… ở nơi không có tên đường). */
    private const STREET = '/^(?:(?:đường|phố|ngõ|ngách|hẻm|kiệt|đại lộ|quốc lộ|tỉnh lộ|hương lộ|thôn|xóm|ấp|bản|khu phố|tổ dân phố|tổ)\s+\S|ql\s*\d)/iu';

    private const WARD = '/^(?:phường|xã|thị trấn|đặc khu)\s+/iu';

    /** "79 Phố X, Phường Hoàn Kiếm, Thành phố Hà Nội" -> "Hà Nội" (phần cuối địa chỉ, bỏ "Tỉnh" / "Thành phố"). */
    public static function province(?string $address): ?string
    {
        $parts = self::parts($address);
        if (count($parts) < 2) {
            return null; // chỉ có một phần (vd "12 Lê Lợi"): không biết tỉnh nào
        }
        $name = trim((string) preg_replace('/^(tỉnh|thành phố|tp\.?)\s+|^tp\./iu', '', end($parts)));

        return match (mb_strtolower(str_replace(['.', ' '], '', $name))) {
            'hcm', 'tphcm', 'sàigòn' => 'Hồ Chí Minh',
            'hn', 'tphn' => 'Hà Nội',
            '' => null,
            default => $name,
        };
    }

    /**
     * Tên đường, phường / xã, tỉnh / thành (thiếu phần nào thì bỏ phần đó); null = không có địa chỉ.
     * - Đường: phần có số nhà gần phường nhất (bỏ số nhà), không có thì phần đầu tiên là đường / phố / ngõ / thôn…
     *   Không nhận ra thì không ghi (thường là tên quán, tòa nhà: mỗi lần chấm một khác).
     * - Phường / xã: phần ghi "Phường", "Xã"…; địa chỉ không ghi thì lấy phần ngay trước tỉnh.
     */
    public static function full(?string $address): ?string
    {
        $parts = self::parts($address);
        if ($parts === []) {
            return null;
        }
        $province = self::province($address);
        $rest = $province !== null ? array_slice($parts, 0, -1) : $parts;

        $wardAt = null;
        foreach (array_reverse($rest, true) as $i => $part) {
            if (preg_match(self::WARD, $part)) {
                $wardAt = $i;
                break;
            }
        }
        $before = $wardAt !== null ? array_slice($rest, 0, $wardAt, true) : $rest;

        [$street, $streetAt] = [null, null];
        foreach (array_reverse($before, true) as $i => $part) {
            if (preg_match(self::NUMBERED, $part, $m)) {
                [$street, $streetAt] = [$m[1], $i];
                break;
            }
        }
        if ($street === null) {
            foreach ($before as $i => $part) {
                if (preg_match(self::STREET, $part)) {
                    [$street, $streetAt] = [$part, $i];
                    break;
                }
            }
        }
        if ($wardAt === null && $rest !== [] && array_key_last($rest) !== $streetAt) {
            $wardAt = array_key_last($rest);
        }

        $out = array_values(array_unique(array_filter([$street, $wardAt !== null ? $rest[$wardAt] : null, $province])));

        return $out !== [] ? implode(', ', $out) : null;
    }

    /** @return list<string> */
    private static function parts(?string $address): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', (string) $address)), fn ($p) => $p !== ''));
        while ($parts !== [] && preg_match('/^(việt nam|vietnam|\d{5,6})$/iu', end($parts))) {
            array_pop($parts);
        }

        return $parts;
    }
}
