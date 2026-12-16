<?php

use App\Modules\Core\Support\Validity;
use Carbon\Carbon;

it('cộng tháng không tràn sang tháng sau, cộng ngày đúng số ngày, luôn đến hết ngày', function () {
    $add = fn (string $from, int $qty, string $unit) => Validity::add(Carbon::parse($from), $qty, $unit)->format('Y-m-d H:i:s');

    expect($add('2026-12-16 10:00:00', 1, Validity::MONTH))->toBe('2027-01-16 23:59:59')
        ->and($add('2027-01-31 08:00:00', 1, Validity::MONTH))->toBe('2027-02-28 23:59:59')
        ->and($add('2028-01-31 08:00:00', 1, Validity::MONTH))->toBe('2028-02-29 23:59:59')   // năm nhuận
        ->and($add('2027-03-31 08:00:00', 1, Validity::MONTH))->toBe('2027-04-30 23:59:59')
        ->and($add('2028-02-29 08:00:00', 12, Validity::MONTH))->toBe('2029-02-28 23:59:59')
        ->and($add('2026-11-18 15:00:00', 30, Validity::DAY))->toBe('2026-12-18 23:59:59');
});

it('until: ưu tiên tháng; không tháng không ngày là không hạn; không làm đổi ngày gốc', function () {
    $from = Carbon::parse('2026-12-16 10:00:00');

    expect(Validity::until($from, null, 1)?->toDateString())->toBe('2027-01-16')
        ->and(Validity::until($from, 30, null)?->toDateString())->toBe('2027-01-15')
        ->and(Validity::until($from, 30, 2)?->toDateString())->toBe('2027-02-16')
        ->and(Validity::until($from, null, null))->toBeNull()
        ->and($from->format('Y-m-d H:i:s'))->toBe('2026-12-16 10:00:00');
});

it('nhãn hạn dùng và tên đơn vị', function () {
    expect(Validity::label(null, 3))->toBe('3 tháng')
        ->and(Validity::label(45, null))->toBe('45 ngày')
        ->and(Validity::label(null, null))->toBeNull()
        ->and(Validity::unitLabel(Validity::MONTH))->toBe('tháng')
        ->and(Validity::unitLabel(Validity::DAY))->toBe('ngày');
});
