<?php

namespace App\Modules\Portal\Support;

use App\Modules\Core\Support\Notifier;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Portal\Models\BookingRequest;

/** Báo cho người có quyền duyệt khi khách gửi yêu cầu. Không nhắn gì cho khách (quyết định #41). */
final class BookingRequestNotices
{
    /** Quan hệ `items` cần nạp sẵn. */
    public static function submitted(BookingRequest $b): void
    {
        $c = app(CustomerService::class)->briefs([$b->customer_id])[$b->customer_id] ?? null;

        Notifier::event(
            'booking_request',
            'Khách yêu cầu đặt lịch: '.($c['name'] ?? 'Khách').' '.trim(($b->timeLabel() ?? '').' '.$b->date->format('d/m')),
            implode(' · ', array_filter([$b->items->pluck('service_name')->implode(', '), $c['phone'] ?? null, $b->note])),
            route('booking_requests.index', [], false),
            ['booking_request_id' => $b->id],
        );
    }
}
