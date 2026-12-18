<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Core\Models\Setting;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * File Excel của Bảng công, giống trang đang hiển thị (quyết định #105). Một sheet, từ trên xuống: tiêu đề, Tổng hợp,
 * Chi tiết theo ngày (giờ vào / giờ ra, tô màu), Diễn giải, Chú giải màu. In vừa khổ A4 nằm ngang, hàng ngày 1..31 lặp lại ở mỗi trang.
 *
 * Cột A là tên, mỗi ngày một cột hẹp; mỗi cột của Tổng hợp gộp vài cột ngày để hai bảng dùng chung một khổ giấy.
 * Dữ liệu là kết quả `AttendanceReport::month()`. Chữ do người dùng nhập (tên, lý do) ghi kiểu chuỗi, không bao giờ thành công thức.
 */
final class TimesheetXlsx
{
    /** Cột số liệu của Tổng hợp: nhãn và số cột ngày muốn gộp. Thứ tự và cột nào hiện lấy theo `$data['columns']`. */
    public const COLS = [
        'days' => ['Ngày đi làm', 2],
        'workdays' => ['Công', 2],
        'away_days' => ['Công tác', 2],
        'minutes' => ['Giờ làm', 4],
        'absent' => ['Vắng', 2],
        'late_count' => ['Muộn', 2],
        'late_minutes' => ['Thời gian muộn', 4],
        'early_count' => ['Về sớm', 2],
        'missing_out' => ['Quên chấm ra', 2],
        'unknown' => ['Chưa rõ vị trí', 2],
        'rejected' => ['Bị từ chối', 2],
        'lock' => ['Chốt công', 4],
    ];

    /** Ô ngày: [nền, chữ], cùng màu với Bảng công trên trang (attendance.css). */
    private const FILLS = [
        'ontime' => ['DCFCE7', '166534'],
        'late' => ['FBE8C8', '7A4E06'],
        'away' => ['DBEAFE', '1E40AF'],
        'absent' => ['FEE2E2', 'B91C1C'],
        'rejected' => ['FEE2E2', 'B91C1C'],
        'unknown' => ['E2E8F0', '334155'],
        'closed' => ['E5E7EB', '4B5563'],
    ];

    private const LINE = 'BFC5CC';

    private const MUTED = '5B6660';

    private const RED = 'DC2626';

    private const WEEKDAYS = [1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN'];

    /** Số chữ cỡ 8 vừa bề ngang phần Diễn giải (ước lượng, để đặt chiều cao dòng vì ô gộp không tự giãn). */
    private const NOTE_CHARS = 165;

    private Worksheet $sheet;

    private int $row = 1;

    /** @param  array<string, mixed>  $data  kết quả AttendanceReport::month() */
    private function __construct(private readonly array $data, private readonly string $shop) {}

    /** @param  array<string, mixed>  $data */
    public static function save(array $data, string $path): void
    {
        $book = self::build($data);
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
    }

    /** @param  array<string, mixed>  $data */
    public static function build(array $data): Spreadsheet
    {
        return (new self($data, trim((string) (Setting::storeInfo()['name'] ?: Setting::branding()['name']))))->make();
    }

    /** 85 -> "1 giờ 25 phút" (giống `duration()` trên trang). */
    public static function duration(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return trim(($h ? $h.' giờ' : '').($m || ! $h ? ' '.$m.' phút' : ''));
    }

    /**
     * Chia `$n` cột ngày cho các cột của Tổng hợp: mỗi cột ít nhất 2, phần dư cho cột đang chật nhất so với bề rộng cần.
     *
     * @param  list<string>  $keys
     * @return array<string, int>
     */
    public static function spans(array $keys, int $n): array
    {
        $spans = array_fill_keys($keys, 2);
        for ($left = $n - 2 * count($keys); $left > 0; $left--) {
            $tight = array_map(fn (string $k) => $spans[$k] / self::COLS[$k][1], $keys);
            $spans[$keys[array_search(min($tight), $tight, true)]]++;
        }

        return $spans;
    }

    private function make(): Spreadsheet
    {
        $book = new Spreadsheet;
        // Giữ cỡ chữ gốc 11 của file (Excel tính bề rộng cột theo cỡ này), chữ trong bảng đặt cỡ 8 theo cột
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        $title = 'Bảng công tháng '.(int) substr($this->data['month'], 5, 2).'/'.substr($this->data['month'], 0, 4);
        $book->getProperties()->setCreator($this->shop)->setLastModifiedBy($this->shop)->setTitle($title);
        $this->sheet = $book->getActiveSheet();
        $this->sheet->setTitle('Bảng công '.$this->data['month']);

        $this->sheet->getStyle('A:'.$this->last())->getFont()->setSize(8);
        $this->sheet->getColumnDimension('A')->setWidth(22);
        foreach (array_keys($this->data['days']) as $i) {
            $this->sheet->getColumnDimension($this->col($i))->setWidth(4.3);
        }

        $this->line($title.' – '.$this->shop, ['font' => ['bold' => true, 'size' => 13], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]], 20);
        $this->line('Xuất lúc '.now()->format('H:i d/m/Y').' · '.count($this->data['rows']).' nhân viên',
            ['font' => ['color' => ['rgb' => self::MUTED]], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]], 12);

        $this->heading('Tổng hợp');
        $this->summary();
        $this->heading('Chi tiết theo ngày');
        $dayRow = $this->row;
        $this->grid();
        $this->heading('Diễn giải');
        $this->notes();
        $this->heading('Chú giải');
        $this->legend();
        $this->page($title, $dayRow);

        return $book;
    }

    /* ---------------------------------------------------------------- Các phần */

    private function summary(): void
    {
        $keys = [...array_values(array_intersect($this->data['columns'], array_keys(self::COLS))), 'lock'];
        $spans = self::spans($keys, count($this->data['days']));
        $top = $this->row;

        $this->text('A'.$top, 'Nhân viên');
        $this->eachSpan($keys, $spans, fn (string $k, string $cell) => $this->text($cell, self::COLS[$k][0]));
        $this->head('A'.$top.':'.$this->last().$top, 24);

        foreach ($this->data['rows'] as $r) {
            $n = ++$this->row;
            $this->text('A'.$n, $r['name'], ['font' => ['bold' => true]]);
            $this->eachSpan($keys, $spans, function (string $k, string $cell) use ($r) {
                if ($k === 'lock') {
                    $this->lockCell($cell, $r);

                    return;
                }
                $v = $r['summary'][$k];
                match (true) {
                    ! $v => $this->text($cell, '–', ['font' => ['color' => ['rgb' => self::MUTED]]]),
                    in_array($k, ['minutes', 'late_minutes'], true) => $this->text($cell, self::duration((int) $v)),
                    default => $this->sheet->setCellValueExplicit($cell, $v, DataType::TYPE_NUMERIC),
                };
                $color = ['absent' => 'B91C1C', 'missing_out' => 'B91C1C', 'rejected' => 'B91C1C', 'late_count' => 'B45309', 'late_minutes' => 'B45309', 'early_count' => 'B45309', 'away_days' => '1E40AF'][$k] ?? null;
                if ($v && ($color || $k === 'workdays')) {
                    $this->sheet->getStyle($cell)->getFont()->setBold($k === 'workdays')->getColor()->setRGB($color ?? '000000');
                }
            });
            $this->sheet->getRowDimension($n)->setRowHeight(14);
        }
        $this->box('A'.$top.':'.$this->last().$this->row);
        $this->sheet->getStyle('B'.($top + 1).':'.$this->last().$this->row)->applyFromArray(['font' => ['size' => 9], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
        $this->row++;
    }

    /** @param  array<string, mixed>  $r */
    private function lockCell(string $cell, array $r): void
    {
        $locked = (bool) ($r['lock']['locked'] ?? false);
        if (! $locked && ! ($r['id'] && $r['tracked'])) {
            $this->text($cell, '–'); // không cần chấm công / đã xóa tài khoản: không có trạng thái chốt

            return;
        }
        $this->text($cell, $locked ? 'Đã chốt' : 'Chưa chốt', $this->fill($locked ? 'DCFCE7' : 'FEF3C7', $locked ? '166534' : '92400E', true));
    }

    private function grid(): void
    {
        $days = $this->data['days'];
        $top = $this->row;
        $this->text('A'.$top, 'Nhân viên');
        foreach ($days as $i => $d) {
            $this->text($this->col($i).$top, $d['day']."\n".($d['holiday'] !== null ? 'Lễ' : self::WEEKDAYS[$d['weekday']]));
        }
        $this->head('A'.$top.':'.$this->last().$top, 22);
        foreach ($days as $i => $d) {
            if ($d['closed']) {
                $this->sheet->getStyle($this->col($i).$top)->applyFromArray($this->fill(...self::FILLS['closed']));
            }
            if ($d['weekday'] === 7) {
                $this->sheet->getStyle($this->col($i).$top)->getFont()->getColor()->setRGB('B91C1C');
            }
        }

        $borders = []; // quên chấm ra: viền đỏ, vẽ sau khi kẻ khung bảng
        foreach ($this->data['rows'] as $r) {
            $n = ++$this->row;
            $this->nameCell('A'.$n, $r);
            $absent = array_flip($r['absent']);
            foreach ($days as $i => $d) {
                $c = $r['cells'][$i];
                $cell = $this->col($i).$n;
                $kind = self::kind($c, isset($absent[$d['day']]), $d['closed']);
                if ($kind === null) {
                    continue;
                }
                $style = $this->fill(...self::FILLS[$kind]);
                if ($kind === 'away' && $c['late']) {
                    $style['font']['color']['rgb'] = self::RED; // công tác mà muộn
                }
                if ($kind === 'rejected') {
                    $style['font']['strikethrough'] = true;
                }
                $this->sheet->getStyle($cell)->applyFromArray($style);
                if ($kind === 'absent') {
                    $this->text($cell, 'Vắng');
                } elseif ($c !== null && $c['in'] !== null) {
                    $sub = $c['out'] ?? ($c['half'] ? '½ công' : ($c['count'] > 1 ? $c['count'].' lượt' : null));
                    $this->text($cell, $c['in'].($sub !== null ? "\n".$sub : ''));
                }
                if ($c['missing_out'] ?? false) {
                    $borders[] = $cell;
                }
            }
            $this->sheet->getRowDimension($n)->setRowHeight(21);
        }
        $body = 'B'.($top + 1).':'.$this->last().$this->row;
        $this->sheet->getStyle($body)->applyFromArray(['font' => ['size' => 7], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'wrapText' => true]]);
        $this->box('A'.$top.':'.$this->last().$this->row);
        foreach ($borders as $cell) {
            $this->sheet->getStyle($cell)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_MEDIUM)->setColor(new Color('FF'.self::RED));
        }
        $this->row++;
    }

    /** Màu của một ô ngày (null = để trống). Thứ tự ưu tiên như trên trang. */
    private static function kind(?array $c, bool $absent, bool $closed): ?string
    {
        return match (true) {
            $c !== null && $c['rejected'] => 'rejected',
            $c !== null && $c['count'] > 0 => match (true) {
                $c['away'] => 'away',
                $c['late'] => 'late',
                $c['unknown'] => 'unknown',
                default => 'ontime',
            },
            $absent => 'absent',
            $closed => 'closed',
            default => null,
        };
    }

    /** Tên + dòng nhỏ "Công: 5, Vắng: 1, Muộn: 2" như cột tên trên trang. */
    private function nameCell(string $cell, array $r): void
    {
        $s = $r['summary'];
        $work = $r['mode'] === 'hours' ? self::number($s['minutes'] / 60, 1).'h' : self::number($s['workdays'], 2);
        $text = new RichText;
        $text->createTextRun($r['name'])->getFont()?->setName('Calibri')->setSize(8)->setBold(true);
        $text->createTextRun("\nCông: ".$work.', Vắng: '.$s['absent'].', Muộn: '.$s['late_count'])->getFont()?->setName('Calibri')->setSize(7)->setColor(new Color('FF'.self::MUTED));
        $this->sheet->setCellValue($cell, $text);
        $this->sheet->getStyle($cell)->getAlignment()->setWrapText(true);
    }

    private static function number(float $v, int $decimals): string
    {
        return str_replace('.', ',', (string) round($v, $decimals));
    }

    /** Mỗi người có diễn giải một dòng. */
    private function notes(): void
    {
        $top = $this->row;
        $rows = array_filter($this->data['rows'], fn (array $r) => $r['notes'] !== []);
        if ($rows === []) {
            $this->line('Tháng này chưa có công tác, yêu cầu sửa hay chỉnh sửa nào.', ['font' => ['color' => ['rgb' => self::MUTED]]], 13);

            return;
        }
        foreach ($rows as $r) {
            $text = implode('; ', array_map(fn (array $n) => $n['days'].': '.$n['text'], $r['notes']));
            $n = $this->row++;
            $this->text('A'.$n, $r['name'], ['font' => ['bold' => true]]);
            $this->sheet->mergeCells('B'.$n.':'.$this->last().$n);
            $this->text('B'.$n, $text);
            $lines = max(1, (int) ceil(mb_strlen($text) / self::NOTE_CHARS), (int) ceil(mb_strlen($r['name']) / 30));
            $this->sheet->getRowDimension($n)->setRowHeight(min(409, $lines * 11 + 3));
        }
        $range = 'A'.$top.':'.$this->last().($this->row - 1);
        $this->box($range);
        $this->sheet->getStyle($range)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
    }

    private function legend(): void
    {
        $cells = array_merge(...array_map(fn (array $r) => array_filter($r['cells']), $this->data['rows'] ?: [['cells' => []]]));
        $has = fn (string $k) => array_filter($cells, fn (array $c) => (bool) ($c[$k] ?? false)) !== [];
        $items = [
            ['ontime', 'Đúng giờ'], ['late', 'Muộn'], ['away', 'Công tác (chữ đỏ: muộn)'], ['absent', 'Vắng'], ['closed', 'Cửa hàng nghỉ, lễ'],
            ...($has('unknown') ? [['unknown', 'Chưa rõ vị trí']] : []),
            ...($has('missing_out') ? [['missing_out', 'Quên chấm ra']] : []),
            ...($has('rejected') ? [['rejected', 'Bị từ chối']] : []),
        ];
        $top = $this->row;
        $this->text('A'.$top, 'Giờ vào, dưới là giờ ra');
        foreach (array_chunk($items, intdiv(count($this->data['days']), 6)) as $chunk) {
            foreach ($chunk as $i => [$kind, $label]) {
                $cell = $this->col($i * 6).$this->row;
                if ($kind === 'missing_out') {
                    $this->sheet->getStyle($cell)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_MEDIUM)->setColor(new Color('FF'.self::RED));
                } else {
                    $this->sheet->getStyle($cell)->applyFromArray($this->fill(...self::FILLS[$kind]) + $this->borders());
                }
                $this->text($cell, match ($kind) {
                    'absent' => 'Vắng', 'missing_out', 'closed' => '', default => '8:00'
                }, ['font' => ['size' => 7, 'strikethrough' => $kind === 'rejected'], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
                $this->sheet->mergeCells($this->col($i * 6 + 1).$this->row.':'.$this->col($i * 6 + 5).$this->row);
                $this->text($this->col($i * 6 + 1).$this->row, $label, ['alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1]]);
            }
            $this->sheet->getRowDimension($this->row)->setRowHeight(13);
            $this->row++;
        }
        $this->sheet->getStyle('A'.$top.':'.$this->last().($this->row - 1))->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }

    /** Khổ in: A4 ngang, vừa một trang theo chiều ngang, lặp hàng ngày 1..31, cố định cột tên khi xem. */
    private function page(string $title, int $dayRow): void
    {
        $this->sheet->freezePane('B1');
        $this->sheet->setShowGridlines(false);
        $this->sheet->getSheetView()->setZoomScale(130);
        $this->sheet->setSelectedCell('A1');
        $this->sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToPage(true)->setFitToWidth(1)->setFitToHeight(0)
            ->setHorizontalCentered(true)
            ->setRowsToRepeatAtTopByStartAndEnd($dayRow, $dayRow)
            ->setPrintArea('A1:'.$this->last().($this->row - 1));
        $this->sheet->getPageMargins()->setLeft(0.25)->setRight(0.25)->setTop(0.35)->setBottom(0.45)->setHeader(0.2)->setFooter(0.2);
        $this->sheet->getHeaderFooter()->setOddFooter('&L&8'.$title.'&R&8Trang &P/&N');
    }

    /* ---------------------------------------------------------------- Tiện ích */

    /** Cột của ngày thứ `$i` (từ 0). */
    private function col(int $i): string
    {
        return Coordinate::stringFromColumnIndex($i + 2);
    }

    private function last(): string
    {
        return $this->col(count($this->data['days']) - 1);
    }

    /** @param  array<string, mixed>  $style */
    private function text(string $cell, string $text, array $style = []): void
    {
        $this->sheet->setCellValueExplicit($cell, $text, DataType::TYPE_STRING);
        if ($style !== []) {
            $this->sheet->getStyle($cell)->applyFromArray($style);
        }
    }

    /** Một dòng chữ phủ cả bề ngang. */
    private function line(string $text, array $style, float $height): void
    {
        $n = $this->row++;
        $this->sheet->mergeCells('A'.$n.':'.$this->last().$n);
        $this->text('A'.$n, $text, $style);
        $this->sheet->getRowDimension($n)->setRowHeight($height);
    }

    private function heading(string $text): void
    {
        $this->line($text, ['font' => ['bold' => true, 'size' => 10], 'alignment' => ['vertical' => Alignment::VERTICAL_BOTTOM]], 19);
    }

    /**
     * Gộp các cột ngày của dòng hiện tại theo từng cột của Tổng hợp rồi gọi `$fn(khóa, ô đầu)`.
     *
     * @param  list<string>  $keys
     * @param  array<string, int>  $spans
     */
    private function eachSpan(array $keys, array $spans, callable $fn): void
    {
        $i = 0;
        foreach ($keys as $k) {
            $this->sheet->mergeCells($this->col($i).$this->row.':'.$this->col($i + $spans[$k] - 1).$this->row);
            $fn($k, $this->col($i).$this->row);
            $i += $spans[$k];
        }
    }

    private function head(string $range, float $height): void
    {
        $this->sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'size' => 8],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $this->sheet->getRowDimension($this->row)->setRowHeight($height);
    }

    private function box(string $range): void
    {
        $this->sheet->getStyle($range)->applyFromArray($this->borders() + ['alignment' => ['vertical' => Alignment::VERTICAL_CENTER]]);
    }

    /** @return array<string, mixed> */
    private function borders(): array
    {
        return ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::LINE]]]];
    }

    /** @return array<string, mixed> */
    private function fill(string $bg, string $color, bool $bold = false): array
    {
        return ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]], 'font' => ['color' => ['rgb' => $color], 'bold' => $bold]];
    }
}
