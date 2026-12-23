<?php

namespace App\Modules\Portal\Services;

use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Core\Support\CustomerTiers;
use App\Modules\Core\Support\Features;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Packages\Services\PackageActivity;
use App\Modules\Packages\Services\PackageService;

/**
 * Dữ liệu cho các trang của khách. Chỉ chép ra những khóa khách được xem: không ghi chú nội bộ, hoa hồng, nhân viên, lý do hủy.
 * Thêm khóa mới thì phải ghi rõ ở đây, không trả nguyên mảng của module khác.
 */
class CustomerPortal
{
    private const DEBT_LABELS = ['charge' => 'Ghi nợ', 'payment' => 'Đã trả', 'adjust' => 'Điều chỉnh'];

    /** Gói xếp theo: còn dùng, đang bảo hành, rồi các gói đã xong. */
    private const PACKAGE_ORDER = ['active' => 0, 'warranty' => 1];

    public function __construct(
        private readonly CustomerService $customers,
        private readonly PackageService $packages,
        private readonly PackageActivity $activity,
        private readonly AppointmentService $appointments,
    ) {}

    /** @return array<string, mixed> */
    public function profile(Customer $c): array
    {
        return [
            'code' => $c->code,
            'name' => $c->name,
            'phone' => $c->phone,
            'avatar_url' => $c->avatar_url,
            'birthday' => $c->birth_date?->format('d/m/Y') ?? ($c->birth_year ? 'Năm '.$c->birth_year : null),
            'address' => $c->address,
            'total_spent' => (float) $c->total_spent,
            'debt' => (float) $c->debt_balance,
            'tier' => CustomerTiers::for($c->total_spent),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function upcoming(int $customerId): array
    {
        return Features::on('appointments') ? $this->appointments->upcomingForCustomer($customerId) : [];
    }

    /**
     * Combo, liệu trình của khách: số buổi còn, hạn dùng, các lần đã dùng.
     *
     * @param  bool  $activeOnly  chỉ gói còn dùng được hoặc đang bảo hành, không kèm các lần dùng (trang chính)
     * @return list<array<string, mixed>>
     */
    public function packages(int $customerId, bool $activeOnly = false): array
    {
        if (! Features::on('packages')) {
            return [];
        }

        $rows = collect($this->packages->forCustomer($customerId))
            ->when($activeOnly, fn ($r) => $r->filter(fn (array $p) => isset(self::PACKAGE_ORDER[$p['status']])))
            ->sortBy(fn (array $p) => self::PACKAGE_ORDER[$p['status']] ?? 2)
            ->values();
        $uses = $activeOnly ? [] : $this->activity->forPackages($rows->pluck('id')->all());

        return $rows->map(fn (array $p) => [
            'id' => $p['id'],
            'code' => $p['code'],
            'type' => $p['type'],
            'name' => $p['name'],
            'status' => $p['status'],
            'status_label' => $p['status_label'],
            'price' => (float) $p['price'],
            'purchased_at' => $this->day($p['purchased_at']),
            'expires_on' => $this->day($p['expires_on']),
            'days_left' => $p['days_left'],
            'warranty_label' => $p['warranty_label'],
            'warranty_until' => $this->day($p['warranty_until']),
            'items' => array_map(fn (array $i) => [
                'name' => $i['service_name'],
                'total' => $i['total_qty'],
                'used' => $i['used_qty'],
                'remaining' => $i['remaining'],
                'unlimited' => $i['unlimited'],
            ], $p['items']),
            'uses' => array_map(fn (array $u) => [
                'key' => $u['key'],
                'title' => ($u['kind'] === 'warranty' ? 'Bảo hành ' : '').$u['service_name'].' '.$u['turn'],
                'date' => $this->day($u['happened_at'], 'H:i d/m/Y'),
                'left' => $u['left_text'],
            ], $uses[$p['id']]['uses'] ?? []),
        ])->all();
    }

    /** Sổ công nợ của khách, mới nhất trước. @return list<array<string, mixed>> */
    public function debtEntries(int $customerId): array
    {
        return array_map(fn (array $e) => [
            'id' => $e['id'],
            'label' => self::DEBT_LABELS[$e['type']] ?? 'Điều chỉnh',
            'amount' => (float) $e['amount'],
            'balance' => (float) $e['balance_after'],
            'date' => $this->day($e['created_at'], 'H:i d/m/Y'),
        ], $this->customers->debtEntries($customerId, 50));
    }

    private function day(?string $value, string $format = 'd/m/Y'): ?string
    {
        return $value ? date_create_immutable($value)->format($format) : null;
    }
}
