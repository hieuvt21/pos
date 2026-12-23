<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    /** Màu chủ đề có sẵn (tên bảng màu của PrimeVue Aura). Ngoài ra còn 'custom' = màu tự chọn theo mã màu. */
    public const THEMES = [
        'teal', 'emerald', 'green', 'lime', 'cyan', 'sky', 'blue', 'indigo', 'violet',
        'purple', 'fuchsia', 'pink', 'rose', 'red', 'orange', 'amber', 'slate',
    ];

    /** Độ dài tối đa của tên hiển thị trên thanh bên (dài hơn sẽ đẩy mất nút ghim). */
    public const SHOP_NAME_MAX = 12;

    /** Biểu tượng logo có sẵn. 'letter' = chữ cái đầu của tên cửa hàng. */
    public const LOGO_ICONS = [
        'letter', 'pi-shopping-bag', 'pi-shopping-cart', 'pi-box', 'pi-tag', 'pi-gift', 'pi-heart',
        'pi-star', 'pi-bolt', 'pi-building', 'pi-home', 'pi-bookmark', 'pi-sun',
    ];

    /** Màu đậm (mức 600) của từng chủ đề: thanh trạng thái và biểu tượng khi cài app lên màn hình chính. */
    public const THEME_COLORS = [
        'teal' => '#0d9488', 'emerald' => '#059669', 'green' => '#16a34a', 'lime' => '#65a30d', 'cyan' => '#0891b2',
        'sky' => '#0284c7', 'blue' => '#2563eb', 'indigo' => '#4f46e5', 'violet' => '#7c3aed', 'purple' => '#9333ea',
        'fuchsia' => '#c026d3', 'pink' => '#db2777', 'rose' => '#e11d48', 'red' => '#dc2626', 'orange' => '#ea580c',
        'amber' => '#d97706', 'slate' => '#475569',
    ];

    protected $fillable = ['key', 'value'];

    /** Toàn bộ cài đặt (có cache). Lỗi DB (chưa migrate) thì dùng giá trị mặc định. */
    public static function values(): array
    {
        try {
            return Cache::rememberForever('settings', fn () => static::query()->pluck('value', 'key')->all());
        } catch (\Throwable) {
            return [];
        }
    }

    public static function read(string $key, mixed $default = null): mixed
    {
        return static::values()[$key] ?? $default;
    }

    public static function write(array $data): void
    {
        foreach ($data as $key => $value) {
            static::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget('settings');
    }

    /** Đọc cài đặt dạng JSON, gộp với giá trị mặc định (chỉ gộp ở mức ngoài cùng). */
    public static function json(string $key, array $defaults): array
    {
        $raw = static::read($key);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($data) ? array_replace($defaults, $data) : $defaults;
    }

    public static function putJson(string $key, array $value): void
    {
        static::write([$key => json_encode($value, JSON_UNESCAPED_UNICODE)]);
    }

    /** Màu chủ đề dạng #rrggbb (chủ đề có sẵn lấy mức 600, tự chọn thì lấy đúng màu đã chọn). */
    public static function themeColor(): string
    {
        $b = static::branding();

        return $b['theme'] === 'custom' ? $b['theme_custom'] : (self::THEME_COLORS[$b['theme']] ?? '#0d9488');
    }

    /** Thông tin liên hệ của cửa hàng (in lên hóa đơn). */
    public static function storeInfo(): array
    {
        $info = static::json('store_info', [
            'name' => '',
            'address' => '',
            'phone' => '',
            'email' => '',
            'tax_code' => '',
            'owner' => '',
        ]);

        $logo = static::read('store_logo');
        $info['logo_url'] = $logo ? '/'.ltrim($logo, '/') : null;

        return $info;
    }

    /** Tiền tệ, làm tròn, thuế. Mặc định cho cửa hàng tạp hóa ở Việt Nam. */
    public static function finance(): array
    {
        return static::json('finance', [
            'currency_symbol' => '₫',
            'symbol_position' => 'after',   // before | after
            'number_format' => 'vi',        // vi: 1.234,5 | en: 1,234.5 | space: 1 234,5
            'decimals' => 0,
            'rounding_step' => 1,           // 1 = không làm tròn, 10, 100, 500, 1000
            'rounding_mode' => 'nearest',   // nearest | up | down
            'tax_enabled' => false,
            'tax_rates' => [0, 5, 8, 10],
            'tax_default_rate' => 10,
            'prices_include_tax' => true,
        ]);
    }

    /** Loại mặt hàng có ảnh mặc định (khóa setting `item_image_<loại>`). */
    public const ITEM_IMAGE_KINDS = ['product', 'service', 'combo', 'course'];

    /**
     * Ảnh mặc định theo loại mặt hàng: hiện khi mặt hàng chưa có ảnh riêng (màn POS...). Null = chưa đặt.
     *
     * @return array<string, ?string> [loại => URL ảnh]
     */
    public static function itemImages(): array
    {
        $out = [];
        foreach (self::ITEM_IMAGE_KINDS as $kind) {
            $path = static::read('item_image_'.$kind);
            $out[$kind] = is_string($path) && $path !== '' ? asset($path) : null;
        }

        return $out;
    }

    /** Các loại thiết bị bật / tắt được màu nền riêng (nhận biết ở resources/views/app.blade.php). */
    public const DEVICES = ['pc', 'tablet', 'phone'];

    /**
     * Màu nền có hiện trên từng loại thiết bị không (cả cửa hàng). Tắt thì nền xám nhạt trơn, không còn lớp màu phủ.
     *
     * @return array{pc: bool, tablet: bool, phone: bool}
     */
    public static function backgroundOn(): array
    {
        $saved = static::json('background_on', []);

        return array_map(fn (string $d) => (bool) ($saved[$d] ?? true), array_combine(self::DEVICES, self::DEVICES));
    }

    /** Thông tin thương hiệu cửa hàng, dùng chung cho mọi trang. */
    public static function branding(): array
    {
        $theme = static::read('theme', 'teal');
        $custom = static::read('theme_custom');
        $image = static::read('logo_image');

        return [
            'name' => static::read('shop_name', 'Pos'),
            'theme' => in_array($theme, [...self::THEMES, 'custom'], true) ? $theme : 'teal',
            'theme_custom' => is_string($custom) && preg_match('/^#[0-9a-f]{6}$/', $custom) ? $custom : '#0f766e',
            'logo' => [
                'type' => static::read('logo_type', 'icon'),
                'icon' => static::read('logo_icon', 'letter'),
                'image_url' => $image ? asset($image) : null,
            ],
            'background_on' => static::backgroundOn(),
        ];
    }
}
