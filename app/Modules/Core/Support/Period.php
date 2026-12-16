<?php

namespace App\Modules\Core\Support;

use Carbon\CarbonImmutable;

/**
 * Kỳ xem số liệu (trang Cửa hàng, trang Hóa đơn) và kỳ so sánh.
 *
 * today: hôm nay, so với hôm qua. yesterday: hôm qua, so với hôm kia. 7d: 7 ngày gần nhất (gồm hôm nay), so với 7 ngày trước đó.
 * month: từ đầu tháng đến hôm nay, so với cùng số ngày đầu tháng trước. last_month: cả tháng trước, so với tháng trước nữa.
 * custom: từ ngày đến ngày (tối đa MAX_DAYS ngày, không quá hôm nay), so với số ngày bằng nhau ngay trước đó.
 */
final class Period
{
    public const PRESETS = ['today', 'yesterday', '7d', 'month', 'last_month', 'custom'];

    public const MAX_DAYS = 366;

    private function __construct(
        public readonly string $key,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly CarbonImmutable $prevFrom,
        public readonly CarbonImmutable $prevTo,
        private readonly CarbonImmutable $today,
    ) {}

    /** Tham số sai hoặc thiếu thì về "Hôm nay"; ngày tự chọn bị đảo hoặc quá dài thì tự sửa. */
    public static function make(?string $key, ?string $from = null, ?string $to = null, ?CarbonImmutable $now = null): self
    {
        $now ??= CarbonImmutable::now();
        $today = $now->startOfDay();

        switch ($key) {
            case 'yesterday':
                $day = $today->subDay();

                return new self('yesterday', $day, $day->endOfDay(), $day->subDay(), $day->subDay()->endOfDay(), $today);

            case '7d':
                $start = $today->subDays(6);

                return new self('7d', $start, $today->endOfDay(), $start->subDays(7), $start->subDay()->endOfDay(), $today);

            case 'month':
                $start = $today->startOfMonth();
                $prevStart = $start->subMonthNoOverflow();
                $prevEnd = $prevStart->addDays($today->day - 1)->min($prevStart->endOfMonth())->endOfDay();

                return new self('month', $start, $today->endOfDay(), $prevStart, $prevEnd, $today);

            case 'last_month':
                $start = $today->startOfMonth()->subMonthNoOverflow();
                $prevStart = $start->subMonthNoOverflow();

                return new self('last_month', $start, $start->endOfMonth(), $prevStart, $prevStart->endOfMonth(), $today);

            case 'custom':
                $a = self::parse($from);
                $b = self::parse($to);
                if ($a && $b) {
                    [$a, $b] = $a->gt($b) ? [$b, $a] : [$a, $b];
                    $b = $b->min($today);
                    $a = $a->min($b)->max($b->subDays(self::MAX_DAYS - 1));
                    $days = (int) $a->diffInDays($b) + 1;

                    return new self('custom', $a, $b->endOfDay(), $a->subDays($days), $a->subDay()->endOfDay(), $today);
                }
                break;
        }

        return new self('today', $today, $today->endOfDay(), $today->subDay(), $today->subDay()->endOfDay(), $today);
    }

    /** Số ngày của kỳ. */
    public function days(): int
    {
        return (int) $this->from->startOfDay()->diffInDays($this->to->startOfDay()) + 1;
    }

    /** Mốc của biểu đồ: một ngày thì theo giờ, tới 62 ngày theo ngày, dài hơn theo tháng. */
    public function bucket(): string
    {
        $days = $this->days();

        return $days === 1 ? SqlDate::HOUR : ($days <= 62 ? SqlDate::DAY : SqlDate::MONTH);
    }

    /** Kỳ có chứa hôm nay thì số liệu còn thay đổi (cache ngắn). */
    public function includesToday(): bool
    {
        return $this->to->gte($this->today);
    }

    /**
     * Các mốc của biểu đồ theo thứ tự (khóa trùng với `SqlDate::bucket`).
     *
     * @return list<array{key: string, label: string}>
     */
    public function buckets(): array
    {
        $out = [];
        switch ($this->bucket()) {
            case SqlDate::HOUR:
                for ($h = 0; $h < 24; $h++) {
                    $out[] = ['key' => str_pad((string) $h, 2, '0', STR_PAD_LEFT), 'label' => $h.'h'];
                }
                break;
            case SqlDate::MONTH:
                for ($d = $this->from->startOfMonth(); $d->lte($this->to); $d = $d->addMonthNoOverflow()) {
                    $out[] = ['key' => $d->format('Y-m'), 'label' => $d->format('m/Y')];
                }
                break;
            default:
                for ($d = $this->from; $d->lte($this->to); $d = $d->addDay()) {
                    $out[] = ['key' => $d->format('Y-m-d'), 'label' => $d->format('d/m')];
                }
        }

        return $out;
    }

    public function compareLabel(): string
    {
        return match ($this->key) {
            'today' => 'so với hôm qua',
            'yesterday' => 'so với hôm kia',
            '7d' => 'so với 7 ngày trước đó',
            'month' => 'so với cùng kỳ tháng trước',
            'last_month' => 'so với tháng trước đó',
            default => 'so với '.$this->days().' ngày trước đó',
        };
    }

    /** @return array{key: string, from: string, to: string, prev_from: string, prev_to: string, days: int, bucket: string, compare_label: string} */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'prev_from' => $this->prevFrom->toDateString(),
            'prev_to' => $this->prevTo->toDateString(),
            'days' => $this->days(),
            'bucket' => $this->bucket(),
            'compare_label' => $this->compareLabel(),
        ];
    }

    private static function parse(?string $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
