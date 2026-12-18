<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Services\AttendanceReport;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\PlaceName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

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

/** "03: Công tác tại Phú Thọ". */
function tsNotes(string $name): array
{
    return array_map(fn (array $n) => $n['days'].': '.$n['text'], tsRow($name)['notes']);
}

it('tên nơi công tác: khác tỉnh ghi tỉnh, cùng tỉnh ghi phường / xã, nhận cả địa chỉ kiểu Google', function () {
    expect(PlaceName::province(TS_PHUTHO))->toBe('Phú Thọ')
        ->and(PlaceName::province('12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh, Việt Nam'))->toBe('Hồ Chí Minh')
        ->and(PlaceName::province('12 Lê Lợi, Bến Nghé, TP. HCM'))->toBe('Hồ Chí Minh')
        ->and(PlaceName::province('12 Lê Lợi'))->toBeNull()
        ->and(PlaceName::province(null))->toBeNull()
        ->and(PlaceName::short(TS_PHUTHO, 'Hồ Chí Minh'))->toBe('Phú Thọ')
        ->and(PlaceName::short(TS_Q3, 'Hồ Chí Minh'))->toBe('Phường Xuân Hòa')
        ->and(PlaceName::short('12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh', 'Hồ Chí Minh'))->toBe('Quận 1')
        ->and(PlaceName::short(TS_PHUTHO, null))->toBe('Phường Việt Trì, Phú Thọ') // chưa biết tỉnh cửa hàng
        ->and(PlaceName::short('12 Lê Lợi', 'Hồ Chí Minh'))->toBe('12 Lê Lợi')
        ->and(PlaceName::short(null, 'Hồ Chí Minh'))->toBeNull();
});

it('diễn giải công tác: gộp các ngày liền nhau cùng nơi (ngày nghỉ xen giữa vẫn liền), khác nơi hoặc đi làm tại cửa hàng thì tách', function () {
    tsDay($this->other, 1, ['in_address' => 'Chợ Bến Thành, Phường Bến Thành, Thành phố Hồ Chí Minh']); // tỉnh của cửa hàng

    tsAway($this->cashier, 1, TS_PHUTHO);
    tsAway($this->cashier, 2, 'Số 5 Nguyễn Tất Thành, Phường Nông Trang, Tỉnh Phú Thọ'); // khác phường, cùng tỉnh: vẫn gộp
    tsAway($this->cashier, 3, TS_PHUTHO);
    tsDay($this->cashier, 4);
    tsAway($this->cashier, 5, TS_Q3);      // thứ Bảy
    tsAway($this->cashier, 7, TS_Q3);      // thứ Hai, Chủ nhật 6 nghỉ
    tsAway($this->cashier, 8, TS_PHUTHO);
    // ngày 9 vắng
    tsAway($this->cashier, 10, TS_PHUTHO);
    tsAway($this->cashier, 11, null);      // không có địa chỉ
    tsAway($this->cashier, 12, TS_PHUTHO, ['status' => 'rejected']); // bị từ chối: không ghi

    expect(tsNotes('Thu ngân Lan'))->toBe([
        '01 - 03: Công tác tại Phú Thọ',
        '05 - 07: Công tác tại Phường Xuân Hòa',
        '08: Công tác tại Phú Thọ',
        '10: Công tác tại Phú Thọ',
        '11: Công tác, cách cửa hàng 85 km',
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
    expect(app(AttendanceReport::class)->month('2026-12')['columns'])->toBe(['days', 'workdays', 'absent', 'late_count', 'away_days']);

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

it('Excel: thứ tự cột như Bảng công, không còn cột Nửa công, có cột Diễn giải', function () {
    tsAway($this->cashier, 1, TS_PHUTHO);
    tsAway($this->cashier, 2, TS_PHUTHO);
    tsDay($this->cashier, 3, ['workday' => 0.5]);
    CorrectionRequest::create(['user_id' => $this->cashier->id, 'user_name' => 'Thu ngân Lan', 'work_date' => '2026-12-04', 'check_in' => '08:00', 'reason' => 'hết pin', 'status' => 'pending']);

    $rows = app(AttendanceReport::class)->exportRows('2026-12')['rows'];
    $head = $rows[0];
    $at = fn (string $label) => array_search($label, $head, true);
    expect($head)->not->toContain('Nửa công (ngày)')
        ->and(end($head))->toBe('Diễn giải')
        ->and($at('Công') < $at('Vắng (ngày)') && $at('Vắng (ngày)') < $at('Đi trễ (lần)') && $at('Đi trễ (phút)') < $at('Công tác (ngày)'))->toBeTrue();
    $lan = collect($rows)->first(fn ($r) => $r[0] === 'Thu ngân Lan');
    expect(count($lan))->toBe(count($head))
        ->and($lan[$at('Công')])->toEqual(2.5)
        ->and($lan[$at('Công tác (ngày)')])->toBe(2)
        ->and($lan[$at('Diễn giải')])->toBe('01 - 02: Công tác tại Phường Việt Trì, Phú Thọ; 04: Xin thêm công vào 08:00, lý do: hết pin (chờ duyệt)');
    $this->actingAs($this->manager)->get(route('attendance.timesheet.export', ['month' => '2026-12']))->assertOk();
});
