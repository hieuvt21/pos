<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Services\AttendanceReport;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\PlaceName;
use App\Modules\Attendance\Support\TimesheetXlsx;
use App\Modules\Core\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * Đợt 15: Bảng công gộp một trang (quyết định #97): cột Tổng hợp, chi tiết nơi chấm, Diễn giải tự động, quyền xem, Excel.
 * Cửa hàng ở Quận 1, Hồ Chí Minh (10.7769, 106.7009). Đóng cửa Chủ nhật. Hôm nay: thứ Ba 15/12/2026. Chủ nhật: 6, 13.
 */
uses(RefreshDatabase::class);

const TS_PHUTHO = 'Đường Hùng Vương, Phường Việt Trì, Tỉnh Phú Thọ';
const TS_Q3 = '12 Võ Văn Tần, Phường Xuân Hòa, Thành phố Hồ Chí Minh';

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->manager = tsUser('manager', 'Quản lý Hà');
    $this->cashier = tsUser('cashier', 'Thu ngân Lan');
    $this->other = tsUser('cashier', 'Thu ngân Mai');
    AttendanceSettings::save(['lat' => 10.7769, 'lng' => 106.7009, 'radius' => 100, 'start_time' => '08:00', 'grace_minutes' => 10, 'address_source' => 'off', 'notify' => false]);
    Http::preventStrayRequests();
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(8, 30));
});

function tsUser(string $role, string $name): User
{
    $u = User::factory()->create(['name' => $name, 'created_at' => '2026-11-01 08:00:00']);
    $u->assignRole($role);

    return $u;
}

/** Một lượt kiểu 1 lần/ngày trong tháng 12/2026. */
function tsDay(User $u, int $day, array $extra = []): AttendanceRecord
{
    $date = sprintf('2026-12-%02d', $day);

    return AttendanceRecord::create($extra + ['user_id' => $u->id, 'user_name' => $u->name, 'work_date' => $date, 'mode' => 'daily', 'workday' => 1,
        'expected_start' => '08:00', 'check_in_at' => $date.' 08:00:00', 'late_minutes' => 0, 'in_place' => 'office', 'place' => 'office',
        'status' => 'valid', 'source' => 'self']);
}

function tsAway(User $u, int $day, ?string $address, array $extra = []): AttendanceRecord
{
    return tsDay($u, $day, $extra + ['in_place' => 'away', 'place' => 'away', 'in_address' => $address, 'in_distance' => 85200, 'in_lat' => 21.3, 'in_lng' => 105.4]);
}

function tsRow(string $name): array
{
    return collect(app(AttendanceReport::class)->month('2026-12')['rows'])->firstWhere('name', $name);
}

/** "03: Công tác tại Đường Hùng Vương, Phường Việt Trì, Phú Thọ". */
function tsNotes(string $name): array
{
    return array_map(fn (array $n) => $n['days'].': '.$n['text'], tsRow($name)['notes']);
}

it('nơi công tác: tên đường + phường / xã + tỉnh, bỏ số nhà; nhận cả địa chỉ kiểu Google', function () {
    expect(PlaceName::province(TS_PHUTHO))->toBe('Phú Thọ')
        ->and(PlaceName::province('12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh, Việt Nam'))->toBe('Hồ Chí Minh')
        ->and(PlaceName::province('12 Lê Lợi, Bến Nghé, TP. HCM'))->toBe('Hồ Chí Minh')
        ->and(PlaceName::province('12 Lê Lợi'))->toBeNull()
        ->and(PlaceName::province(null))->toBeNull()
        ->and(PlaceName::full(TS_PHUTHO))->toBe('Đường Hùng Vương, Phường Việt Trì, Phú Thọ')
        ->and(PlaceName::full(TS_Q3))->toBe('Võ Văn Tần, Phường Xuân Hòa, Hồ Chí Minh')
        ->and(PlaceName::full('79 Phố Đinh Tiên Hoàng, Phường Hoàn Kiếm, Hà Nội'))->toBe('Phố Đinh Tiên Hoàng, Phường Hoàn Kiếm, Hà Nội')
        ->and(PlaceName::full('Số 5 Nguyễn Tất Thành, Phường Nông Trang, Tỉnh Phú Thọ'))->toBe('Nguyễn Tất Thành, Phường Nông Trang, Phú Thọ')
        // tên quán / chợ trước tên đường: bỏ (mỗi lần chấm một khác)
        ->and(PlaceName::full('Chợ Bến Thành, 12A/3 Lê Lợi, Phường Bến Thành, Thành phố Hồ Chí Minh'))->toBe('Lê Lợi, Phường Bến Thành, Hồ Chí Minh')
        ->and(PlaceName::full('Thôn Đông, Xã Tân Lập, Tỉnh Phú Thọ'))->toBe('Thôn Đông, Xã Tân Lập, Phú Thọ') // nơi không có tên đường
        ->and(PlaceName::full('Phường Việt Trì, Tỉnh Phú Thọ'))->toBe('Phường Việt Trì, Phú Thọ')
        ->and(PlaceName::full('12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh, Việt Nam'))->toBe('Lê Lợi, Quận 1, Hồ Chí Minh') // không ghi "Phường": phần trước tỉnh
        ->and(PlaceName::full('12 Lê Lợi, TP. HCM'))->toBe('Lê Lợi, Hồ Chí Minh')
        ->and(PlaceName::full('12 Lê Lợi'))->toBe('Lê Lợi')
        ->and(PlaceName::full(' , '))->toBeNull()
        ->and(PlaceName::full(null))->toBeNull();
});

it('diễn giải công tác: gộp các ngày liền nhau cùng đường (khác số nhà, ngày nghỉ xen giữa vẫn liền), khác đường hoặc đi làm tại cửa hàng thì tách', function () {
    tsDay($this->other, 1, ['in_address' => 'Chợ Bến Thành, Phường Bến Thành, Thành phố Hồ Chí Minh']); // tại cửa hàng: không ghi

    tsAway($this->cashier, 1, TS_PHUTHO);
    tsAway($this->cashier, 2, '25 Đường Hùng Vương, Phường Việt Trì, Tỉnh Phú Thọ'); // khác số nhà: vẫn gộp
    tsAway($this->cashier, 3, TS_PHUTHO);
    tsDay($this->cashier, 4);
    tsAway($this->cashier, 5, TS_Q3);      // thứ Bảy
    tsAway($this->cashier, 7, TS_Q3);      // thứ Hai, Chủ nhật 6 nghỉ
    tsAway($this->cashier, 8, TS_PHUTHO);
    // ngày 9 vắng
    tsAway($this->cashier, 10, TS_PHUTHO);
    tsAway($this->cashier, 11, null);      // không có địa chỉ
    tsAway($this->cashier, 12, TS_PHUTHO, ['status' => 'rejected']); // bị từ chối: không ghi
    tsAway($this->cashier, 14, 'Số 5 Nguyễn Tất Thành, Phường Nông Trang, Tỉnh Phú Thọ');
    tsAway($this->cashier, 15, TS_PHUTHO, ['check_out_at' => '2026-12-15 17:00:00', 'out_place' => 'away', // vào, ra ở hai chỗ
        'out_address' => 'Số 5 Nguyễn Tất Thành, Phường Nông Trang, Tỉnh Phú Thọ', 'out_distance' => 85000]);

    expect(tsNotes('Thu ngân Lan'))->toBe([
        '01 - 03: Công tác tại Đường Hùng Vương, Phường Việt Trì, Phú Thọ',
        '05 - 07: Công tác tại Võ Văn Tần, Phường Xuân Hòa, Hồ Chí Minh',
        '08: Công tác tại Đường Hùng Vương, Phường Việt Trì, Phú Thọ',
        '10: Công tác tại Đường Hùng Vương, Phường Việt Trì, Phú Thọ',
        '11: Công tác, cách cửa hàng 85 km',
        '14: Công tác tại Nguyễn Tất Thành, Phường Nông Trang, Phú Thọ',
        '15: Công tác tại Đường Hùng Vương, Phường Việt Trì, Phú Thọ; Nguyễn Tất Thành, Phường Nông Trang, Phú Thọ',
    ])->and(tsNotes('Thu ngân Mai'))->toBe([]) // không có gì để ghi: không có ô diễn giải
        ->and(tsRow('Thu ngân Lan')['notes'][0])->toMatchArray(['from' => 1, 'to' => 3, 'kind' => 'away']);
});

it('diễn giải yêu cầu sửa (chờ, đã duyệt, không duyệt) và quản lý sửa giờ, thêm công, đổi nơi kèm lý do', function () {
    StaffSetting::create(['user_id' => $this->cashier->id, 'allow_away' => true]);
    foreach ([8, 9, 10] as $d) {
        tsDay($this->cashier, $d, ['check_in_at' => sprintf('2026-12-%02d 08:40:00', $d), 'late_minutes' => 40]);
    }
    $ask = fn (string $date, string $in, string $reason) => $this->actingAs($this->cashier)
        ->post(route('attendance.requests.store'), ['date' => $date, 'check_in' => $in, 'reason' => $reason])->assertSessionHas('success');
    $last = fn () => CorrectionRequest::latest('id')->first();

    $ask('2026-12-08', '08:00', 'quên điện thoại');
    $this->actingAs($this->manager)->post(route('attendance.requests.approve', $last()))->assertSessionHas('success');
    $ask('2026-12-09', '08:05', 'máy hỏng');
    $this->actingAs($this->manager)->post(route('attendance.requests.reject', $last()), ['note' => 'Camera ghi 08:40'])->assertSessionHas('success');
    $ask('2026-12-11', '08:00', 'hết pin');
    $this->actingAs($this->manager)->post(route('attendance.requests.approve', $last()))->assertSessionHas('success');
    $ask('2026-12-14', '08:00', 'quên chấm');
    $ask('2026-12-12', '08:00', 'nhầm ngày');
    $this->actingAs($this->cashier)->delete(route('attendance.requests.cancel', $last()))->assertSessionHas('success'); // đã hủy: không ghi

    $this->actingAs($this->manager)->put(route('attendance.records.update', AttendanceRecord::whereDate('work_date', '2026-12-10')->sole()), ['check_in' => '08:10', 'reason' => 'đồng hồ sai'])
        ->assertSessionHas('success');
    $this->actingAs($this->manager)->post(route('attendance.records.store'), ['user_id' => $this->cashier->id, 'date' => '2026-12-12', 'check_in' => '08:00', 'place' => 'office', 'reason' => 'mất mạng'])
        ->assertSessionHas('success');
    $this->actingAs($this->manager)->post(route('attendance.records.review', AttendanceRecord::whereDate('work_date', '2026-12-09')->sole()), ['action' => 'away', 'note' => 'đi giao hàng'])
        ->assertSessionHas('success');

    expect(tsNotes('Thu ngân Lan'))->toBe([
        '08: Xin sửa giờ vào 08:00, lý do: quên điện thoại (đã duyệt)',
        '09: Công tác',
        '09: Xin sửa giờ vào 08:05, lý do: máy hỏng (không duyệt: Camera ghi 08:40)',
        '09: Quản lý đổi nơi làm việc thành công tác, lý do: đi giao hàng',
        '10: Quản lý sửa giờ vào 08:40 → 08:10, lý do: đồng hồ sai',
        '11: Xin thêm công vào 08:00, lý do: hết pin (đã duyệt)',
        '12: Quản lý thêm công, lý do: mất mạng',
        '14: Xin thêm công vào 08:00, lý do: quên chấm (chờ duyệt)',
    ]);
});

it('Tổng hợp: nửa công cộng vào Công, cột không ai có số liệu thì ẩn; ô ngày có nơi chấm, địa chỉ, khoảng cách; công tác muộn có chấm đỏ', function () {
    tsDay($this->cashier, 1);
    tsDay($this->cashier, 2, ['workday' => 0.5, 'check_in_at' => '2026-12-02 13:00:00']);

    $data = app(AttendanceReport::class)->month('2026-12');
    expect($data['columns'])->toBe(['days', 'workdays', 'absent', 'late_count']) // Giờ làm, Công tác, Về sớm… không ai có: ẩn
        ->and(tsRow('Thu ngân Lan')['summary']['workdays'])->toEqual(1.5);

    $away = tsAway($this->cashier, 3, TS_PHUTHO, ['check_in_at' => '2026-12-03 08:40:00', 'late_minutes' => 40]);
    expect(app(AttendanceReport::class)->month('2026-12')['columns'])->toBe(['days', 'workdays', 'away_days', 'absent', 'late_count', 'late_minutes']);

    $cell = tsRow('Thu ngân Lan')['cells'][2];
    expect($cell['away'])->toBeTrue()->and($cell['late'])->toBeTrue()
        ->and($cell['recs'][0]['id'])->toBe($away->id)
        ->and($cell['recs'][0]['points'])->toBe([['kind' => 'in', 'at' => '08:40', 'place' => 'away', 'address' => TS_PHUTHO, 'distance' => '85,2 km', 'lat' => 21.3, 'lng' => 105.4]]);

    // Lịch ở trang Chấm công: ngày công tác muộn
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('month.days.2.away', true)->where('month.days.2.late', true)->where('month.days.0.away', false)->where('month.days.0.late', false));
});

it('quyền xem: tắt "xem chấm công của nhau" thì nhân viên chỉ thấy dòng và diễn giải của mình, quản lý thấy đủ; bật thì xem được nhưng không sửa', function () {
    tsAway($this->cashier, 1, TS_PHUTHO);
    tsAway($this->other, 2, TS_PHUTHO);
    $rows = fn (User $u) => collect($this->actingAs($u)->get(route('attendance.timesheet', ['month' => '2026-12']))->assertOk()->viewData('page')['props']['data']['rows']);

    // Tắt (mặc định)
    $mine = $rows($this->cashier);
    expect($mine->pluck('name')->all())->toBe(['Thu ngân Lan'])
        ->and($mine[0]['notes'][0]['text'])->toStartWith('Công tác tại');
    $this->actingAs($this->cashier)->get(route('attendance.timesheet.export', ['month' => '2026-12']))->assertForbidden();
    $this->actingAs($this->cashier)->get(route('attendance.timesheet.user', ['user' => $this->other->id, 'month' => '2026-12']))->assertForbidden();
    $all = $rows($this->manager);
    expect($all->pluck('name')->all())->toContain('Thu ngân Lan', 'Thu ngân Mai', 'Quản lý Hà')
        ->and($all->firstWhere('name', 'Thu ngân Mai')['notes'])->toHaveCount(1);

    // Bật: thấy của nhau, không sửa được
    AttendanceSettings::save(['allow_view_others' => true]);
    expect($rows($this->cashier)->firstWhere('name', 'Thu ngân Mai')['notes'])->toHaveCount(1);
    $this->actingAs($this->cashier)->get(route('attendance.timesheet', ['month' => '2026-12']))->assertInertia(fn ($page) => $page->where('canManage', false));
    $rec = AttendanceRecord::where('user_id', $this->other->id)->sole();
    $this->actingAs($this->cashier)->put(route('attendance.records.update', $rec), ['check_in' => '07:55', 'reason' => 'Sửa'])->assertForbidden();
});

it('Excel giống trang Bảng công: một sheet có Tổng hợp, Chi tiết theo ngày tô màu, Diễn giải, Chú giải; in A4 ngang vừa một trang ngang', function () {
    tsAway($this->cashier, 1, TS_PHUTHO);
    tsAway($this->cashier, 2, TS_PHUTHO, ['check_in_at' => '2026-12-02 08:45:00', 'late_minutes' => 45]);
    tsDay($this->cashier, 3, ['workday' => 0.5, 'check_in_at' => '2026-12-03 13:00:00']);
    tsDay($this->cashier, 4, ['check_in_at' => '2026-12-04 08:40:00', 'late_minutes' => 40]);
    tsDay($this->cashier, 5, ['mode' => 'hours', 'workday' => null, 'check_out_at' => '2026-12-05 17:30:00', 'worked_minutes' => 570]);
    CorrectionRequest::create(['user_id' => $this->cashier->id, 'user_name' => 'Thu ngân Lan', 'work_date' => '2026-12-07', 'check_in' => '08:00', 'reason' => '=1+1', 'status' => 'pending']);
    Setting::putJson('store_info', ['name' => 'Tạp hóa Hà']);

    // Tải qua trang rồi đọc lại file thật
    $file = $this->actingAs($this->manager)->get(route('attendance.timesheet.export', ['month' => '2026-12']))->assertOk()
        ->assertDownload('bang-cong-2026-12.xlsx')->baseResponse->getFile();
    $book = IOFactory::createReader('Xlsx')->load($file->getPathname());
    $sheet = $book->getActiveSheet();
    $rows = $sheet->toArray(null, false, false);
    $find = fn (string $name) => collect($rows)->keys()->filter(fn ($i) => str_starts_with((string) $rows[$i][0], $name))->map(fn ($i) => $i + 1)->values()->all();
    $at = fn (string $label) => $find($label)[0];

    expect($book->getSheetCount())->toBe(1)
        ->and($rows[0][0])->toBe('Bảng công tháng 12/2026 – Tạp hóa Hà')
        ->and([$at('Tổng hợp'), $at('Chi tiết theo ngày'), $at('Diễn giải'), $at('Chú giải')])->toBe(collect([$at('Tổng hợp'), $at('Chi tiết theo ngày'), $at('Diễn giải'), $at('Chú giải')])->sort()->values()->all());

    // 1. Tổng hợp: đúng cột, đúng thứ tự như trên trang, chỉ ghi số
    [$sum, $grid, $note] = $find('Thu ngân Lan');
    $head = array_values(array_filter($rows[$at('Tổng hợp')], fn ($v) => $v !== null));
    expect($head)->toBe(['Nhân viên', 'Ngày đi làm', 'Công', 'Công tác', 'Giờ làm', 'Vắng', 'Muộn', 'Thời gian muộn', 'Chốt công'])
        ->and(array_values(array_filter($rows[$sum - 1], fn ($v) => $v !== null)))->toEqual(['Thu ngân Lan', 5, 3.5, 2, '9 giờ 30 phút', 7, 2, '1 giờ 25 phút', 'Chưa chốt']);

    // 2. Chi tiết theo ngày: 31 cột ngày có thứ; giờ vào / giờ ra; màu như trên trang
    $cell = fn (int $day, ?int $row = null) => $sheet->getCell([$day + 1, $row ?? $grid]);
    $fill = fn (int $day) => $sheet->getStyle($cell($day)->getCoordinate())->getFill()->getStartColor()->getRGB();
    $dayRow = $at('Chi tiết theo ngày') + 1;
    expect($cell(1, $dayRow)->getValue())->toBe("1\nT3")->and($cell(31, $dayRow)->getValue())->toBe("31\nT5")
        ->and($cell(1)->getValue())->toBe('08:00')->and($fill(1))->toBe('DBEAFE')           // công tác
        ->and($sheet->getStyle($cell(2)->getCoordinate())->getFont()->getColor()->getRGB())->toBe('DC2626') // công tác mà muộn
        ->and($cell(3)->getValue())->toBe("13:00\n½ công")->and($fill(3))->toBe('DCFCE7')
        ->and($fill(4))->toBe('FBE8C8')                                                      // muộn
        ->and($cell(5)->getValue())->toBe("08:00\n17:30")
        ->and($cell(6)->getValue())->toBeNull()->and($fill(6))->toBe('E5E7EB')              // Chủ nhật nghỉ
        ->and($cell(8)->getValue())->toBe('Vắng')->and($fill(8))->toBe('FEE2E2')
        ->and($cell(20)->getValue())->toBeNull();

    // 3. Diễn giải: mỗi người một dòng; chữ người dùng nhập không thành công thức
    expect($rows[$note - 1][1])->toBe('01 - 02: Công tác tại Đường Hùng Vương, Phường Việt Trì, Phú Thọ; 07: Xin thêm công vào 08:00, lý do: =1+1 (chờ duyệt)')
        ->and($cell(1, $note)->isFormula())->toBeFalse();

    // Khổ in
    $page = $sheet->getPageSetup();
    expect($page->getOrientation())->toBe('landscape')->and($page->getPaperSize())->toBe(9)
        ->and($page->getFitToPage())->toBeTrue()->and($page->getFitToWidth())->toBe(1)->and($page->getFitToHeight())->toBe(0)
        ->and($page->getRowsToRepeatAtTop())->toBe([$dayRow, $dayRow])
        ->and($sheet->getFreezePane())->toBe('B1');
    $width = collect(range(1, 32))->sum(fn ($i) => $sheet->getColumnDimensionByColumn($i)->getWidth()) * 7 / 96; // inch
    expect($width)->toBeLessThan(11.69 * 1.05); // gần đúng khổ giấy: chữ không bị thu nhỏ khi in
});

it('Excel: tên có dấu = đầu dòng vẫn là chữ; tháng 2 đủ mọi cột vẫn chia vừa 28 cột ngày', function () {
    $this->cashier->update(['name' => '=HYPERLINK("http://x")']);
    $sheet = TimesheetXlsx::build(app(AttendanceReport::class)->month('2026-12'))->getActiveSheet();
    $cells = collect($sheet->getCoordinates())->map(fn ($c) => $sheet->getCell($c));
    expect($cells->contains(fn ($c) => $c->getValue() === '=HYPERLINK("http://x")'))->toBeTrue()
        ->and($cells->contains(fn ($c) => $c->isFormula()))->toBeFalse();

    foreach ([28, 29, 30, 31] as $n) {
        $spans = TimesheetXlsx::spans(array_keys(TimesheetXlsx::COLS), $n);
        expect(array_sum($spans))->toBe($n)->and(min($spans))->toBeGreaterThanOrEqual(2);
    }
    expect(TimesheetXlsx::duration(25))->toBe('25 phút')->and(TimesheetXlsx::duration(85))->toBe('1 giờ 25 phút')->and(TimesheetXlsx::duration(120))->toBe('2 giờ');
});
