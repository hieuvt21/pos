<?php

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentItem;
use App\Modules\Appointments\Support\AppointmentCounter;
use App\Modules\Appointments\Support\AppointmentNotices;
use App\Modules\Core\Support\DocumentNumber;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Packages\Services\PackageService;
use App\Modules\ServiceCatalog\Services\ServiceCatalogService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * API công khai của module Lịch hẹn (module Portal gọi lại lớp này khi khách yêu cầu đặt lịch và khi duyệt yêu cầu).
 *
 * Lịch hẹn = khách + ngày (bắt buộc) + giờ (tùy chọn) + một hoặc nhiều dịch vụ. Không có nhân viên, không có thời lượng.
 * Dịch vụ có thể là dịch vụ lẻ hoặc dịch vụ còn buổi trong combo / liệu trình khách đang có (gắn `customer_package_id`).
 * Trạng thái lưu: booked (chờ đến) | arrived (đã đến) | cancelled (đã hủy). "Lỡ hẹn" tính khi đọc.
 * Lịch còn chờ đến thì sửa được; đã đến / đã hủy thì chỉ "mở lại" về chờ đến.
 */
class AppointmentService
{
    public const MAX_ITEMS = 20;

    /** Đặt trước tối đa bấy nhiêu ngày. */
    public const MAX_DAYS_AHEAD = 730;

    public function __construct(
        private readonly CustomerService $customers,
        private readonly ServiceCatalogService $catalog,
        private readonly PackageService $packages,
    ) {}

    /**
     * Lịch của một ngày: có giờ xếp theo giờ, chưa hẹn giờ xếp cuối.
     *
     * @return list<array>
     */
    public function forDate(CarbonInterface $date): array
    {
        $rows = Appointment::query()
            ->where('date', $date->toDateString())
            ->with('items')
            ->orderByRaw('time is null')->orderBy('time')->orderBy('id')
            ->get();

        return $this->present($rows);
    }

    /**
     * Số lịch (không tính lịch đã hủy) từng ngày trong tháng, để đánh dấu trên lịch tháng.
     *
     * @return array<string, int> 'Y-m-d' => số lịch
     */
    public function monthCounts(int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, $month, 1)->startOfDay();

        return Appointment::query()
            ->where('date', '>=', $start->toDateString())->where('date', '<', $start->addMonth()->toDateString())
            ->where('status', '!=', Appointment::CANCELLED)
            ->get(['date'])
            ->countBy(fn (Appointment $a) => $a->date->toDateString())
            ->all();
    }

    /**
     * Lịch sắp tới (từ hôm nay, còn chờ đến) của một khách.
     *
     * @return list<array{id: int, code: string, date: string, time: ?string, services: string}>
     */
    public function upcomingForCustomer(int $customerId, ?int $exceptId = null, int $limit = 5): array
    {
        return Appointment::query()
            ->where('customer_id', $customerId)
            ->where('status', Appointment::BOOKED)
            ->where('date', '>=', now()->toDateString())
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->with('items')
            ->orderBy('date')->orderByRaw('time is null')->orderBy('time')
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'code' => $a->code,
                'date' => $a->date->toDateString(),
                'time' => $a->timeLabel(),
                'services' => $a->items->pluck('service_name')->implode(', '),
            ])->all();
    }

    /**
     * Lịch hẹn của một khách cho chính khách xem (module Portal), mới nhất trước. Không trả ghi chú, lý do hủy, nhân viên.
     *
     * @return list<array{id: int, code: string, date: string, time: ?string, status: string, status_label: string, services: string}>
     */
    public function forCustomer(int $customerId, int $limit = 30): array
    {
        return Appointment::query()
            ->where('customer_id', $customerId)
            ->with('items')
            ->orderByDesc('date')->orderByDesc('time')->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'code' => $a->code,
                'date' => $a->date->toDateString(),
                'time' => $a->timeLabel(),
                'status' => $a->status(),
                'status_label' => Appointment::STATUS_LABELS[$a->status()],
                'services' => $a->items->pluck('service_name')->implode(', '),
            ])->all();
    }

    /**
     * Ngày giờ của các lịch theo id.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{date: string, time: ?string}>
     */
    public function times(array $ids): array
    {
        return $ids === [] ? [] : Appointment::whereIn('id', $ids)->get(['id', 'date', 'time'])
            ->mapWithKeys(fn (Appointment $a) => [$a->id => ['date' => $a->date->toDateString(), 'time' => $a->timeLabel()]])->all();
    }

    /**
     * Kiểm tra yêu cầu đặt lịch của khách (chưa tạo lịch): ngày giờ chưa qua, dịch vụ lấy từ gói còn dùng được của đúng khách.
     * Trả các dịch vụ kèm tên đã chụp; `$items` trống thì trả rỗng (khách chỉ viết ghi chú).
     *
     * @return list<array{service_id: int, service_name: string, customer_package_id: ?int, package_name: ?string, position: int}>
     *
     * @throws ValidationException
     */
    public function checkRequest(int $customerId, string $date, ?string $time, array $items, int $maxDaysAhead): array
    {
        $date = $this->checkDate($date);
        if ($date > CarbonImmutable::today()->addDays($maxDaysAhead)->toDateString()) {
            throw ValidationException::withMessages(['date' => "Chỉ đặt trước tối đa {$maxDaysAhead} ngày."]);
        }
        if ($time && $date === now()->toDateString() && $time <= now()->format('H:i')) {
            throw ValidationException::withMessages(['time' => 'Giờ này đã qua. Hãy chọn giờ khác hoặc ngày khác.']);
        }

        return $items === [] ? [] : $this->resolveItems($customerId, $items, [], $date);
    }

    /**
     * Combo / liệu trình còn dùng được của khách, chỉ các dịch vụ còn buổi: để chọn nhanh khi đặt lịch.
     *
     * `expires_on`: ngày hết hạn 'Y-m-d' (null = không hạn); lịch dùng gói phải hẹn trong hạn này.
     * `remind`: thời gian gợi ý hẹn quay lại của mẫu gói ({qty, unit: 'month' | 'day'}), null nếu không đặt.
     *
     * @return list<array{id: int, code: string, name: string, type: string, expires_at: ?string, expires_on: ?string, days_left: ?int, remind: ?array{qty: int, unit: string}, items: list<array{service_id: int, service_name: string, remaining: ?int, unlimited: bool}>}>
     */
    public function packageOptions(int $customerId): array
    {
        if (! Features::on('packages')) {
            return []; // cửa hàng tắt Combo & liệu trình
        }
        $out = [];
        foreach ($this->packages->forCustomer($customerId) as $p) {
            if (! $p['can_use']) {
                continue;
            }
            $items = array_values(array_filter($p['items'], fn (array $i) => $i['can_use'] && $i['service_id']));
            if ($items === []) {
                continue;
            }
            $out[] = [
                'id' => $p['id'],
                'code' => $p['code'],
                'name' => $p['name'],
                'type' => $p['type'],
                'expires_at' => $p['expires_at'],
                'expires_on' => $p['expires_on'],
                'days_left' => $p['days_left'],
                'remind' => $p['remind'] ?? null,
                'items' => array_map(fn (array $i) => [
                    'service_id' => (int) $i['service_id'],
                    'service_name' => $i['service_name'],
                    'remaining' => $i['remaining'],
                    'unlimited' => $i['unlimited'],
                ], $items),
            ];
        }

        return $out;
    }

    /**
     * Đặt lịch. `$data`: customer_id, date (Y-m-d), time (H:i | null), note, source (staff | package_use | portal),
     * items: list<{service_id, customer_package_id?}>. Kiểm tra ngày không ở quá khứ; dịch vụ của gói phải còn buổi.
     *
     * @throws ValidationException
     */
    public function create(array $data, ?int $actorId): Appointment
    {
        $customerId = (int) $data['customer_id'];
        if (! $this->customers->find($customerId)) {
            throw ValidationException::withMessages(['customer_id' => 'Khách hàng không tồn tại.']);
        }
        $date = $this->checkDate((string) $data['date']);
        $items = $this->resolveItems($customerId, $data['items'] ?? [], [], $date);

        $appointment = DB::transaction(function () use ($data, $customerId, $date, $items, $actorId) {
            $a = Appointment::create([
                'code' => DocumentNumber::next('appointment'),
                'customer_id' => $customerId,
                'date' => $date,
                'time' => $this->normalizeTime($data['time'] ?? null),
                'status' => Appointment::BOOKED,
                'source' => in_array($data['source'] ?? null, Appointment::SOURCES, true) ? $data['source'] : Appointment::SOURCE_STAFF,
                'note' => $this->cleanNote($data['note'] ?? null),
                'created_by' => $actorId,
            ]);
            $a->items()->createMany($items);

            return $a;
        });

        AppointmentCounter::forget();
        AppointmentNotices::changed($appointment->load('items'), AppointmentNotices::NEW, $actorId);

        return $appointment;
    }

    /**
     * Sửa lịch còn chờ đến (kể cả lỡ hẹn): khách, ngày, giờ, dịch vụ, ghi chú.
     * Ngày mới không được ở quá khứ, trừ khi giữ nguyên ngày cũ.
     *
     * @throws ValidationException
     */
    public function update(int $id, array $data, ?int $actorId = null): Appointment
    {
        $appointment = DB::transaction(function () use ($id, $data) {
            $a = Appointment::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($a->status !== Appointment::BOOKED) {
                throw ValidationException::withMessages(['date' => 'Chỉ sửa được lịch đang chờ đến. Hãy mở lại lịch trước.']);
            }

            $customerId = (int) $data['customer_id'];
            if ($customerId !== $a->customer_id && ! $this->customers->find($customerId)) {
                throw ValidationException::withMessages(['customer_id' => 'Khách hàng không tồn tại.']);
            }
            $date = (string) $data['date'] === $a->date->toDateString() ? $a->date->toDateString() : $this->checkDate((string) $data['date']);
            $keepServiceIds = $a->items()->pluck('service_id')->filter()->map(fn ($v) => (int) $v)->all();
            // Tắt Combo & liệu trình: dịch vụ lấy từ gói đã có sẵn trong lịch vẫn giữ được khi sửa giờ, ghi chú
            $keepPackageItems = $customerId === $a->customer_id && ! Features::on('packages')
                ? $a->items()->whereNotNull('customer_package_id')->get()->keyBy(fn ($i) => $i->service_id.'|'.$i->customer_package_id)->all()
                : [];
            $items = $this->resolveItems($customerId, $data['items'] ?? [], $customerId === $a->customer_id ? $keepServiceIds : [], $date, $keepPackageItems);

            $a->update([
                'customer_id' => $customerId,
                'date' => $date,
                'time' => $this->normalizeTime($data['time'] ?? null),
                'note' => $this->cleanNote($data['note'] ?? null),
            ]);
            $a->items()->delete();
            $a->items()->createMany($items);

            return $a;
        });

        AppointmentCounter::forget();
        AppointmentNotices::changed($appointment->load('items'), AppointmentNotices::UPDATED, $actorId);

        return $appointment;
    }

    /** Khách đã đến. */
    public function arrive(int $id, ?int $actorId): Appointment
    {
        return $this->changeStatus($id, function (Appointment $a) use ($actorId) {
            if ($a->status !== Appointment::BOOKED) {
                throw ValidationException::withMessages(['status' => 'Lịch này không còn ở trạng thái chờ đến.']);
            }
            $a->update(['status' => Appointment::ARRIVED, 'arrived_at' => now(), 'arrived_by' => $actorId]);
        });
    }

    /** Hủy lịch (bắt buộc có lý do). */
    public function cancel(int $id, string $reason, ?int $actorId): Appointment
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Vui lòng nhập lý do hủy.']);
        }

        $appointment = $this->changeStatus($id, function (Appointment $a) use ($reason, $actorId) {
            if ($a->status !== Appointment::BOOKED) {
                throw ValidationException::withMessages(['reason' => 'Lịch này không còn ở trạng thái chờ đến.']);
            }
            $a->update(['status' => Appointment::CANCELLED, 'cancelled_at' => now(), 'cancelled_by' => $actorId, 'cancel_reason' => mb_substr($reason, 0, 500)]);
        });
        AppointmentNotices::changed($appointment, AppointmentNotices::CANCELLED, $actorId);

        return $appointment;
    }

    /** Đưa lịch đã đến / đã hủy về chờ đến (bấm nhầm). */
    public function reopen(int $id): Appointment
    {
        return $this->changeStatus($id, function (Appointment $a) {
            if ($a->status === Appointment::BOOKED) {
                throw ValidationException::withMessages(['status' => 'Lịch này đang chờ đến.']);
            }
            $a->update([
                'status' => Appointment::BOOKED,
                'arrived_at' => null, 'arrived_by' => null,
                'cancelled_at' => null, 'cancelled_by' => null, 'cancel_reason' => null,
            ]);
        });
    }

    /**
     * Một lịch dưới dạng mảng thuần (cho giao diện). Quan hệ `items` cần nạp sẵn.
     *
     * @param  array<int, array>  $customers  thông tin gọn của khách theo id (CustomerService::briefs)
     * @param  array<int, string>  $staff  tên nhân viên theo id
     */
    public function toArray(Appointment $a, array $customers = [], array $staff = [], ?CarbonInterface $now = null): array
    {
        $status = $a->status($now);

        return [
            'id' => $a->id,
            'code' => $a->code,
            'customer_id' => $a->customer_id,
            'customer' => $customers[$a->customer_id] ?? null,
            'date' => $a->date->toDateString(),
            'time' => $a->timeLabel(),
            'status' => $status,
            'status_label' => Appointment::STATUS_LABELS[$status],
            'source' => $a->source,
            'note' => $a->note,
            'editable' => $a->status === Appointment::BOOKED,
            'items' => $a->items->map(fn ($i) => [
                'service_id' => $i->service_id,
                'service_name' => $i->service_name,
                'customer_package_id' => $i->customer_package_id,
                'package_name' => $i->package_name,
            ])->values()->all(),
            'created_by_name' => $staff[$a->created_by] ?? null,
            'created_at' => $a->created_at?->toIso8601String(),
            'arrived_at' => $a->arrived_at?->toIso8601String(),
            'arrived_by_name' => $staff[$a->arrived_by] ?? null,
            'cancelled_at' => $a->cancelled_at?->toIso8601String(),
            'cancelled_by_name' => $staff[$a->cancelled_by] ?? null,
            'cancel_reason' => $a->cancel_reason,
        ];
    }

    /**
     * @param  Collection<int, Appointment>  $rows
     * @return list<array>
     */
    private function present(Collection $rows): array
    {
        $now = now();
        $customers = $this->customers->briefs($rows->pluck('customer_id')->all());
        $staff = StaffDirectory::names($rows->flatMap(fn (Appointment $a) => [$a->created_by, $a->arrived_by, $a->cancelled_by])->all());

        return $rows->map(fn (Appointment $a) => $this->toArray($a, $customers, $staff, $now))->values()->all();
    }

    private function changeStatus(int $id, callable $change): Appointment
    {
        $appointment = DB::transaction(function () use ($id, $change) {
            $a = Appointment::whereKey($id)->lockForUpdate()->firstOrFail();
            $change($a);

            return $a;
        });

        AppointmentCounter::forget();

        return $appointment->load('items');
    }

    /** Ngày hẹn hợp lệ: từ hôm nay đến tối đa MAX_DAYS_AHEAD ngày tới. Trả 'Y-m-d'. */
    private function checkDate(string $value): string
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        if (! $date || $date->toDateString() !== $value) {
            throw ValidationException::withMessages(['date' => 'Ngày hẹn không hợp lệ.']);
        }
        $today = CarbonImmutable::today();
        if ($date->lt($today)) {
            throw ValidationException::withMessages(['date' => 'Ngày hẹn không được ở quá khứ.']);
        }
        if ($date->gt($today->addDays(self::MAX_DAYS_AHEAD))) {
            throw ValidationException::withMessages(['date' => 'Chỉ đặt lịch trước tối đa '.self::MAX_DAYS_AHEAD.' ngày.']);
        }

        return $date->toDateString();
    }

    private function normalizeTime(mixed $time): ?string
    {
        $time = trim((string) $time);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time.':00' : null;
    }

    private function cleanNote(mixed $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : mb_substr($note, 0, 500);
    }

    /**
     * Kiểm tra và chụp tên dịch vụ. Dịch vụ lẻ phải đang bán (trừ dịch vụ đã có sẵn trong lịch khi sửa);
     * dịch vụ của gói phải thuộc gói còn dùng được của đúng khách này, còn buổi, và gói chưa hết hạn vào ngày hẹn `$date`.
     *
     * @param  array<int, mixed>  $rows
     * @param  list<int>  $keepServiceIds  dịch vụ đã có trong lịch (được giữ dù đã ngừng bán)
     * @param  array<string, AppointmentItem>  $keepPackageItems  dịch vụ lấy từ gói đã có trong lịch ('service|gói' => dòng), giữ nguyên không kiểm tra lại
     * @return list<array{service_id: int, service_name: string, customer_package_id: ?int, package_name: ?string, position: int}>
     */
    private function resolveItems(int $customerId, array $rows, array $keepServiceIds = [], ?string $date = null, array $keepPackageItems = []): array
    {
        if ($rows === []) {
            throw ValidationException::withMessages(['items' => 'Vui lòng chọn ít nhất một dịch vụ.']);
        }
        if (count($rows) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['items' => 'Tối đa '.self::MAX_ITEMS.' dịch vụ cho một lịch hẹn.']);
        }

        $packages = null;
        $seen = [];
        $out = [];

        foreach (array_values($rows) as $pos => $row) {
            $serviceId = (int) ($row['service_id'] ?? 0);
            $packageId = ! empty($row['customer_package_id']) ? (int) $row['customer_package_id'] : null;

            $key = $serviceId.'|'.($packageId ?? '');
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['items' => 'Có dịch vụ bị chọn trùng.']);
            }
            $seen[$key] = true;

            if ($packageId && ($kept = $keepPackageItems[$key] ?? null)) {
                $out[] = ['service_id' => $serviceId, 'service_name' => $kept->service_name, 'customer_package_id' => $packageId, 'package_name' => $kept->package_name, 'position' => $pos];

                continue;
            }
            if ($packageId) {
                $packages ??= collect($this->packageOptions($customerId))->keyBy('id');
                $package = $packages->get($packageId);
                $item = $package ? collect($package['items'])->firstWhere('service_id', $serviceId) : null;
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'Gói đã chọn không còn dùng được hoặc đã hết buổi dịch vụ này.']);
                }
                // Ngày hẹn sau ngày gói hết hạn thì tới hẹn khách không dùng gói được nữa
                if ($date !== null && $package['expires_on'] !== null && $date > $package['expires_on']) {
                    $until = CarbonImmutable::parse($package['expires_on'])->format('d/m/Y');
                    throw ValidationException::withMessages(['date' => "Gói \"{$package['name']}\" hết hạn ngày {$until}: chọn ngày hẹn từ ngày này trở về trước, hoặc gia hạn gói trước."]);
                }
                $out[] = ['service_id' => $serviceId, 'service_name' => $item['service_name'], 'customer_package_id' => $packageId, 'package_name' => $package['name'], 'position' => $pos];

                continue;
            }

            $service = in_array($serviceId, $keepServiceIds, true) ? $this->catalog->find($serviceId) : $this->catalog->findSellable($serviceId);
            if (! $service) {
                throw ValidationException::withMessages(['items' => 'Dịch vụ không tồn tại hoặc đã ngừng bán.']);
            }
            $out[] = ['service_id' => $serviceId, 'service_name' => $service['name'], 'customer_package_id' => null, 'package_name' => null, 'position' => $pos];
        }

        return $out;
    }
}
