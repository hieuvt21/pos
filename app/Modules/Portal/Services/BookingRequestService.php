<?php

namespace App\Modules\Portal\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Portal\Models\BookingRequest;
use App\Modules\Portal\Support\BookingRequestCounter;
use App\Modules\Portal\Support\BookingRequestNotices;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Yêu cầu đặt lịch của khách: khách gửi (dịch vụ trong gói đang có và / hoặc ghi chú, kèm ngày giờ mong muốn), nhân viên duyệt
 * thành lịch hẹn hoặc từ chối kèm lý do. Chỉ yêu cầu đang chờ mới đổi được trạng thái.
 */
class BookingRequestService
{
    /** Mỗi khách tối đa bấy nhiêu yêu cầu đang chờ duyệt. */
    public const MAX_PENDING = 5;

    /** Khách xin hẹn trước tối đa bấy nhiêu ngày. */
    public const MAX_DAYS_AHEAD = 180;

    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly CustomerService $customers,
    ) {}

    /**
     * Khách gửi yêu cầu. `$data`: date (Y-m-d), time (H:i | null), note, items: list<{service_id, customer_package_id}>.
     *
     * @throws ValidationException
     */
    public function submit(int $customerId, array $data): BookingRequest
    {
        $note = trim((string) ($data['note'] ?? '')) ?: null;
        $rows = array_map(fn (array $i) => [
            'service_id' => (int) $i['service_id'],
            'customer_package_id' => (int) $i['customer_package_id'], // bắt buộc: khách chỉ chọn được dịch vụ trong gói của mình
        ], array_values($data['items'] ?? []));

        if ($rows === [] && $note === null) {
            throw ValidationException::withMessages(['items' => 'Hãy chọn dịch vụ trong gói hoặc viết ghi chú cho cửa hàng.']);
        }
        $items = $this->appointments->checkRequest($customerId, (string) $data['date'], $data['time'] ?? null, $rows, self::MAX_DAYS_AHEAD);

        $booking = DB::transaction(function () use ($customerId, $data, $note, $items) {
            $this->customers->lock($customerId); // bấm gửi hai lần liền: lượt sau chờ lượt trước để đếm đúng
            if (BookingRequest::where('customer_id', $customerId)->where('status', BookingRequest::PENDING)->count() >= self::MAX_PENDING) {
                throw ValidationException::withMessages(['items' => 'Bạn đang có '.self::MAX_PENDING.' yêu cầu chờ duyệt. Vui lòng đợi cửa hàng trả lời hoặc rút bớt yêu cầu cũ.']);
            }

            $b = BookingRequest::create([
                'customer_id' => $customerId,
                'date' => $data['date'],
                'time' => $data['time'] ?? null,
                'note' => $note,
                'status' => BookingRequest::PENDING,
            ]);
            $b->items()->createMany($items);

            return $b;
        });

        BookingRequestCounter::forget();
        BookingRequestNotices::submitted($booking->load('items'));

        return $booking;
    }

    /** Khách rút lại yêu cầu của chính mình khi còn chờ duyệt. */
    public function withdraw(int $customerId, int $id): void
    {
        $this->change($id, fn (BookingRequest $b) => $b->update(['status' => BookingRequest::CANCELLED, 'handled_at' => now()]), $customerId);
    }

    /**
     * Duyệt: tạo lịch hẹn theo ngày giờ, dịch vụ nhân viên chốt lại (`$data` giống AppointmentService::create).
     *
     * @throws ValidationException
     */
    public function approve(int $id, array $data, int $actorId): Appointment
    {
        $appointment = null;
        $this->change($id, function (BookingRequest $b) use ($data, $actorId, &$appointment) {
            $appointment = $this->appointments->create([
                'customer_id' => $b->customer_id,
                'date' => $data['date'],
                'time' => $data['time'] ?? null,
                'note' => $data['note'] ?? null,
                'items' => $data['items'] ?? [],
                'source' => Appointment::SOURCE_PORTAL,
            ], $actorId);
            $b->update(['status' => BookingRequest::APPROVED, 'handled_by' => $actorId, 'handled_at' => now(), 'appointment_id' => $appointment->id]);
        });

        return $appointment;
    }

    /** Từ chối; khách đọc được lý do. */
    public function reject(int $id, string $reason, int $actorId): void
    {
        $this->change($id, fn (BookingRequest $b) => $b->update([
            'status' => BookingRequest::REJECTED, 'reject_reason' => trim($reason), 'handled_by' => $actorId, 'handled_at' => now(),
        ]));
    }

    /** Yêu cầu của một khách, mới nhất trước. @return list<array<string, mixed>> */
    public function forCustomer(int $customerId, int $limit = 20): array
    {
        $rows = BookingRequest::where('customer_id', $customerId)->with('items')->orderByDesc('id')->limit($limit)->get();
        $booked = $this->appointments->times($rows->pluck('appointment_id')->filter()->all());

        return $rows->map(fn (BookingRequest $b) => $this->base($b) + [
            'appointment' => $booked[$b->appointment_id] ?? null, // ngày giờ cửa hàng chốt, có thể khác lúc khách xin
        ])->all();
    }

    /** Đang chờ duyệt, ngày gần nhất trước. @return list<array<string, mixed>> */
    public function pending(): array
    {
        return $this->forStaff(BookingRequest::where('status', BookingRequest::PENDING)->with('items')->orderBy('date')->orderBy('id')->limit(200)->get());
    }

    /** Vừa xử lý gần đây (duyệt, từ chối, khách rút). @return list<array<string, mixed>> */
    public function handled(int $limit = 50): array
    {
        return $this->forStaff(BookingRequest::where('status', '!=', BookingRequest::PENDING)->with('items')->orderByDesc('handled_at')->orderByDesc('id')->limit($limit)->get());
    }

    public function customerIdOf(int $id): int
    {
        return (int) BookingRequest::whereKey($id)->firstOrFail()->customer_id;
    }

    /** @param  Collection<int, BookingRequest>  $rows */
    private function forStaff(Collection $rows): array
    {
        $customers = $this->customers->briefs($rows->pluck('customer_id')->all());
        $staff = StaffDirectory::names($rows->pluck('handled_by')->filter()->all());
        $booked = $this->appointments->times($rows->pluck('appointment_id')->filter()->all());

        return $rows->map(fn (BookingRequest $b) => $this->base($b) + [
            'customer' => $customers[$b->customer_id] ?? null,
            'handled_by_name' => $staff[$b->handled_by] ?? null,
            'handled_at' => $b->handled_at?->format('H:i d/m/Y'),
            'appointment' => $booked[$b->appointment_id] ?? null,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function base(BookingRequest $b): array
    {
        return [
            'id' => $b->id,
            'date' => $b->date->toDateString(),
            'time' => $b->timeLabel(),
            'note' => $b->note,
            'status' => $b->status,
            'status_label' => BookingRequest::STATUS_LABELS[$b->status],
            'reject_reason' => $b->reject_reason,
            'created_at' => $b->created_at?->format('H:i d/m/Y'),
            'items' => $b->items->map(fn ($i) => [
                'service_id' => $i->service_id,
                'service_name' => $i->service_name,
                'customer_package_id' => $i->customer_package_id,
                'package_name' => $i->package_name,
            ])->values()->all(),
        ];
    }

    /** Khóa dòng rồi đổi trạng thái: hai người bấm cùng lúc thì chỉ người đầu được. */
    private function change(int $id, callable $apply, ?int $customerId = null): void
    {
        DB::transaction(function () use ($id, $apply, $customerId) {
            $b = BookingRequest::whereKey($id)->when($customerId, fn ($q) => $q->where('customer_id', $customerId))->lockForUpdate()->firstOrFail();
            if ($b->status !== BookingRequest::PENDING) {
                throw ValidationException::withMessages(['booking' => 'Yêu cầu này đã được xử lý ('.mb_strtolower(BookingRequest::STATUS_LABELS[$b->status]).').']);
            }
            $apply($b);
        });

        BookingRequestCounter::forget();
    }
}
