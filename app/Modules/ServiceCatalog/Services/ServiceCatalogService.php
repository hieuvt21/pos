<?php

namespace App\Modules\ServiceCatalog\Services;

use App\Modules\Core\Support\Commission;
use App\Modules\Core\Support\Validity;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServicePackage;

/**
 * API công khai của module Dịch vụ (Bán hàng gọi qua lớp này, không đụng bảng/Model).
 * Trả mảng thuần. Dịch vụ không có đơn vị và tồn kho; số lượng trên hóa đơn là số lần (số nguyên).
 * Khi bán, Bán hàng lưu bản chụp tên, giá, hoa hồng vào dòng hóa đơn; hoa hồng của dòng = `commission` × số lượng.
 */
class ServiceCatalogService
{
    /**
     * Một dịch vụ (kể cả đã xóa mềm, để xem lại hóa đơn cũ). Null nếu không có.
     *
     * @return array{id: int, code: string, name: string, category_id: ?int, category: ?string, price: float, commission_type: string, commission_value: float, commission: float, note: ?string, is_active: bool}|null
     */
    public function find(int $id): ?array
    {
        $service = Service::withTrashed()->with('category:id,name')->find($id);

        return $service ? $this->toArray($service) : null;
    }

    /** Dịch vụ đang bán và chưa xóa (để Bán hàng chốt dòng hóa đơn). Null nếu đã xóa hoặc ngừng bán. */
    public function findSellable(int $id): ?array
    {
        return $this->sellables([$id])[$id] ?? null;
    }

    /** Nhiều dịch vụ đang bán theo id, lấy một lần (dịch vụ đã xóa hoặc ngừng bán thì không có trong kết quả). @param list<int> $ids @return array<int, array> */
    public function sellables(array $ids): array
    {
        return $ids === [] ? [] : Service::with('category:id,name')->where('is_active', true)->whereIn('id', array_unique($ids))->get()
            ->mapWithKeys(fn (Service $s) => [$s->id => $this->toArray($s)])->all();
    }

    /**
     * Tìm dịch vụ theo tên hoặc mã (màn bán hàng). Mặc định chỉ lấy dịch vụ đang bán.
     *
     * @return list<array>
     */
    public function search(string $query = '', ?int $categoryId = null, bool $onlyActive = true, int $limit = 30): array
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($query)).'%';

        return Service::query()
            ->with('category:id,name')
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->when(trim($query) !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)))
            ->when($categoryId, fn ($q) => $q->where('service_category_id', $categoryId))
            ->orderBy('name')
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (Service $s) => $this->toArray($s))
            ->all();
    }

    /**
     * Danh mục dịch vụ của nhiều dịch vụ (kể cả đã xóa mềm), cho báo cáo theo danh mục.
     *
     * @param  list<int>  $ids
     * @return array<int, array{id: ?int, name: ?string}> [service_id => danh mục]
     */
    public function categoriesOf(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        return Service::withTrashed()->with('category:id,name')->whereIn('id', $ids)->get(['id', 'service_category_id'])
            ->mapWithKeys(fn (Service $s) => [$s->id => ['id' => $s->service_category_id, 'name' => $s->category?->name]])
            ->all();
    }

    /**
     * Một combo / liệu trình (kể cả đã xóa mềm). Null nếu không có. Xem `packageArray` để biết các khóa.
     */
    public function findPackage(int $id): ?array
    {
        return $this->packages([$id])[$id] ?? null;
    }

    /** Nhiều combo / liệu trình theo id (kể cả đã xóa mềm), lấy một lần. @param list<int> $ids @return array<int, array> */
    public function packages(array $ids): array
    {
        return $ids === [] ? [] : ServicePackage::withTrashed()->with(['category:id,name', 'items.service'])->whereIn('id', array_unique($ids))->get()
            ->mapWithKeys(fn (ServicePackage $p) => [$p->id => $this->packageArray($p)])->all();
    }

    /**
     * Loại của từng mẫu gói (kể cả mẫu đã xóa), để hiện nhãn Combo / Liệu trình.
     *
     * @param  list<int|null>  $ids
     * @return array<int, string> [id mẫu => 'combo' | 'course']
     */
    public function packageTypes(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids === [] ? [] : ServicePackage::withTrashed()->whereIn('id', $ids)->pluck('type', 'id')->all();
    }

    /** Id mọi mẫu gói thuộc một loại, kể cả mẫu đã xóa. @return list<int> */
    public function packageIds(string $type): array
    {
        return ServicePackage::withTrashed()->where('type', $type)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Thời gian gợi ý hẹn khách quay lại (sau mỗi lần dùng) của các combo / liệu trình (kể cả đã xóa mềm), theo id:
     * `qty` + `unit` ('month' | 'day', xem Core\Support\Validity). Gói không đặt nhắc lại thì không có trong kết quả.
     *
     * @param  array<int|null>  $ids
     * @return array<int, array{qty: int, unit: string}>
     */
    public function reminders(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        return ServicePackage::withTrashed()->whereIn('id', $ids)
            ->where(fn ($q) => $q->whereNotNull('remind_after_months')->orWhereNotNull('remind_after_days'))
            ->get(['id', 'remind_after_days', 'remind_after_months'])
            ->mapWithKeys(fn (ServicePackage $p) => [$p->id => self::remind($p)])
            ->all();
    }

    /** Nhắc lại của một mẫu gói: theo tháng nếu có, không thì theo ngày; null nếu không đặt. */
    private static function remind(ServicePackage $p): ?array
    {
        if ($p->remind_after_months) {
            return ['qty' => $p->remind_after_months, 'unit' => Validity::MONTH];
        }

        return $p->remind_after_days ? ['qty' => $p->remind_after_days, 'unit' => Validity::DAY] : null;
    }

    /**
     * Tìm combo / liệu trình theo tên hoặc mã. `$type` = 'combo' | 'course' | null (cả hai). Mặc định chỉ gói đang bán.
     *
     * @return list<array>
     */
    public function searchPackages(string $query = '', ?string $type = null, bool $onlyActive = true, int $limit = 30): array
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($query)).'%';

        return ServicePackage::query()
            ->with(['category:id,name', 'items.service'])
            ->when($type !== null, fn ($q) => $q->where('type', $type))
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->when(trim($query) !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)))
            ->orderBy('name')
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (ServicePackage $p) => $this->packageArray($p))
            ->all();
    }

    /**
     * Mảng thuần của một gói. Hoa hồng không lưu mà tính từ giá và định mức:
     *  - `sale_commission`: hoa hồng người bán gói (trên giá gói).
     *  - mỗi dòng `items[].commission`: hoa hồng người thực hiện cho MỘT lần dùng dịch vụ đó (định mức chung hoặc riêng, tính trên giá lẻ của dịch vụ).
     * `quantity` null = không giới hạn số lần. `retail_total` = tổng giá lẻ (null nếu có dòng không giới hạn số lần).
     * Hạn sử dụng tính từ ngày mua: `validity_months` (theo tháng) hoặc `validity_days` (theo ngày), cả hai null = không hạn;
     * `validity_label` là chữ sẵn để hiện ("1 tháng" / "30 ngày" / null). Bảo hành sau khi dùng hết gói: `warranty_months` HOẶC
     * `warranty_days` (`warranty_label`); nhắc khách quay lại sau mỗi lần dùng: `remind_after_months` HOẶC `remind_after_days` (`remind_label`).
     * Quan hệ `items.service` cần được nạp sẵn (with) để tránh truy vấn lặp.
     */
    public function packageArray(ServicePackage $p): array
    {
        $items = $p->items->map(function ($item) use ($p) {
            [$type, $value] = $p->usageQuota($item);
            $service = $item->service;
            $price = (float) ($service?->price ?? 0);

            return [
                'service_id' => $item->service_id,
                'service_code' => $service?->code,
                'service_name' => $service?->name,
                'service_price' => $price,
                'service_active' => (bool) ($service && $service->is_active && ! $service->trashed()),
                'quantity' => $item->quantity,
                'commission_type' => $type,
                'commission_value' => $value,
                'commission' => Commission::amount($type, $value, $price),
            ];
        })->values();

        $unlimited = $items->contains(fn (array $i) => $i['quantity'] === null);

        return [
            'id' => $p->id,
            'code' => $p->code,
            'type' => $p->type,
            'name' => $p->name,
            'category_id' => $p->service_category_id,
            'category' => $p->category?->name,
            'price' => $p->price,
            'validity_days' => $p->validity_days,
            'validity_months' => $p->validity_months,
            'validity_label' => Validity::label($p->validity_days, $p->validity_months),
            'warranty_days' => $p->warranty_days,
            'warranty_months' => $p->warranty_months,
            'warranty_label' => Validity::label($p->warranty_days, $p->warranty_months),
            'remind_after_days' => $p->remind_after_days,
            'remind_after_months' => $p->remind_after_months,
            'remind_label' => Validity::label($p->remind_after_days, $p->remind_after_months),
            'sale_commission_type' => $p->sale_commission_type,
            'sale_commission_value' => $p->sale_commission_value,
            'sale_commission' => $p->sale_commission,
            'usage_commission_mode' => $p->usage_commission_mode,
            'usage_commission_type' => $p->usage_commission_type,
            'usage_commission_value' => $p->usage_commission_value,
            'note' => $p->note,
            'image_url' => $p->image_url,
            'is_active' => $p->is_active,
            'deleted' => $p->trashed(),
            'retail_total' => $unlimited ? null : (float) $items->sum(fn (array $i) => $i['service_price'] * $i['quantity']),
            'items' => $items->all(),
        ];
    }

    private function toArray(Service $s): array
    {
        return [
            'id' => $s->id,
            'code' => $s->code,
            'name' => $s->name,
            'category_id' => $s->service_category_id,
            'category' => $s->category?->name,
            'price' => $s->price,
            'commission_type' => $s->commission_type,
            'commission_value' => $s->commission_value,
            'commission' => $s->commission,
            'note' => $s->note,
            'image_url' => $s->image_url,
            'is_active' => $s->is_active,
        ];
    }
}
