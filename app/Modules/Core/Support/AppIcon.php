<?php

namespace App\Modules\Core\Support;

use GdImage;

/**
 * Vẽ biểu tượng PNG cho app cài lên màn hình chính (GD).
 * Nguồn: chữ cái đầu / biểu tượng PrimeIcons trên nền màu chủ đề, hoặc ảnh tải lên.
 * Kiểu: 'any' (bo góc, nền trong suốt ngoài góc), 'maskable' (tràn viền, hình nhỏ lại để Android cắt tròn),
 * 'apple' (tràn viền, không trong suốt; iPhone tự bo góc).
 * 'badge' (hình trắng trên nền trong suốt, Android dùng làm biểu tượng nhỏ của thông báo).
 * Tệp tạo một lần rồi dùng lại (storage/app/app-icons); đổi màu, chữ, ảnh thì tên tệp đổi theo.
 */
final class AppIcon
{
    public const VARIANTS = ['any', 'maskable', 'apple', 'badge'];

    public const SIZES = [180, 192, 512];

    private const VERSION = 1;

    private const SCALE = 3; // vẽ to gấp 3 rồi thu nhỏ cho mịn cạnh

    /** Mã ký tự trong font PrimeIcons (primeicons.css). */
    private const GLYPHS = [
        'pi-shopping-bag' => 0xEA03, 'pi-shopping-cart' => 0xEA04, 'pi-box' => 0xE934, 'pi-tag' => 0xEA38,
        'pi-gift' => 0xE99C, 'pi-heart' => 0xE9B0, 'pi-star' => 0xEA29, 'pi-bolt' => 0xE930,
        'pi-building' => 0xE937, 'pi-home' => 0xE9B3, 'pi-bookmark' => 0xE933, 'pi-sun' => 0xEA33,
        'pi-map-marker' => 0xE9CB,
    ];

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

        if ($source instanceof GdImage) {
            imagefilledrectangle($im, 0, 0, $n - 1, $n - 1, imagecolorallocate($im, 255, 255, 255));
            // maskable: thu nhỏ để không bị cắt khi Android bo tròn; còn lại phủ kín ô vuông
            self::placeImage($im, $source, $variant === 'maskable' ? 0.74 : 1.0);
        } elseif ($variant === 'badge') {
            imagealphablending($im, false);
            imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
            imagealphablending($im, true);
            self::glyph($im, $spec, 0.78);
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

        if ($glyph === 'letter' || ! isset(self::GLYPHS[$glyph])) {
            $char = mb_strtoupper(mb_substr(trim((string) ($spec['text'] ?? '')) ?: 'A', 0, 1));
            $font = self::font(mb_ord($char) <= 0xFF ? 'be-vietnam-pro-latin-700-normal' : 'be-vietnam-pro-vietnamese-700-normal', 'woff');
            $target = $ratio;
            $bold = false;
        } else {
            $char = mb_chr(self::GLYPHS[$glyph]);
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
