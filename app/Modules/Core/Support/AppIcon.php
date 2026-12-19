<?php

namespace App\Modules\Core\Support;

use GdImage;

/**
 * Vẽ biểu tượng PNG cho app cài lên màn hình chính (GD).
 * Nguồn: chữ cái đầu / biểu tượng PrimeIcons trên nền màu chủ đề, hoặc ảnh tải lên.
 * Kiểu: 'any' (bo góc, nền trong suốt ngoài góc), 'maskable' (tràn viền, hình nhỏ lại để Android cắt tròn),
 * 'apple' (tràn viền, không trong suốt; iPhone tự bo góc).
 * 'badge' (hình trắng trên nền trong suốt, Android dùng làm biểu tượng nhỏ của thông báo); ảnh thì tách lấy hình (`silhouette`).
 * Tệp tạo một lần rồi dùng lại (storage/app/app-icons); đổi màu, chữ, ảnh thì tên tệp đổi theo.
 */
final class AppIcon
{
    public const VARIANTS = ['any', 'maskable', 'apple', 'badge'];

    public const SIZES = [180, 192, 512];

    private const VERSION = 1;

    private const SCALE = 3; // vẽ to gấp 3 rồi thu nhỏ cho mịn cạnh

    private const MASK = 384; // cạnh khung khi tách hình một màu từ ảnh

    public static function supported(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagettftext');
    }

    /**
     * Khóa ngắn thay đổi khi hình thay đổi (gắn vào URL để trình duyệt tải lại).
     *
     * @param  array{color: string, glyph?: string, text?: string, image?: ?string}  $spec
     */
    public static function version(array $spec): string
    {
        $image = $spec['image'] ?? null;

        return substr(md5(json_encode([$spec, $image && is_file($image) ? filemtime($image) : 0, self::VERSION])), 0, 10);
    }

    /** Đường dẫn tệp PNG đã vẽ (vẽ lần đầu, lần sau dùng lại). */
    public static function file(array $spec, string $variant, int $size): string
    {
        $dir = storage_path('app/app-icons');
        $path = $dir.'/'.self::version($spec)."-{$variant}-{$size}.png";

        if (! is_file($path)) {
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            file_put_contents($path, self::png($spec, $variant, $size), LOCK_EX);
        }

        return $path;
    }

    public static function png(array $spec, string $variant, int $size): string
    {
        $n = $size * self::SCALE;
        $im = imagecreatetruecolor($n, $n);
        imagealphablending($im, true);
        imagesavealpha($im, true);

        $source = ! empty($spec['image']) && is_file($spec['image']) ? @imagecreatefromstring((string) file_get_contents($spec['image'])) : false;

        if ($variant === 'badge') {
            imagealphablending($im, false);
            imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
            $shape = $source instanceof GdImage ? self::silhouette($source) : null;
            if ($shape) {
                self::placeShape($im, $shape);
            } else {
                imagealphablending($im, true);
                self::glyph($im, $spec, 0.78);
            }
        } elseif ($source instanceof GdImage) {
            imagefilledrectangle($im, 0, 0, $n - 1, $n - 1, imagecolorallocate($im, 255, 255, 255));
            // maskable: thu nhỏ để không bị cắt khi Android bo tròn; còn lại phủ kín ô vuông
            self::placeImage($im, $source, $variant === 'maskable' ? 0.74 : 1.0);
        } else {
            self::gradient($im, $spec['color'] ?? '#0d9488');
            self::glyph($im, $spec, $variant === 'any' ? 0.5 : 0.42);
        }

        if ($variant === 'any') {
            self::roundCorners($im, (int) round($n * 0.22));
        }

        $out = imagecreatetruecolor($size, $size);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $size, $size, $n, $n);

        ob_start();
        imagepng($out, null, 9);

        return (string) ob_get_clean();
    }

    /** Nền chéo: sáng hơn ở góc trên trái, đậm hơn ở góc dưới phải (giống logo trong app). */
    private static function gradient(GdImage $im, string $hex): void
    {
        $base = self::rgb($hex);
        $from = self::mix($base, [255, 255, 255], 0.14);
        $to = self::mix($base, [0, 0, 0], 0.2);
        $n = imagesx($im);
        $steps = 2 * $n - 1;

        for ($i = 0; $i < $steps; $i++) {
            $c = self::mix($from, $to, $i / ($steps - 1));
            imageline($im, $i, 0, 0, $i, imagecolorallocate($im, ...$c));
        }
    }

    /** Chữ cái đầu (Be Vietnam Pro đậm) hoặc biểu tượng PrimeIcons, màu trắng, căn giữa. */
    private static function glyph(GdImage $im, array $spec, float $ratio): void
    {
        $glyph = $spec['glyph'] ?? 'letter';

        $code = BadgeIcons::code($glyph);

        if ($code === null) { // 'letter' hoặc biểu tượng không có trong danh sách
            $char = mb_strtoupper(mb_substr(trim((string) ($spec['text'] ?? '')) ?: 'A', 0, 1));
            $font = self::font(mb_ord($char) <= 0xFF ? 'be-vietnam-pro-latin-700-normal' : 'be-vietnam-pro-vietnamese-700-normal', 'woff');
            $target = $ratio;
            $bold = false;
        } else {
            $char = mb_chr($code);
            $font = self::font('primeicons', 'ttf');
            $target = $ratio * 0.95;
            $bold = true;
        }

        if (! $font) {
            return;
        }

        $n = imagesx($im);
        $box = self::box(100, $font, $char);
        if (! $box || $box['h'] <= 0 || $box['w'] <= 0) {
            return; // font không đọc được: chỉ để nền màu
        }

        // Cỡ chữ để phần mực cao bằng $target cạnh ảnh (rộng tối đa 70%)
        $pt = 100 * min($n * $target / $box['h'], $n * 0.7 / $box['w']);
        $box = self::box($pt, $font, $char);
        $x = (int) round(($n - $box['w']) / 2 - $box['left']);
        $y = (int) round(($n - $box['h']) / 2 - $box['top']);
        $white = imagecolorallocate($im, 255, 255, 255);

        // Biểu tượng PrimeIcons là nét mảnh: vẽ lệch vài điểm quanh tâm cho nét đậm, nhìn rõ trên màn hình chính
        $r = $bold ? $n * 0.011 : 0;
        foreach ($r ? range(0, 330, 30) : [null] as $deg) {
            $dx = $deg === null ? 0 : (int) round($r * cos(deg2rad($deg)));
            $dy = $deg === null ? 0 : (int) round($r * sin(deg2rad($deg)));
            imagettftext($im, $pt, 0, $x + $dx, $y + $dy, $white, $font, $char);
        }
    }

    /** @return array{left: int, top: int, w: int, h: int}|null */
    private static function box(float $pt, string $font, string $char): ?array
    {
        $b = @imagettfbbox($pt, 0, $font, $char);
        if (! $b) {
            return null;
        }
        $left = min($b[0], $b[6]);
        $top = min($b[5], $b[7]);

        return ['left' => $left, 'top' => $top, 'w' => max($b[2], $b[4]) - $left, 'h' => max($b[1], $b[3]) - $top];
    }

    /** Font lấy từ bản build (public/build/assets, tên có mã băm), máy dev thì lấy trong node_modules. */
    private static function font(string $name, string $ext): ?string
    {
        static $cache = [];

        return $cache[$name] ??= (glob(public_path("build/assets/{$name}-*.{$ext}"))[0] ?? null)
            ?? (glob(base_path("node_modules/@fontsource/be-vietnam-pro/files/{$name}.{$ext}"))[0] ?? null)
            ?? (glob(base_path("node_modules/primeicons/fonts/{$name}.{$ext}"))[0] ?? null);
    }

    /** Ảnh có tách được thành hình một màu không (trống hoặc kín cả khung thì không dùng được). */
    public static function hasShape(string $path): bool
    {
        $src = is_file($path) ? @imagecreatefromstring((string) file_get_contents($path)) : false;

        return $src instanceof GdImage && self::silhouette($src) !== null;
    }

    /**
     * Tách logo thành hình trắng trên nền trong suốt, đã cắt sát hình.
     * Ảnh nền trong suốt: lấy phần có màu, chi tiết màu trắng bên trong thành lỗ (logo trắng hoàn toàn thì giữ nguyên).
     * Ảnh có nền: lấy phần khác màu viền ảnh. Không ra hình (ảnh trơn, hình kín cả khung) thì trả về null.
     */
    private static function silhouette(GdImage $src): ?GdImage
    {
        $n = self::MASK;
        $w = imagesx($src);
        $h = imagesy($src);
        $k = $n / max($w, $h);
        $dw = max(1, (int) round($w * $k));
        $dh = max(1, (int) round($h * $k));

        $im = imagecreatetruecolor($dw, $dh);
        imagealphablending($im, false);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
        imagecopyresampled($im, $src, 0, 0, 0, 0, $dw, $dh, $w, $h);

        // Viền ảnh: nền trong suốt hay có màu (lấy trung vị từng kênh cho khỏi lệch vì vài điểm)
        $edge = [[], [], []];
        $clear = 0;
        $total = 0;
        $look = function (int $x, int $y) use ($im, &$edge, &$clear, &$total) {
            $c = imagecolorat($im, $x, $y);
            $total++;
            if ((($c >> 24) & 0x7F) > 100) {
                $clear++;

                return;
            }
            $edge[0][] = ($c >> 16) & 0xFF;
            $edge[1][] = ($c >> 8) & 0xFF;
            $edge[2][] = $c & 0xFF;
        };
        for ($x = 0; $x < $dw; $x++) {
            $look($x, 0);
            $look($x, $dh - 1);
        }
        for ($y = 0; $y < $dh; $y++) {
            $look(0, $y);
            $look($dw - 1, $y);
        }

        $corners = array_filter([[0, 0], [$dw - 1, 0], [0, $dh - 1], [$dw - 1, $dh - 1]], fn ($p) => ((imagecolorat($im, ...$p) >> 24) & 0x7F) > 100);
        $transparent = $clear > $total * 0.5 || count($corners) >= 3;
        $bg = [255, 255, 255];
        if (! $transparent) {
            foreach ($edge as $i => $values) {
                sort($values);
                $bg[$i] = $values[intdiv(count($values), 2)] ?? 255;
            }
        }

        // Độ khác màu nền (0..1) và độ đục (0..1) của từng điểm
        $diff = [];
        $opaque = [];
        $colored = 0.0;
        $solid = 0.0;
        for ($y = 0; $y < $dh; $y++) {
            for ($x = 0; $x < $dw; $x++) {
                $c = imagecolorat($im, $x, $y);
                $a = 1 - (($c >> 24) & 0x7F) / 127;
                $far = max(abs((($c >> 16) & 0xFF) - $bg[0]), abs((($c >> 8) & 0xFF) - $bg[1]), abs(($c & 0xFF) - $bg[2]));
                $d = min(1, max(0, ($far - 20) / 60));
                $opaque[] = $a;
                $diff[] = $d;
                $solid += $a;
                $colored += $a * $d;
            }
        }
        $whole = $transparent && $solid > 0 && $colored / $solid < 0.1; // logo trắng trên nền trong suốt

        $out = imagecreatetruecolor($dw, $dh);
        imagealphablending($out, false);
        $area = 0.0;
        [$x1, $y1, $x2, $y2] = [$dw, $dh, -1, -1];
        foreach ($opaque as $i => $a) {
            $x = $i % $dw;
            $y = intdiv($i, $dw);
            $v = $whole ? $a : $a * $diff[$i];
            imagesetpixel($out, $x, $y, ((int) round(127 * (1 - $v)) << 24) | 0xFFFFFF);
            if ($v > 0.3) {
                $area += $v;
                $x1 = min($x1, $x);
                $x2 = max($x2, $x);
                $y1 = min($y1, $y);
                $y2 = max($y2, $y);
            }
        }

        $bw = $x2 - $x1 + 1;
        $bh = $y2 - $y1 + 1;
        if ($area < $dw * $dh * 0.004 || $bw < 8 || $bh < 8 || $area / ($bw * $bh) > 0.95) {
            return null;
        }

        return imagecrop($out, ['x' => $x1, 'y' => $y1, 'width' => $bw, 'height' => $bh]) ?: null;
    }

    /** Đặt hình đã tách vào giữa khung, giữ tỷ lệ, chừa lề 7%. */
    private static function placeShape(GdImage $im, GdImage $shape): void
    {
        $n = imagesx($im);
        $w = imagesx($shape);
        $h = imagesy($shape);
        $k = $n * 0.86 / max($w, $h);
        $dw = (int) round($w * $k);
        $dh = (int) round($h * $k);

        imagecopyresampled($im, $shape, intdiv($n - $dw, 2), intdiv($n - $dh, 2), 0, 0, $dw, $dh, $w, $h);
    }

    /** Ảnh vuông ở giữa: cắt phần thừa cho vuông, phủ $ratio cạnh khung. */
    private static function placeImage(GdImage $im, GdImage $src, float $ratio): void
    {
        $n = imagesx($im);
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $d = (int) round($n * $ratio);
        $o = intdiv($n - $d, 2);

        imagecopyresampled($im, $src, $o, $o, intdiv($w - $side, 2), intdiv($h - $side, 2), $d, $d, $side, $side);
    }

    /** Làm trong suốt 4 góc ngoài cung tròn bán kính $r. */
    private static function roundCorners(GdImage $im, int $r): void
    {
        $n = imagesx($im);
        imagealphablending($im, false);
        $clear = imagecolorallocatealpha($im, 0, 0, 0, 127);

        for ($y = 0; $y < $r; $y++) {
            $dy = $r - $y - 0.5;
            // số điểm ảnh nằm ngoài cung ở hàng này
            $cut = (int) ceil($r - sqrt(max(0, $r * $r - $dy * $dy)));
            if ($cut <= 0) {
                continue;
            }
            imagefilledrectangle($im, 0, $y, $cut - 1, $y, $clear);
            imagefilledrectangle($im, $n - $cut, $y, $n - 1, $y, $clear);
            imagefilledrectangle($im, 0, $n - 1 - $y, $cut - 1, $n - 1 - $y, $clear);
            imagefilledrectangle($im, $n - $cut, $n - 1 - $y, $n - 1, $n - 1 - $y, $clear);
        }

        imagealphablending($im, true);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = preg_match('/^#[0-9a-f]{6}$/i', $hex) ? $hex : '#0d9488';

        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function mix(array $a, array $b, float $t): array
    {
        return [
            (int) round($a[0] + ($b[0] - $a[0]) * $t),
            (int) round($a[1] + ($b[1] - $a[1]) * $t),
            (int) round($a[2] + ($b[2] - $a[2]) * $t),
        ];
    }
}
