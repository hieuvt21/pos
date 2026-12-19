<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\Holiday;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Services\AttendanceReport;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\Geo;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Support\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

// Cửa hàng ở (10.7769, 106.7009); 0.009 độ vĩ ~ 1 km
const CC_LAT = 10.7769;
const CC_LNG = 106.7009;

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->manager = ccUser('manager', 'Quản lý Hà');
    $this->cashier = ccUser('cashier', 'Thu ngân Lan');
    $this->other = ccUser('cashier', 'Thu ngân Mai');
    // Không tra địa chỉ ở đây (xem AttendanceUpgradeTest), và không bao giờ gọi mạng thật trong test
    AttendanceSettings::save(['lat' => CC_LAT, 'lng' => CC_LNG, 'radius' => 100, 'start_time' => '08:00', 'grace_minutes' => 10, 'address_source' => 'off']);
    Http::preventStrayRequests();
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(8, 15));
});

function ccUser(?string $role, string $name = 'Nhân viên'): User
{
    $u = User::factory()->create(['name' => $name]);
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

function ccHere(float $offsetLat = 0, ?float $accuracy = 15): array
{
    return ['lat' => CC_LAT + $offsetLat, 'lng' => CC_LNG, 'accuracy' => $accuracy];
}

function ccPunch(User $u, string $action, array $loc = [], array $extra = [])
{
    return test()->actingAs($u)->post(route('attendance.punch'), ['action' => $action] + $loc + $extra);
}

it('chặn người không có quyền; menu hiện cho nhân viên chấm công, không có nút tắt (có Bảng công của mình)', function () {
    $this->get(route('attendance.index'))->assertRedirect(route('login'));
    $this->actingAs(ccUser(null))->get(route('attendance.index'))->assertForbidden();
    $this->actingAs($this->cashier)->get(route('attendance.index'))->assertOk();

    $labels = collect(app(ModuleRegistry::class)->navigation($this->cashier))->pluck('items')->flatten(1)->pluck('label');
    expect($labels)->toContain('Chấm công')->toContain('Bảng công')->not->toContain('Theo ngày')->not->toContain('Cài đặt chấm công');
    expect(collect(app(ModuleRegistry::class)->shortcuts($this->cashier))->pluck('label'))->not->toContain('Chấm công');
});

it('phân loại vị trí: trong bán kính, công tác, chưa rõ', function () {
    $s = AttendanceSettings::get();

    expect(Geo::classify(CC_LAT + 0.0005, CC_LNG, 20, $s)['place'])->toBe('office')     // ~55 m
        ->and(Geo::classify(CC_LAT + 0.009, CC_LNG, 50, $s)['place'])->toBe('away')     // ~1 km
        ->and(Geo::classify(CC_LAT + 0.0015, CC_LNG, 300, $s)['place'])->toBe('unknown') // ~167 m nhưng sai số 300 m
        ->and(Geo::classify(null, null, null, $s)['place'])->toBe('unknown')
        ->and(Geo::classify(CC_LAT, CC_LNG, 10, ['lat' => null, 'lng' => null, 'radius' => 100])['place'])->toBe('unknown')
        ->and(Geo::label(3240))->toBe('3,2 km')
        ->and(Geo::label(35))->toBe('35 m');
});

it('chấm 1 lần/ngày: ghi giờ, vị trí, đi trễ; không chấm lần hai, không cần chấm ra', function () {
    ccPunch($this->cashier, 'in', ccHere())->assertRedirect(route('attendance.index'))->assertSessionHas('success');

    $r = AttendanceRecord::sole();
    expect($r->mode)->toBe('daily')
        ->and($r->place)->toBe('office')
        ->and($r->in_distance)->toBe(0)
        ->and($r->late_minutes)->toBe(15)
        ->and((float) $r->workday)->toBe(1.0)
        ->and($r->user_name)->toBe('Thu ngân Lan')
        ->and($r->check_in_at->format('H:i'))->toBe('08:15');

    ccPunch($this->cashier, 'in', ccHere())->assertSessionHasErrors('action');
    ccPunch($this->cashier, 'out', ccHere())->assertSessionHasErrors('action');
    expect(AttendanceRecord::count())->toBe(1);
});

it('trong số phút cho phép thì không tính trễ; ngoài bán kính: chưa có quyền công tác thì từ chối, có quyền thì ghi công tác', function () {
    $this->travelTo(now()->setTime(8, 9));
    ccPunch($this->cashier, 'in', ccHere(0.009, 30))->assertSessionHasErrors('action');
    expect(session('errors')->first('action'))->toContain('chưa được cấp quyền công tác')
        ->and(AttendanceRecord::count())->toBe(0);

    StaffSetting::create(['user_id' => $this->cashier->id, 'allow_away' => true]);
    ccPunch($this->cashier, 'in', ccHere(0.009, 30))->assertSessionHas('success');

    $r = AttendanceRecord::sole();
    expect($r->late_minutes)->toBe(0)
        ->and($r->place)->toBe('away')
        ->and($r->in_distance)->toBeGreaterThan(900);
});

it('phải có GPS đủ chính xác mới chấm được; cửa hàng chưa cài vị trí thì chấm ở đâu cũng được', function () {
    ccPunch($this->cashier, 'in')->assertSessionHasErrors(['action' => 'Chưa lấy được vị trí GPS. Bật định vị cho trình duyệt rồi thử lại.']);
    ccPunch($this->cashier, 'in', ccHere(0.0015, 300))->assertSessionHasErrors('action'); // sai số 300 m: chưa rõ
    expect(AttendanceRecord::count())->toBe(0);

    AttendanceSettings::save(['lat' => null, 'lng' => null]);
    ccPunch($this->cashier, 'in')->assertSessionHasErrors('action'); // vẫn cần GPS
    ccPunch($this->cashier, 'in', ccHere(0.05, 40))->assertSessionHas('success');
    expect(AttendanceRecord::sole()->place)->toBe('unknown');
});

it('giờ cho chấm công: ngoài khoảng thì không chấm vào, không chấm ra; khoảng qua đêm', function () {
    StaffSetting::create(['user_id' => $this->cashier->id, 'mode' => 'hours']);
    AttendanceSettings::save(['punch_from' => '07:00', 'punch_to' => '18:00']);
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('shop.punch_from', '07:00')->where('shop.punch_to', '18:00')->where('me.allow_away', false));

    $this->travelTo(now()->setTime(6, 50));
    ccPunch($this->cashier, 'in', ccHere())->assertSessionHasErrors(['action' => 'Chỉ chấm công được từ 07:00 đến 18:00.']);
    $this->travelTo(now()->setTime(7, 0));
    ccPunch($this->cashier, 'in', ccHere())->assertSessionHas('success');
    $this->travelTo(now()->setTime(18, 1));
    ccPunch($this->cashier, 'out', ccHere())->assertSessionHasErrors('action');
    expect(AttendanceRecord::sole()->check_out_at)->toBeNull();

    expect(AttendanceSettings::inWindow('23:30', '22:00', '06:00'))->toBeTrue()
        ->and(AttendanceSettings::inWindow('05:59', '22:00', '06:00'))->toBeTrue()
        ->and(AttendanceSettings::inWindow('12:00', '22:00', '06:00'))->toBeFalse()
        ->and(AttendanceSettings::inWindow('06:30', '07:00', null))->toBeFalse()
        ->and(AttendanceSettings::inWindow('23:59', null, null))->toBeTrue()
        ->and(AttendanceSettings::windowText(null, '18:00'))->toBe('đến 18:00');
});

it('chấm theo giờ: nhiều lượt vào/ra, cộng giờ làm, chỉ lượt đầu xét trễ', function () {
    StaffSetting::create(['user_id' => $this->cashier->id, 'mode' => 'hours', 'allow_away' => true]);

    ccPunch($this->cashier, 'in', ccHere());
    ccPunch($this->cashier, 'in', ccHere())->assertSessionHasErrors('action'); // đang trong ca
    $this->travelTo(now()->setTime(12, 0));
    ccPunch($this->cashier, 'out', ccHere(0.009, 20));
    $this->travelTo(now()->setTime(13, 30));
    ccPunch($this->cashier, 'in', ccHere());
    $this->travelTo(now()->setTime(17, 30));
    ccPunch($this->cashier, 'out', ccHere());

    $rows = AttendanceRecord::orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->worked_minutes)->toBe(225)
        ->and($rows[0]->late_minutes)->toBe(15)
        ->and($rows[0]->place)->toBe('away') // ra ca ở ngoài -> cả lượt là công tác
        ->and($rows[1]->late_minutes)->toBe(0)
        ->and($rows[1]->worked_minutes)->toBe(240)
        ->and($rows[1]->workday)->toBeNull();

    $sum = app(AttendanceReport::class)->month('2026-12', [$this->cashier->id])['rows'][0]['summary'];
    expect($sum['minutes'])->toBe(465)->and($sum['days'])->toBe(1)->and($sum['away_days'])->toBe(1);
});

it('chấm theo ca: tự nhận ca theo giờ, tính trễ và về sớm, cộng công của ca', function () {
    StaffSetting::create(['user_id' => $this->cashier->id, 'mode' => 'shift']);
    $sang = Shift::create(['name' => 'Ca sáng', 'start_time' => '08:00', 'end_time' => '12:00', 'workday' => 0.5]);
    $chieu = Shift::create(['name' => 'Ca chiều', 'start_time' => '13:00', 'end_time' => '17:00', 'workday' => 0.5]);

    $this->travelTo(now()->setTime(7, 50));
    ccPunch($this->cashier, 'in', ccHere());
    ccPunch($this->cashier, 'in', ccHere(), ['shift_id' => $sang->id])->assertSessionHasErrors('action'); // đã vào ca sáng
    $this->travelTo(now()->setTime(11, 30));
    ccPunch($this->cashier, 'out', ccHere());
    $this->travelTo(now()->setTime(12, 20)); // sắp tới ca chiều (trước 60 phút)
    ccPunch($this->cashier, 'in', ccHere());
    $this->travelTo(now()->setTime(17, 0));
    ccPunch($this->cashier, 'out', ccHere());

    [$a, $b] = AttendanceRecord::orderBy('id')->get()->all();
    expect($a->shift_id)->toBe($sang->id)
        ->and($a->late_minutes)->toBe(0)
        ->and($a->early_minutes)->toBe(30)
        ->and($b->shift_id)->toBe($chieu->id)
        ->and($b->shift_name)->toBe('Ca chiều');

    $sum = app(AttendanceReport::class)->month('2026-12', [$this->cashier->id])['rows'][0]['summary'];
    expect($sum['workdays'])->toBe(1.0)->and($sum['early_count'])->toBe(1);
});

it('gợi ý ca: đang diễn ra, sắp bắt đầu, hoặc ca kế tiếp', function () {
    $svc = app(AttendanceService::class);
    Shift::create(['name' => 'Sáng', 'start_time' => '08:00', 'end_time' => '12:00', 'workday' => 0.5]);
    Shift::create(['name' => 'Chiều', 'start_time' => '13:00', 'end_time' => '17:00', 'workday' => 0.5]);
    $shifts = $svc->shifts();

    expect($svc->suggestShift($shifts, [], now()->setTime(9, 0))->name)->toBe('Sáng')
        ->and($svc->suggestShift($shifts, [], now()->setTime(12, 30))->name)->toBe('Chiều')
        ->and($svc->suggestShift($shifts, [$shifts[0]->id], now()->setTime(9, 0))->name)->toBe('Chiều')
        ->and($svc->suggestShift($shifts, [], now()->setTime(18, 0)))->toBeNull();
});

it('quên chấm ra: hôm sau hiện trong danh sách cần xem; quản lý sửa giờ thì có lịch sử', function () {
    StaffSetting::create(['user_id' => $this->cashier->id, 'mode' => 'hours']);
    ccPunch($this->cashier, 'in', ccHere());
    $this->travelTo(now()->addDay()->setTime(9, 0));

    $r = AttendanceRecord::sole();
    expect($r->state())->toBe('missing_out')->and($r->needsReview())->toBeTrue();
    expect(collect(app(AttendanceReport::class)->needsReview())->pluck('id'))->toContain($r->id);

    $this->actingAs($this->manager)->put(route('attendance.records.update', $r), ['check_in' => '08:15', 'check_out' => '17:00', 'reason' => 'Quên bấm ra'])
        ->assertSessionHas('success');
    $r->refresh();
    expect($r->worked_minutes)->toBe(525)
        ->and($r->state())->toBe('done')
        ->and($r->needsReview())->toBeFalse()
        ->and($r->history[0]['action'])->toBe('edit')
        ->and($r->history[0]['changes']['out'])->toBe([null, '17:00']);
});

it('quản lý: xác nhận công tác, chuyển thành tại cửa hàng, từ chối rồi bỏ từ chối', function () {
    StaffSetting::create(['user_id' => $this->cashier->id, 'allow_away' => true]);
    ccPunch($this->cashier, 'in', ccHere(0.009, 20));
    StaffSetting::where('user_id', $this->cashier->id)->update(['allow_away' => false]); // bị bỏ quyền: lượt công tác hiện lại ở Cần xem
    $r = AttendanceRecord::sole();
    expect($r->needsReview())->toBeTrue();

    $this->actingAs($this->cashier)->post(route('attendance.records.review', $r), ['action' => 'confirm'])->assertForbidden();

    $this->actingAs($this->manager)->post(route('attendance.records.review', $r), ['action' => 'office'])->assertSessionHasErrors('note');
    $this->actingAs($this->manager)->post(route('attendance.records.review', $r), ['action' => 'office', 'note' => 'GPS lệch'])->assertSessionHas('success');
    expect($r->refresh()->place)->toBe('office')->and($r->needsReview())->toBeFalse();

    $this->actingAs($this->manager)->post(route('attendance.records.review', $r), ['action' => 'reject', 'note' => 'Bấm nhầm ở nhà']);
    expect($r->refresh()->status)->toBe('rejected')->and($r->review_note)->toBe('Bấm nhầm ở nhà');
    expect(app(AttendanceReport::class)->month('2026-12', [$this->cashier->id])['rows'][0]['summary'])
        ->days->toBe(0)->rejected->toBe(1);

    // Bị từ chối thì nhân viên chấm lại được
    ccPunch($this->cashier, 'in', ccHere())->assertSessionHas('success');

    $this->actingAs($this->manager)->post(route('attendance.records.review', $r), ['action' => 'restore']);
    expect($r->refresh()->status)->toBe('valid')->and(collect($r->history)->pluck('action')->all())->toBe(['place', 'reject', 'restore']);
});

it('lượt công tác của người được cấp quyền không vào Cần xem; bị bỏ quyền hoặc quên chấm ra thì vẫn vào', function () {
    $report = app(AttendanceReport::class);
    StaffSetting::create(['user_id' => $this->cashier->id, 'allow_away' => true]);
    ccPunch($this->cashier, 'in', ccHere(0.009, 20))->assertSessionHas('success');
    $r = AttendanceRecord::sole();
    expect($r->place)->toBe('away')->and($r->needsReview())->toBeFalse()
        ->and($report->needsReview())->toBe([])->and($report->needsReviewCount())->toBe(0);
    $this->actingAs($this->manager)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload->where('board.review', [])));

    StaffSetting::where('user_id', $this->cashier->id)->update(['allow_away' => false]);
    expect($r->refresh()->needsReview())->toBeTrue()->and($report->needsReviewCount())->toBe(1);

    StaffSetting::create(['user_id' => $this->other->id, 'mode' => 'hours', 'allow_away' => true]);
    ccPunch($this->other, 'in', ccHere(0.009, 20))->assertSessionHas('success');
    $open = AttendanceRecord::where('user_id', $this->other->id)->sole();
    expect($open->needsReview())->toBeFalse();
    $this->travelTo(now()->addDay()->setTime(9, 0));
    expect($open->refresh()->needsReview())->toBeTrue()->and($report->needsReviewCount())->toBe(2);
});

it('quản lý thêm công khi nhân viên quên chấm; không cho trùng ngày hoặc tương lai', function () {
    $this->actingAs($this->manager)->post(route('attendance.records.store'), [
        'user_id' => $this->other->id, 'date' => '2026-12-14', 'check_in' => '08:05', 'place' => 'office', 'reason' => 'Quên mang điện thoại',
    ])->assertSessionHas('success');

    $r = AttendanceRecord::sole();
    expect($r->source)->toBe('manual')->and($r->late_minutes)->toBe(0)->and((float) $r->workday)->toBe(1.0)->and($r->reviewed_at)->not->toBeNull();

    $this->actingAs($this->manager)->post(route('attendance.records.store'), [
        'user_id' => $this->other->id, 'date' => '2026-12-14', 'check_in' => '09:00', 'place' => 'office', 'reason' => 'x',
    ])->assertSessionHasErrors('date');
    $this->actingAs($this->manager)->post(route('attendance.records.store'), [
        'user_id' => $this->other->id, 'date' => '2026-12-16', 'check_in' => '09:00', 'place' => 'office', 'reason' => 'x',
    ])->assertSessionHasErrors('date');
    $this->actingAs($this->manager)->post(route('attendance.records.store'), [
        'user_id' => $this->other->id, 'date' => '2026-12-13', 'check_in' => '09:00', 'place' => 'office',
    ])->assertSessionHasErrors('reason');
});

it('thông báo khi chấm công: gửi quản lý, không gửi chính mình; bật xem của nhau thì gửi mọi nhân viên', function () {
    StaffSetting::create(['user_id' => $this->cashier->id, 'allow_away' => true]);
    ccPunch($this->cashier, 'in', ccHere(0.009, 20));

    $n = AppNotification::where('user_id', $this->manager->id)->sole();
    expect($n->title)->toBe('Thu ngân Lan đã chấm công')
        ->and($n->body)->toStartWith('08:15 · Công tác, cách')
        ->and($n->url)->toBe('/attendance?date=2026-12-15#theo-ngay')
        ->and($n->data['lat'])->toBe(CC_LAT + 0.009);
    expect(AppNotification::where('user_id', $this->cashier->id)->count())->toBe(0)
        ->and(AppNotification::where('user_id', $this->other->id)->count())->toBe(0);

    AttendanceSettings::save(['allow_view_others' => true]);
    ccPunch($this->other, 'in', ccHere());
    expect(AppNotification::where('user_id', $this->cashier->id)->sole()->body)->toBe('08:15 · Tại cửa hàng')
        ->and(AppNotification::where('user_id', $this->other->id)->count())->toBe(0);

    AttendanceSettings::save(['notify' => false]);
    AttendanceRecord::query()->update(['status' => 'rejected']);
    $before = AppNotification::count();
    ccPunch($this->other, 'in', ccHere());
    expect(AppNotification::count())->toBe($before);
});

it('xem của mọi người: mặc định chỉ quản lý; bật cài đặt thì nhân viên xem được (không sửa được)', function () {
    $this->actingAs($this->cashier)->get(route('attendance.board'))->assertForbidden();
    $this->actingAs($this->cashier)->get(route('attendance.timesheet.export'))->assertForbidden();
    // Bảng công: nhân viên chỉ thấy dòng của mình, không xem chi tiết người khác
    $this->actingAs($this->cashier)->get(route('attendance.timesheet'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('Attendance/Timesheet', false)->where('canBoard', false)
            ->has('data.rows', 1)->where('data.rows.0.id', $this->cashier->id));
    $this->actingAs($this->cashier)->getJson(route('attendance.timesheet.user', ['user' => $this->other->id]))->assertForbidden();
    $this->actingAs($this->cashier)->getJson(route('attendance.timesheet.user', ['user' => $this->cashier->id]))->assertOk();
    // Phần Theo ngày (cuối trang Chấm công) chỉ có dữ liệu cho người được xem
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('canBoard', false)->where('board', null));
    $this->actingAs($this->manager)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('canBoard', true)->missing('board')
            ->loadDeferredProps(fn ($reload) => $reload->where('board.canManage', true)->where('board.date', '2026-12-15')));

    AttendanceSettings::save(['allow_view_others' => true]);
    ccPunch($this->other, 'in', ccHere());
    $this->actingAs($this->cashier)->get(route('attendance.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('Attendance/Index', false)->where('canBoard', true)
            ->loadDeferredProps(fn ($reload) => $reload->where('board.canManage', false)->where('board.review', [])
                ->where('board.requests', [])->where('board.day.counts.present', 1)));
    $this->actingAs($this->cashier)->post(route('attendance.records.store'), [])->assertForbidden();
});

it('trang Theo ngày: ai chưa chấm, ai đang trong ca; bỏ người tắt theo dõi', function () {
    StaffSetting::create(['user_id' => $this->manager->id, 'tracked' => false]);
    ccPunch($this->cashier, 'in', ccHere());

    $day = app(AttendanceReport::class)->day('2026-12-15');
    $states = collect($day['rows'])->pluck('state', 'name');
    expect($states['Thu ngân Lan'])->toBe('done')
        ->and($states['Thu ngân Mai'])->toBe('absent')
        ->and($states->has('Quản lý Hà'))->toBeFalse()
        ->and($day['counts']['late'])->toBe(1);
});

it('bảng công tháng: ô từng ngày, tổng hợp và xuất Excel', function () {
    StaffSetting::create(['user_id' => $this->cashier->id, 'allow_away' => true]);
    ccPunch($this->cashier, 'in', ccHere());
    $this->travelTo(now()->addDay()->setTime(7, 55));
    ccPunch($this->cashier, 'in', ccHere(0.009, 10));

    $data = app(AttendanceReport::class)->month('2026-12');
    $row = collect($data['rows'])->firstWhere('name', 'Thu ngân Lan');
    expect($data['days'])->toHaveCount(31)
        ->and($row['cells'][14]['value'])->toBe(1.0)
        ->and($row['cells'][14]['late'])->toBeTrue()
        ->and($row['cells'][15]['away'])->toBeTrue()
        ->and($row['cells'][0])->toBeNull()
        ->and($row['summary']['workdays'])->toBe(2.0)
        ->and($row['summary']['late_count'])->toBe(1);

    $this->actingAs($this->manager)->get(route('attendance.timesheet', ['month' => '2026-12']))->assertOk()
        ->assertInertia(fn ($page) => $page->component('Attendance/Timesheet', false)->where('month', '2026-12'));
    $this->actingAs($this->manager)->getJson(route('attendance.timesheet.user', ['user' => $this->cashier->id, 'month' => '2026-12']))
        ->assertOk()->assertJsonCount(2, 'records');

    $res = $this->actingAs($this->manager)->get(route('attendance.timesheet.export', ['month' => '2026-12']));
    $res->assertOk()->assertDownload('bang-cong-2026-12.xlsx');
});

it('cài đặt: lưu vị trí, ca, cài đặt riêng nhân viên; thu ngân không vào được', function () {
    $this->actingAs($this->cashier)->get(route('attendance.settings'))->assertForbidden();
    $this->actingAs($this->manager)->get(route('attendance.settings'))->assertOk();

    $this->actingAs($this->manager)->put(route('attendance.settings.update'), [
        'lat' => 21.0285, 'lng' => 105.8542, 'radius' => 150, 'mode' => 'shift', 'start_time' => '07:30', 'grace_minutes' => 5,
        'allow_view_others' => true, 'notify' => false, 'punch_from' => '06:00', 'punch_to' => '22:00',
    ])->assertSessionHas('success');
    expect(AttendanceSettings::get())->lat->toBe(21.0285)->radius->toBe(150)->mode->toBe('shift')->notify->toBeFalse()
        ->punch_from->toBe('06:00')->punch_to->toBe('22:00');
    $this->actingAs($this->manager)->put(route('attendance.settings.update'), [
        'radius' => 100, 'mode' => 'daily', 'start_time' => '08:00', 'grace_minutes' => 10, 'punch_from' => '7h', 'punch_to' => '7h',
    ])->assertSessionHasErrors(['punch_from', 'punch_to']);
    $this->actingAs($this->manager)->put(route('attendance.settings.update'), [
        'radius' => 100, 'mode' => 'daily', 'start_time' => '08:00', 'grace_minutes' => 10, 'punch_from' => '07:00', 'punch_to' => '07:00',
    ])->assertSessionHasErrors(['punch_to' => 'Giờ kết thúc phải khác giờ bắt đầu.']);

    $this->actingAs($this->manager)->put(route('attendance.settings.update'), ['lat' => 21, 'radius' => 5, 'mode' => 'x', 'start_time' => '25:00', 'grace_minutes' => 1])
        ->assertSessionHasErrors(['lng', 'radius', 'mode', 'start_time']);

    $this->actingAs($this->manager)->post(route('attendance.settings.shifts.store'), ['name' => 'Ca tối', 'start_time' => '18:00', 'end_time' => '22:00', 'workday' => 0.5])
        ->assertSessionHas('success');
    $this->actingAs($this->manager)->post(route('attendance.settings.shifts.store'), ['name' => 'Ca tối', 'start_time' => '18:00', 'end_time' => '18:00', 'workday' => 0])
        ->assertSessionHasErrors(['name', 'end_time', 'workday']);

    $this->actingAs($this->manager)->put(route('attendance.settings.staff.update', $this->cashier), [
        'mode' => 'hours', 'start_time' => '09:00', 'tracked' => true, 'allow_away' => true, 'start_date' => '2026-12-01',
    ])->assertSessionHas('success');
    expect(app(AttendanceService::class)->profile($this->cashier->id))->mode->toBe('hours')->start_time->toBe('09:00')
        ->allow_away->toBeTrue()->start_date->toBe('2026-12-01');
    $this->actingAs($this->manager)->get(route('attendance.settings'))
        ->assertInertia(fn ($page) => $page->where('staff', fn ($rows) => collect($rows)->firstWhere('id', $this->cashier->id)['allow_away'] === true
            && collect($rows)->firstWhere('id', $this->manager->id)['allow_away'] === false));
});

it('đổi kiểu chấm không làm đổi các lượt đã chấm', function () {
    ccPunch($this->cashier, 'in', ccHere());
    AttendanceSettings::save(['mode' => 'hours']);

    expect(AttendanceRecord::sole()->mode)->toBe('daily');
    $this->travelTo(now()->addDay()->setTime(8, 0));
    expect(fn () => app(AttendanceService::class)->checkIn($this->cashier, ccHere()))->not->toThrow(ValidationException::class);
    expect(AttendanceRecord::latest('id')->first()->mode)->toBe('hours');
});

it('trang Theo ngày cũ chuyển về cuối trang Chấm công (giữ ngày); đổi ngày ở đó chỉ tải lại phần Theo ngày', function () {
    // Menu không còn mục "Theo ngày" (kể cả quản lý)
    $labels = collect(app(ModuleRegistry::class)->navigation($this->manager))->pluck('items')->flatten(1)->pluck('label');
    expect($labels)->toContain('Chấm công')->toContain('Bảng công')->not->toContain('Theo ngày');

    $this->actingAs($this->manager)->get(route('attendance.board'))->assertRedirect(route('attendance.index').'#theo-ngay');
    $this->actingAs($this->manager)->get(route('attendance.board', ['date' => '2026-12-10']))
        ->assertRedirect(route('attendance.index', ['date' => '2026-12-10']).'#theo-ngay');

    ccPunch($this->cashier, 'in', ccHere());
    $this->actingAs($this->manager)->get(route('attendance.index', ['date' => '2026-12-14']))
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload->where('board.date', '2026-12-14')->where('board.day.counts.present', 0)));
    // Ngày tương lai, sai định dạng: về hôm nay
    $this->actingAs($this->manager)->get(route('attendance.index', ['date' => '2026-12-20']))
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload->where('board.date', '2026-12-15')->where('board.day.counts.present', 1)));
});

it('lịch tháng trên trang Chấm công: đúng giờ xanh, muộn vàng, vắng đỏ, nghỉ / lễ xám, công tác CT, giờ vào ra', function () {
    StaffSetting::create(['user_id' => $this->cashier->id, 'allow_away' => true]);
    Holiday::create(['name' => 'Nghỉ bù', 'start_date' => '2026-12-08', 'end_date' => '2026-12-08']);
    $at = fn (int $day, int $h, int $m) => $this->travelTo(now()->setDate(2026, 12, $day)->setTime($h, $m));

    $at(1, 7, 55);
    ccPunch($this->cashier, 'in', ccHere())->assertSessionHas('success');
    $at(2, 8, 20);
    ccPunch($this->cashier, 'in', ccHere())->assertSessionHas('success');
    $at(3, 7, 58);
    ccPunch($this->cashier, 'in', ccHere(0.009, 20))->assertSessionHas('success'); // công tác
    $at(15, 8, 0);

    $this->actingAs($this->cashier)->get(route('attendance.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('month.days', 31)->where('month.summary.absent', 8)->where('month.summary.late_count', 1)
            ->where('month.days.0', fn ($d) => $d['state'] === 'ontime' && $d['label'] === 'Đúng giờ' && $d['in'] === '07:55' && $d['out'] === null && ! $d['away'])
            ->where('month.days.1', fn ($d) => $d['state'] === 'late' && $d['label'] === 'Đi muộn' && $d['in'] === '08:20')
            ->where('month.days.2', fn ($d) => $d['state'] === 'ontime' && $d['away'] === true)
            ->where('month.days.3', fn ($d) => $d['state'] === 'absent' && $d['in'] === null)
            ->where('month.days.5', fn ($d) => $d['state'] === 'off' && $d['holiday'] === null) // Chủ nhật
            ->where('month.days.7', fn ($d) => $d['state'] === 'off' && $d['holiday'] === 'Nghỉ bù' && $d['label'] === 'Nghỉ lễ')
            ->where('month.days.14', fn ($d) => $d['state'] === 'none' && $d['today'] === true && $d['label'] === 'Chưa chấm công')
            ->where('month.days.15', fn ($d) => $d['future'] === true && $d['state'] === 'none')
            ->has('month.records', 3)->where('month.requests', [])->where('requestFrom', '2026-11-14'));

    // Xin sửa ngày muộn: ô có viền chờ duyệt; quản lý duyệt thì ô xanh và có chấm "đã sửa"
    $rec = AttendanceRecord::whereDate('work_date', '2026-12-02')->sole();
    $this->actingAs($this->cashier)->post(route('attendance.requests.store'), [
        'date' => '2026-12-02', 'record_id' => $rec->id, 'check_in' => '07:59', 'reason' => 'Quên điện thoại',
    ])->assertSessionHas('success');
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('month.days.1.pending', true)->has('month.requests', 1));
    $this->actingAs($this->manager)->post(route('attendance.requests.approve', CorrectionRequest::sole()))->assertSessionHas('success');
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('month.days.1', fn ($d) => $d['state'] === 'ontime' && ! $d['pending'] && count($d['edits']) === 1 && $d['in'] === '07:59'));

    // Xem tháng trước: chưa dùng chấm công nên không tính vắng
    $this->actingAs($this->cashier)->get(route('attendance.index', ['month' => '2026-11']))
        ->assertInertia(fn ($page) => $page->where('month.value', '2026-11')->has('month.days', 30)->where('month.summary.absent', 0));
});
