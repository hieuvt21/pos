<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Exceptions\AssemblyException;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductComponent;
use App\Modules\Catalog\Models\ProductOption;
use App\Modules\Catalog\Models\ProductOptionGroup;
use Illuminate\Database\Eloquent\Collection;

/**
 * Công thức của sản phẩm ghép (chỉ tính toán, không ghi gì). Dạng mảng thuần:
 *   ['components' => [linh kiện...],                      // bộ nào cũng có
 *    'groups' => [['id', 'name', 'multiple', 'required',
 *                  'options' => [['id', 'name', 'price', 'is_default', 'components' => [linh kiện...]]]]]]
 * Linh kiện: ['product_id', 'code', 'name', 'unit', 'allow_decimal', 'track_stock', 'qty' (cho một bộ), 'cost_price'].
 */
final class Assembly
{
    /** Nạp sẵn công thức cho các sản phẩm ghép trong danh sách (không có sản phẩm ghép thì không truy vấn gì). @param Collection<int, Product> $products */
    public static function load(Collection $products): void
    {
        $products->where('is_assembled', true)
            ->loadMissing(['optionGroups.options', 'components.component:id,code,name,unit_id,track_stock,cost_price,deleted_at', 'components.component.unit:id,name,allow_decimal']);
    }

    /** @return array{components: list<array>, groups: list<array>}|null null = sản phẩm thường */
    public static function toArray(Product $product): ?array
    {
        if (! $product->is_assembled) {
            return null;
        }
        self::load(new Collection([$product]));
        $parts = $product->components->map(fn (ProductComponent $c) => ['option_id' => $c->option_id] + self::component($c));
        $of = fn (?int $optionId) => $parts->where('option_id', $optionId)
            ->map(fn (array $c) => array_diff_key($c, ['option_id' => true]))->values()->all();

        return [
            'components' => $of(null),
            'groups' => $product->optionGroups->map(fn (ProductOptionGroup $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'multiple' => $g->multiple,
                'required' => $g->required,
                'options' => $g->options->map(fn (ProductOption $o) => [
                    'id' => $o->id,
                    'name' => $o->name,
                    'price' => $o->price,
                    'is_default' => $o->is_default,
                    'components' => $of($o->id),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * Áp các lựa chọn của khách vào công thức.
     *
     * @param  mixed  $optionIds  id các lựa chọn; null = chưa chọn gì, dùng lựa chọn mặc định
     * @return array{price: float, options: list<array{group: string, name: string, price: float}>, components: list<array>} tiền cộng thêm, lựa chọn, linh kiện của một bộ (đã gộp theo sản phẩm)
     *
     * @throws AssemblyException lựa chọn không còn, thiếu nhóm bắt buộc, hoặc chọn hai ở nhóm chỉ được một
     */
    public static function pick(array $assembly, mixed $optionIds): array
    {
        $wanted = is_array($optionIds) ? array_flip(array_map('intval', array_filter($optionIds, 'is_numeric'))) : null;
        $price = 0.0;
        $options = [];
        $components = $assembly['components'];

        foreach ($assembly['groups'] as $group) {
            $picked = array_values(array_filter($group['options'], fn (array $o) => $wanted === null ? $o['is_default'] : isset($wanted[$o['id']])));
            if ($wanted === null && ! $group['multiple']) {
                $picked = array_slice($picked, 0, 1);
            }
            if ($picked === [] && $group['required']) {
                throw new AssemblyException('Hãy chọn '.$group['name'].'.');
            }
            if (count($picked) > 1 && ! $group['multiple']) {
                throw new AssemblyException($group['name'].': chỉ chọn một.');
            }
            foreach ($picked as $o) {
                unset($wanted[$o['id']]);
                $price += $o['price'];
                $options[] = ['group' => $group['name'], 'name' => $o['name'], 'price' => (float) $o['price']];
                array_push($components, ...$o['components']);
            }
        }
        if ($wanted) { // còn id không thuộc sản phẩm: công thức vừa được sửa
            throw new AssemblyException('Lựa chọn của sản phẩm này vừa thay đổi. Hãy chọn lại.');
        }

        return ['price' => round($price, 2), 'options' => $options, 'components' => self::merge($components)];
    }

    /** Tiền cộng thêm ít nhất của một bộ hợp lệ (nhóm bắt buộc lấy lựa chọn rẻ nhất). */
    public static function minExtra(array $assembly): float
    {
        $extra = 0.0;
        foreach ($assembly['groups'] as $group) {
            if ($group['required'] && $group['options'] !== []) {
                $extra += min(array_column($group['options'], 'price'));
            }
        }

        return round($extra, 2);
    }

    /**
     * Còn ghép được bao nhiêu bộ với tồn kho hiện tại, tính theo lựa chọn còn nhiều hàng nhất ở mỗi nhóm bắt buộc.
     * Null = không linh kiện nào quản lý tồn kho.
     *
     * @param  array<int, float>  $onHand  [product_id => tồn]
     */
    public static function buildable(array $assembly, array $onHand): ?int
    {
        $limits = [self::sets($assembly['components'], $onHand)];
        foreach ($assembly['groups'] as $group) {
            if (! $group['required'] || $group['options'] === []) {
                continue;
            }
            $best = 0;
            foreach ($group['options'] as $o) {
                $sets = self::sets([...$assembly['components'], ...$o['components']], $onHand);
                $best = $sets === null || $best === null ? null : max($best, $sets);
            }
            $limits[] = $best;
        }
        $limits = array_filter($limits, fn (?int $n) => $n !== null);

        return $limits === [] ? null : min($limits);
    }

    /** Id mọi linh kiện của công thức. @return list<int> */
    public static function productIds(array $assembly): array
    {
        $rows = $assembly['components'];
        foreach ($assembly['groups'] as $group) {
            foreach ($group['options'] as $o) {
                array_push($rows, ...$o['components']);
            }
        }

        return array_values(array_unique(array_column($rows, 'product_id')));
    }

    /** Đi qua từng linh kiện của công thức để thêm / bớt thông tin (vd. bỏ giá vốn, gắn số tồn). */
    public static function mapComponents(array $assembly, callable $fn): array
    {
        $assembly['components'] = array_map($fn, $assembly['components']);
        foreach ($assembly['groups'] as &$group) {
            foreach ($group['options'] as &$option) {
                $option['components'] = array_map($fn, $option['components']);
            }
            unset($option);
        }

        return $assembly;
    }

    /** Số bộ ghép được từ một nhóm linh kiện, null = không linh kiện nào quản lý tồn. */
    private static function sets(array $components, array $onHand): ?int
    {
        $sets = null;
        foreach (self::merge($components) as $c) {
            if ($c['track_stock'] && $c['qty'] > 0) {
                $n = (int) floor(max(0.0, (float) ($onHand[$c['product_id']] ?? 0)) / $c['qty'] + 1e-9);
                $sets = $sets === null ? $n : min($sets, $n);
            }
        }

        return $sets;
    }

    /** Gộp linh kiện trùng nhau (vd. cả cột và van đều kèm một rắc co). @param list<array> $components @return list<array> */
    private static function merge(array $components): array
    {
        $out = [];
        foreach ($components as $c) {
            if (isset($out[$c['product_id']])) {
                $out[$c['product_id']]['qty'] = round($out[$c['product_id']]['qty'] + $c['qty'], 3);
            } else {
                $out[$c['product_id']] = $c;
            }
        }

        return array_values($out);
    }

    /** @return array<string, mixed> */
    private static function component(ProductComponent $c): array
    {
        $p = $c->component;

        return [
            'product_id' => $c->component_id,
            'code' => $p?->code,
            'name' => (string) $p?->name,
            'unit' => $p?->unit?->name,
            'allow_decimal' => (bool) $p?->unit?->allow_decimal,
            'track_stock' => (bool) $p?->track_stock,
            'qty' => $c->qty,
            'cost_price' => (float) $p?->cost_price,
        ];
    }
}
