<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\StockReader;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductComponent;
use App\Modules\Catalog\Models\ProductOption;
use App\Modules\Core\Support\Features;
use Illuminate\Support\Collection;

/**
 * Kiểm tra và lưu công thức của sản phẩm ghép (form Sản phẩm ghép). Trường `assembly` gửi lên dạng chuỗi JSON (form có ảnh nên
 * gửi multipart, nhiều linh kiện sẽ vượt giới hạn số trường của PHP) hoặc mảng, cấu trúc như Support\Assembly:
 *   {components: [{product_id, qty}], groups: [{id?, name, multiple, required, options: [{id?, name, price, is_default, components}]}]}
 */
class AssemblyForm
{
    private const MAX_GROUPS = 10;

    private const MAX_OPTIONS = 20;

    private const MAX_COMPONENTS = 30;

    /** @var array<string, string> khóa lỗi (assembly.groups.0.name...) => câu báo lỗi */
    private array $errors = [];

    /** @var Collection<int, Product> sản phẩm được dùng làm linh kiện, khóa theo id */
    private Collection $parts;

    /**
     * Làm sạch và kiểm tra công thức.
     *
     * @return array{0: array{components: list<array>, groups: list<array>}, 1: array<string, string>} [công thức, lỗi]
     */
    public function check(mixed $input, ?Product $product = null): array
    {
        $this->errors = [];
        $input = is_string($input) ? json_decode($input, true) : $input;
        $input = is_array($input) ? $input : [];
        $groups = $this->rows($input['groups'] ?? null);

        $ids = array_column($this->rows($input['components'] ?? null), 'product_id');
        foreach ($groups as $g) {
            foreach ($this->rows($g['options'] ?? null) as $o) {
                array_push($ids, ...array_column($this->rows($o['components'] ?? null), 'product_id'));
            }
        }
        $ids = array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))));
        $this->parts = Product::with('unit:id,name,allow_decimal')->whereIn('id', $ids)->get()->keyBy('id');

        if (count($groups) > self::MAX_GROUPS) {
            $this->errors['assembly'] = 'Tối đa '.self::MAX_GROUPS.' nhóm lựa chọn.';
        }

        $clean = ['components' => $this->components($input['components'] ?? null, 'assembly.components', $product), 'groups' => []];
        $names = [];
        foreach (array_slice($groups, 0, self::MAX_GROUPS) as $i => $g) {
            $key = "assembly.groups.$i";
            $clean['groups'][] = [
                'id' => (int) ($g['id'] ?? 0),
                'name' => $this->name($g['name'] ?? null, "$key.name", 'Nhập tên nhóm, ví dụ: Loại cột.', $names),
                'multiple' => $multiple = $this->bool($g['multiple'] ?? false),
                'required' => $this->bool($g['required'] ?? false),
                'options' => $this->options($g['options'] ?? null, $key, $multiple, $product),
            ];
        }

        $hasPart = $clean['components'] !== [] || collect($clean['groups'])->contains(
            fn (array $g) => collect($g['options'])->contains(fn (array $o) => $o['components'] !== []));
        if (! $hasPart && $this->errors === []) {
            $this->errors['assembly'] = 'Thêm ít nhất một linh kiện để biết trừ kho những gì.';
        }

        return [$clean, $this->errors];
    }

    /** Vì sao sản phẩm đang có không chuyển sang sản phẩm ghép được, null = được. */
    public function blocked(Product $product): ?string
    {
        if ($used = $this->usedIn($product->id)) {
            return 'Sản phẩm này đang là linh kiện của '.$this->quoted($used).' nên không thể là sản phẩm ghép.';
        }
        if ($product->track_stock && app()->bound(StockReader::class)) {
            $onHand = app(StockReader::class)->onHandMany([$product->id])[$product->id] ?? 0.0;
            if ($onHand != 0.0) {
                return 'Sản phẩm này còn tồn '.rtrim(rtrim(number_format($onHand, 3, ',', '.'), '0'), ',').' trong kho. Hãy đưa tồn về 0 (xuất kho hoặc kiểm kho) trước khi chuyển sang sản phẩm ghép.';
            }
        }

        return null;
    }

    /** Vì sao không xóa được sản phẩm, null = xóa được. */
    public function undeletable(Product $product): ?string
    {
        $used = $this->usedIn($product->id);

        if (! $used) {
            return null;
        }

        return 'Không thể xóa: sản phẩm này đang là linh kiện của '.$this->quoted($used).'.'
            .(Features::on(Features::ASSEMBLED) ? '' : ' Tính năng Sản phẩm ghép đang tắt, bật lại để sửa.');
    }

    /** Hỏi lại trước khi tắt tính năng (khóa `in_use` ở module.php). @return array<string, int> */
    public static function inUse(): array
    {
        return ['sản phẩm ghép' => Product::where('is_assembled', true)->where('is_active', true)->count()];
    }

    /**
     * Tên các sản phẩm ghép đang dùng những linh kiện này.
     *
     * @param  list<int>  $ids
     * @return array<int, list<string>> [id linh kiện => tên các sản phẩm ghép]
     */
    public function usage(array $ids): array
    {
        return ProductComponent::query()
            ->join('products', 'products.id', '=', 'product_components.product_id')
            ->whereNull('products.deleted_at')
            ->whereIn('product_components.component_id', $ids)
            ->orderBy('products.name')
            ->distinct()
            ->get(['product_components.component_id', 'products.name'])
            ->groupBy('component_id')
            ->map(fn ($rows) => $rows->pluck('name')->all())
            ->all();
    }

    /** Ghi công thức đã kiểm tra. Nhóm và lựa chọn cũ giữ nguyên id (đơn chờ ở màn Bán hàng nhớ theo id). */
    public function save(Product $product, array $recipe): void
    {
        $product->components()->delete();
        $oldGroups = $product->optionGroups()->with('options')->get()->keyBy('id');
        $keep = [];
        $position = 0;
        $this->saveComponents($product, null, $recipe['components'], $position);

        foreach ($recipe['groups'] as $gi => $g) {
            $attrs = ['name' => $g['name'], 'multiple' => $g['multiple'], 'required' => $g['required'], 'position' => $gi];
            $group = $oldGroups->get($g['id']);
            $group ? $group->update($attrs) : $group = $product->optionGroups()->create($attrs);
            $keep[] = $group->id;

            $oldOptions = $oldGroups->has($group->id) ? $group->options->keyBy('id') : collect();
            $keepOptions = [];
            foreach ($g['options'] as $oi => $o) {
                $attrs = ['name' => $o['name'], 'price' => $o['price'], 'is_default' => $o['is_default'], 'position' => $oi];
                /** @var ProductOption|null $option */
                $option = $oldOptions->get($o['id']);
                $option ? $option->update($attrs) : $option = $group->options()->create($attrs);
                $keepOptions[] = $option->id;
                $this->saveComponents($product, $option->id, $o['components'], $position);
            }
            $group->options()->whereNotIn('id', $keepOptions)->delete();
        }
        $product->optionGroups()->whereNotIn('id', $keep)->delete();
    }

    /* ------------------------------------------------------------------ */

    private function saveComponents(Product $product, ?int $optionId, array $rows, int &$position): void
    {
        foreach ($rows as $row) {
            $product->components()->create(['option_id' => $optionId, 'component_id' => $row['product_id'], 'qty' => $row['qty'], 'position' => $position++]);
        }
    }

    /** @return list<array> */
    private function options(mixed $rows, string $key, bool $multiple, ?Product $product): array
    {
        $rows = $this->rows($rows);
        if ($rows === []) {
            $this->errors["$key.options"] = 'Thêm ít nhất một lựa chọn.';
        } elseif (count($rows) > self::MAX_OPTIONS) {
            $this->errors["$key.options"] = 'Một nhóm tối đa '.self::MAX_OPTIONS.' lựa chọn.';
        }

        $out = [];
        $names = [];
        $hasDefault = false;
        foreach (array_slice($rows, 0, self::MAX_OPTIONS) as $i => $o) {
            $at = "$key.options.$i";
            $price = $o['price'] ?? null;
            if ($price === null || $price === '') {
                $price = 0;
            }
            if (! is_numeric($price) || (float) $price < 0 || (float) $price > 9999999999) {
                $this->errors["$at.price"] = 'Giá cộng thêm phải là số không âm.';
                $price = 0;
            }
            // Nhóm chỉ chọn một thì chỉ một lựa chọn được chọn sẵn
            $default = $this->bool($o['is_default'] ?? false) && ($multiple || ! $hasDefault);
            $hasDefault = $hasDefault || $default;

            $out[] = [
                'id' => (int) ($o['id'] ?? 0),
                'name' => $this->name($o['name'] ?? null, "$at.name", 'Nhập tên lựa chọn.', $names),
                'price' => round((float) $price, 2),
                'is_default' => $default,
                'components' => $this->components($o['components'] ?? null, "$at.components", $product),
            ];
        }

        return $out;
    }

    /** @return list<array{product_id: int, qty: float}> */
    private function components(mixed $rows, string $key, ?Product $product): array
    {
        $rows = $this->rows($rows);
        if (count($rows) > self::MAX_COMPONENTS) {
            $this->errors[$key] = 'Tối đa '.self::MAX_COMPONENTS.' linh kiện.';
        }

        $out = [];
        foreach (array_slice($rows, 0, self::MAX_COMPONENTS) as $i => $row) {
            $id = (int) ($row['product_id'] ?? 0);
            $part = $this->parts->get($id);
            $qty = $row['qty'] ?? null;

            $error = match (true) {
                ! $part => 'Chọn linh kiện.',
                $product && $id === $product->id => 'Không thể dùng chính sản phẩm này làm linh kiện.',
                $part->is_assembled => '«'.$part->name.'» là sản phẩm ghép, không dùng làm linh kiện được.',
                isset($out[$id]) => '«'.$part->name.'» đã có ở trên, hãy tăng số lượng.',
                ! is_numeric($qty) || (float) $qty <= 0 => 'Số lượng phải lớn hơn 0.',
                (float) $qty > 999999 => 'Số lượng quá lớn.',
                abs((float) $qty - round((float) $qty, 3)) > 1e-9 => 'Số lượng tối đa 3 chữ số thập phân.',
                ! $part->unit?->allow_decimal && floor((float) $qty) != (float) $qty => 'Đơn vị '.($part->unit?->name ?? 'tính').' không cho phép số lượng lẻ.',
                default => null,
            };
            if ($error) {
                $this->errors["$key.$i"] = $error;

                continue;
            }
            $out[$id] = ['product_id' => $id, 'qty' => round((float) $qty, 3)];
        }

        return array_values($out);
    }

    /** @param  array<string, true>  $seen  tên đã dùng trong cùng nhóm */
    private function name(mixed $value, string $key, string $required, array &$seen): string
    {
        $name = is_scalar($value) ? trim((string) $value) : '';
        $lower = mb_strtolower($name);
        if ($name === '') {
            $this->errors[$key] = $required;
        } elseif (mb_strlen($name) > 100) {
            $this->errors[$key] = 'Tên tối đa 100 ký tự.';
        } elseif (isset($seen[$lower])) {
            $this->errors[$key] = 'Tên này đã dùng ở trên.';
        }
        $seen[$lower] = true;

        return $name;
    }

    /** @return list<array> */
    private function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    private function bool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /** @return list<string> */
    private function usedIn(int $productId): array
    {
        return $this->usage([$productId])[$productId] ?? [];
    }

    /** @param list<string> $names */
    private function quoted(array $names): string
    {
        $more = count($names) - 2;

        return implode(', ', array_map(fn (string $n) => '«'.$n.'»', array_slice($names, 0, 2))).($more > 0 ? " và $more sản phẩm khác" : '');
    }
}
