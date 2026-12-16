<?php

namespace App\Modules\Appointments\Support;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\NotifyChannels;
use App\Modules\Core\Support\NotifyScheduler;
use App\Modules\Customers\Services\CustomerService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Thông báo của Lịch hẹn: lịch mới / đổi / hủy (lúc thao tác) và nhắc lịch theo giờ
 * (danh sách hôm nay vào buổi sáng + nhắc trước giờ hẹn). Chỉ gửi cho nhân viên, không nhắn khách.
 */
final class AppointmentNotices
{
    public const NEW = 'new';

    public const UPDATED = 'updated';

    public const CANCELLED = 'cancelled';

    private const TITLES = [self::NEW => 'Lịch hẹn mới', self::UPDATED => 'Đổi lịch hẹn', self::CANCELLED => 'Hủy lịch hẹn'];

    /** Quan hệ `items` cần nạp sẵn. */
    public static function changed(Appointment $a, string $kind, ?int $actorId): void
    {
        $c = self::customers([$a->customer_id])[$a->customer_id] ?? null;
        $body = [self::services($a)];
        if ($c['phone'] ?? null) {
            $body[] = $c['phone'];
        }
        if ($kind === self::CANCELLED && $a->cancel_reason) {
            $body[] = 'lý do: '.$a->cancel_reason;
        }

        Notifier::event(
            'appointment',
            self::TITLES[$kind].': '.($c['name'] ?? 'Khách').' '.self::when($a),
            implode(' · ', array_filter($body)),
            route('appointments.index', ['date' => $a->date->toDateString()], false),
            ['appointment_id' => $a->id],
            [$a->created_by],
            $actorId,
        );
    }

    /** Việc theo giờ (khai ở module.php `schedules`). */
    public static function run(CarbonInterface $now): void
    {
        $now = CarbonImmutable::instance($now);
        $options = NotifyChannels::options();
        $today = $now->toDateString();

        // Buổi sáng: danh sách lịch hẹn hôm nay (chỉ những lịch chưa qua giờ)
        if (NotifyScheduler::due((string) $options['appointment_digest'], $now) && NotifyScheduler::once("appointment.digest:{$today}")) {
            $rows = Appointment::with('items')->where('date', $today)->where('status', Appointment::BOOKED)
                ->orderByRaw('time is null')->orderBy('time')->get()
                ->filter(fn (Appointment $a) => ! $a->time || substr((string) $a->time, 0, 5) >= $now->format('H:i'));
            if ($rows->isNotEmpty()) {
                $names = self::customers($rows->pluck('customer_id')->all());
                $lines = $rows->map(fn (Appointment $a) => ($a->timeLabel() ?? 'chưa hẹn giờ').' '.($names[$a->customer_id]['name'] ?? 'Khách').' ('.self::services($a).')');
                Notifier::event(
                    'appointment.reminder',
                    'Hôm nay có '.$rows->count().' lịch hẹn',
                    $lines->implode("\n"),
                    route('appointments.index', ['date' => $today], false),
                );
            }
        }

        // Nhắc trước giờ hẹn
        $minutes = (int) $options['appointment_before'];
        if ($minutes <= 0) {
            return;
        }
        $until = $now->addMinutes($minutes);
        $rows = Appointment::with('items')->where('date', $today)->where('status', Appointment::BOOKED)
            ->whereNotNull('time')
            ->where('time', '>', $now->format('H:i:s'))
            ->where('time', '<=', $until->isSameDay($now) ? $until->format('H:i:s') : '23:59:59')
            ->get();
        $names = self::customers($rows->pluck('customer_id')->all());
        foreach ($rows as $a) {
            if (! NotifyScheduler::once("appointment.before:{$a->id}:{$today} {$a->timeLabel()}")) {
                continue;
            }
            $c = $names[$a->customer_id] ?? null;
            Notifier::event(
                'appointment.reminder',
                'Sắp đến giờ hẹn: '.($c['name'] ?? 'Khách').' lúc '.$a->timeLabel(),
                implode(' · ', array_filter([self::services($a), $c['phone'] ?? null, $a->note])),
                route('appointments.index', ['date' => $today], false),
                ['appointment_id' => $a->id],
                [$a->created_by],
            );
        }
    }

    private static function when(Appointment $a): string
    {
        return trim(($a->timeLabel() ?? '').' '.$a->date->format('d/m'));
    }

    private static function services(Appointment $a): string
    {
        $names = $a->items->pluck('service_name')->filter()->all();

        return $names === [] ? 'chưa chọn dịch vụ' : implode(', ', $names);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array>
     */
    private static function customers(array $ids): array
    {
        return app(CustomerService::class)->briefs($ids);
    }
}
