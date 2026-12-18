<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceLock;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Services\AttendanceLocks;
use App\Modules\Attendance\Services\AttendanceReport;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Core\Models\AppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/*
 * Đợt 14: "Công tác không tính muộn" (quyết định #94) và Chốt công (quyết định #95). Đợt 15: nhắc chốt công (quyết định #96).
 * Cửa hàng ở (10.7769, 106.7009); 0.009 độ vĩ ~ 1 km. Đóng cửa Chủ nhật. Hôm nay: thứ Ba 15/12/2026.
 * Ngày làm việc cuối tháng 12/2026: thứ Năm 31/12.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->manager = lkUser('manager', 'Quản lý Hà');
    $this->cashier = lkUser('cashier', 'Thu ngân Lan');
    $this->other = lkUser('cashier', 'Thu ngân Mai');
    AttendanceSettings::save(['lat' => 10.7769, 'lng' => 106.7009, 'radius' => 100, 'start_time' => '08:00', 'grace_minutes' => 10, 'address_source' => 'off', 'notify' => false]);
    StaffSetting::create(['user_id' => $this->cashier->id, 'allow_away' => true]);
    StaffSetting::create(['user_id' => $this->other->id, 'allow_away' => true]);
    Http::preventStrayRequests();
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(8, 30));
});

function lkUser(?string $role, string $name): User
{
    $u = User::factory()->create(['name' => $name, 'created_at' => '2026-11-01 08:00:00']);
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

/** Một lượt kiểu 1 lần/ngày (giờ vào chuẩn 08:00), trễ tính như lúc chấm. */
function lkDay(User $u, string $date, string $at = '08:00', string $place = 'office', int $late = 0): AttendanceRecord
{
    return AttendanceRecord::create(['user_id' => $u->id, 'user_name' => $u->name, 'work_date' => $date, 'mode' => 'daily', 'workday' => 1,
        'expected_start' => '08:00', 'check_in_at' => $date.' '.$at.':00', 'late_minutes' => $late, 'in_place' => $place, 'place' => $place,
        'status' => 'valid', 'source' => 'self']);
}

function lkPunch(User $u, float $offsetLat = 0)
{
    return test()->actingAs($u)->post(route('attendance.punch'), ['action' => 'in', 'lat' => 10.7769 + $offsetLat, 'lng' => 106.7009, 'accuracy' => 15]);
}

function lkSettings(bool $awayNoLate)
{
    return test()->actingAs(test()->manager)->put(route('attendance.settings.update'), [
        'lat' => 10.7769, 'lng' => 106.7009, 'radius' => 100, 'mode' => 'daily', 'start_time' => '08:00', 'grace_minutes' => 10,
        'allow_view_others' => false, 'notify' => false, 'away_no_late' => $awayNoLate,
    ]);
}

it('công tác không tính muộn: bật thì chấm công tác quá giờ không trễ; bật / tắt thì tính lại các tháng chưa chốt, tháng đã chốt giữ nguyên', function () {
    // Tắt (mặc định): công tác lúc 08:30 vẫn trễ 30 phút
    lkPunch($this->cashier, 0.009)->assertSessionHas('success');
    $lan = AttendanceRecord::where('user_id', $this->cashier->id)->sole();
    expect($lan->place)->toBe('away')->and($lan->late_minutes)->toBe(30);

    // Tháng 11: lượt công tác trễ của Lan (tháng đã chốt) và của Mai (chưa chốt)
    $lanNov = lkDay($this->cashier, '2026-11-20', '08:35', 'away', 35);
    $maiNov = lkDay($this->other, '2026-11-20', '08:40', 'away', 40);
    $office = lkDay($this->other, '2026-11-21', '08:40', 'office', 40);
    app(AttendanceLocks::class)->lock($this->cashier->id, '2026-11', $this->manager);

    lkSettings(true)->assertSessionHas('success', 'Đã lưu cài đặt chấm công. Đã tính lại đi muộn / về sớm của 2 lượt công tác.');
    expect(AttendanceSettings::get()['away_no_late'])->toBeTrue()
        ->and($lan->fresh()->late_minutes)->toBe(0)
        ->and($maiNov->fresh()->late_minutes)->toBe(0)
        ->and($lanNov->fresh()->late_minutes)->toBe(35)  // tháng đã chốt: giữ nguyên
        ->and($office->fresh()->late_minutes)->toBe(40); // tại cửa hàng: vẫn trễ

    // Đang bật: Mai chấm công tác lúc 08:30 không trễ; quản lý đổi một lượt tại cửa hàng thành công tác thì hết trễ
    lkPunch($this->other, 0.009)->assertSessionHas('success', fn ($m) => ! str_contains($m, 'trễ'));
    expect(AttendanceRecord::where('user_id', $this->other->id)->whereDate('work_date', '2026-12-15')->sole()->late_minutes)->toBe(0);
    $this->actingAs($this->manager)->post(route('attendance.records.review', $office), ['action' => 'away', 'note' => 'Đi giao hàng'])->assertSessionHas('success');
    expect($office->fresh()->late_minutes)->toBe(0);

    // Tắt lại: tính lại theo giờ như cũ (trừ tháng đã chốt)
    lkSettings(false)->assertSessionHas('success');
    expect($lan->fresh()->late_minutes)->toBe(30)
        ->and($maiNov->fresh()->late_minutes)->toBe(40)
        ->and($office->fresh()->late_minutes)->toBe(40)
        ->and($lanNov->fresh()->late_minutes)->toBe(35);

    // Lưu mà không đổi công tắc: không tính lại
    lkSettings(false)->assertSessionHas('success', 'Đã lưu cài đặt chấm công.');
});

it('nút Chốt công hiện từ ngày làm việc cuối tháng tới hết ngày 5 tháng sau, không hiện cho người không cần chấm công', function () {
    expect(AttendanceLocks::lastWorkday('2026-12'))->toBe('2026-12-31')
        ->and(AttendanceLocks::lastWorkday('2027-01'))->toBe('2027-01-30'); // 31/1/2027 là Chủ nhật

    $offer = fn () => app(AttendanceLocks::class)->offer($this->cashier->id);
    expect($offer())->toBeNull();
    $this->travelTo(now()->setDate(2026, 12, 30));
    expect($offer())->toBeNull();
    $this->travelTo(now()->setDate(2026, 12, 31));
    expect($offer())->toBe('2026-12');
    $this->travelTo(now()->setDate(2027, 1, 5)->setTime(23, 0));
    expect($offer())->toBe('2026-12');
    $this->travelTo(now()->setDate(2027, 1, 6)->setTime(8, 0));
    expect($offer())->toBeNull();

    $this->travelTo(now()->setDate(2027, 1, 2));
    lkDay($this->cashier, '2026-12-30', '08:25', 'office', 25);
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('lockOffer.month', '2026-12')->where('lockOffer.label', 'Tháng 12/2026')->where('lockOffer.deadline', '05/01')
            ->where('lockOffer.summary.late_count', 1)->where('lockOffer.pending', 0)->where('month.value', '2027-01')->where('month.lock', null));

    // Người tắt "Cần chấm công": không có nút, không tự chốt được
    StaffSetting::where('user_id', $this->other->id)->update(['tracked' => false]);
    $this->actingAs($this->other)->get(route('attendance.index'))->assertInertia(fn ($page) => $page->where('lockOffer', null)->where('month', null));
    $this->actingAs($this->other)->post(route('attendance.lock'), ['month' => '2026-12'])->assertSessionHasErrors('month');
});

it('nhân viên tự chốt: còn yêu cầu chờ duyệt thì không chốt; chốt xong không xin sửa được, quản lý phải Mở chốt mới sửa; chấm công vẫn bình thường', function () {
    $this->travelTo(now()->setDate(2026, 12, 31)->setTime(7, 50));
    $rec = lkDay($this->cashier, '2026-12-28', '08:20', 'office', 20);

    // Yêu cầu sửa đang chờ: báo lỗi, không chốt
    $this->actingAs($this->cashier)->post(route('attendance.requests.store'), ['date' => '2026-12-28', 'check_in' => '07:55', 'reason' => 'Quên điện thoại'])
        ->assertSessionHas('success');
    $this->actingAs($this->cashier)->post(route('attendance.lock'), ['month' => '2026-12'])
        ->assertSessionHasErrors(['month' => 'Còn 1 yêu cầu sửa đang chờ duyệt trong tháng 12/2026. Duyệt hoặc hủy yêu cầu rồi mới chốt được.']);
    $this->actingAs($this->cashier)->get(route('attendance.index'))->assertInertia(fn ($page) => $page->where('lockOffer.pending', 1));

    $this->actingAs($this->cashier)->delete(route('attendance.requests.cancel', CorrectionRequest::sole()))->assertSessionHas('success');
    $this->actingAs($this->cashier)->post(route('attendance.lock'), ['month' => '2026-11'])->assertSessionHasErrors('month'); // ngoài khung tự chốt
    $this->actingAs($this->cashier)->post(route('attendance.lock'), ['month' => '2026-12'])->assertSessionHas('success', 'Đã chốt công tháng 12/2026.');

    $lock = AttendanceLock::sole();
    expect($lock->isLocked())->toBeTrue()->and($lock->locked_by)->toBe($this->cashier->id)->and($lock->auto)->toBeFalse()
        ->and($lock->history)->toHaveCount(1)->and($lock->history[0])->toMatchArray(['action' => 'lock', 'by' => $this->cashier->id, 'by_name' => 'Thu ngân Lan']);
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('lockOffer', null)->where('month.lock.locked', true)->where('month.lock.text', 'Đã chốt lúc 31/12/2026 07:50 · Thu ngân Lan'));

    // Không xin sửa được nữa
    $this->actingAs($this->cashier)->post(route('attendance.requests.store'), ['date' => '2026-12-28', 'check_in' => '07:55', 'reason' => 'Quên điện thoại'])
        ->assertSessionHasErrors(['date' => 'Tháng 12/2026 đã chốt công nên không xin sửa được nữa.']);

    // Chấm công vẫn bình thường
    lkPunch($this->cashier)->assertSessionHas('success');

    // Quản lý: sửa giờ, thêm công, đổi nơi, từ chối đều bị chặn
    $msg = ['date' => 'Tháng này đã chốt công. Bấm Mở chốt trước khi sửa.'];
    $this->actingAs($this->manager)->put(route('attendance.records.update', $rec), ['check_in' => '07:55', 'reason' => 'Sửa'])->assertSessionHasErrors($msg);
    $this->actingAs($this->manager)->post(route('attendance.records.store'), [
        'user_id' => $this->cashier->id, 'date' => '2026-12-29', 'check_in' => '08:00', 'place' => 'office', 'reason' => 'Quên chấm',
    ])->assertSessionHasErrors($msg);
    $this->actingAs($this->manager)->post(route('attendance.records.review', $rec), ['action' => 'away', 'note' => 'Đi giao hàng'])->assertSessionHasErrors($msg);
    $this->actingAs($this->manager)->post(route('attendance.records.review', $rec), ['action' => 'reject', 'note' => 'Sai'])->assertSessionHasErrors($msg);
    expect($rec->fresh()->late_minutes)->toBe(20)->and($rec->fresh()->place)->toBe('office');
    $this->actingAs($this->cashier)->delete(route('attendance.locks.destroy', ['user' => $this->cashier->id, 'month' => '2026-12']))->assertForbidden();

    // Mở chốt: sửa được; Chốt lại
    $this->actingAs($this->manager)->delete(route('attendance.locks.destroy', ['user' => $this->cashier->id, 'month' => '2026-12']))->assertSessionHas('success');
    expect($lock->fresh()->isLocked())->toBeFalse()->and($lock->fresh()->history)->toHaveCount(2);
    $this->actingAs($this->manager)->put(route('attendance.records.update', $rec), ['check_in' => '07:55', 'reason' => 'Sửa'])->assertSessionHas('success');
    expect($rec->fresh()->late_minutes)->toBe(0);
    $this->actingAs($this->manager)->post(route('attendance.locks.store', ['user' => $this->cashier->id, 'month' => '2026-12']))->assertSessionHas('success');
    expect($lock->fresh())->isLocked()->toBeTrue()->locked_by->toBe($this->manager->id)->history->toHaveCount(3);

    // Duyệt yêu cầu của tháng đã chốt cũng bị chặn (yêu cầu gửi trước khi chốt lại)
    $this->actingAs($this->manager)->delete(route('attendance.locks.destroy', ['user' => $this->cashier->id, 'month' => '2026-12']));
    $this->actingAs($this->cashier)->post(route('attendance.requests.store'), ['date' => '2026-12-29', 'check_in' => '08:00', 'reason' => 'Quên chấm']);
    AttendanceLock::sole()->update(['locked_at' => now()]); // giả như đã chốt lại khi yêu cầu còn chờ
    $q = CorrectionRequest::where('status', 'pending')->sole();
    $this->actingAs($this->manager)->post(route('attendance.requests.approve', $q))->assertSessionHasErrors($msg);
    expect($q->fresh()->status)->toBe('pending');
});

it('quản lý Chốt tất cả: bỏ qua người còn yêu cầu chờ; chưa tới ngày làm việc cuối tháng thì không chốt; Bảng công và Excel ghi trạng thái chốt', function () {
    $this->actingAs($this->manager)->post(route('attendance.locks.all'), ['month' => '2026-12'])
        ->assertSessionHasErrors(['month' => 'Chỉ chốt được từ ngày làm việc cuối cùng của tháng (31/12).']);
    $this->actingAs($this->cashier)->post(route('attendance.locks.all'), ['month' => '2026-12'])->assertForbidden();

    $this->travelTo(now()->setDate(2027, 1, 2)->setTime(9, 0));
    lkDay($this->cashier, '2026-12-28');
    $this->actingAs($this->other)->post(route('attendance.requests.store'), ['date' => '2026-12-28', 'check_in' => '07:55', 'reason' => 'Quên chấm'])->assertSessionHas('success');
    $untracked = lkUser('cashier', 'Thu ngân Vy');
    StaffSetting::create(['user_id' => $untracked->id, 'tracked' => false]);

    $staff = count(app(AttendanceReport::class)->staff()); // người đang Cần chấm công (kể cả tài khoản quản trị có sẵn)
    $this->actingAs($this->manager)->post(route('attendance.locks.all'), ['month' => '2026-12'])
        ->assertSessionHas('error', 'Đã chốt công tháng 12/2026 cho '.($staff - 1).' người. Chưa chốt: Thu ngân Mai (còn 1 yêu cầu chờ duyệt).');
    $locked = AttendanceLock::whereNotNull('locked_at')->pluck('user_id')->all();
    expect($locked)->toContain($this->manager->id, $this->cashier->id)->not->toContain($this->other->id, $untracked->id)->toHaveCount($staff - 1);

    $data = app(AttendanceReport::class)->month('2026-12');
    $lan = collect($data['rows'])->firstWhere('name', 'Thu ngân Lan');
    expect($data['canClose'])->toBeTrue()
        ->and($lan['lock'])->toMatchArray(['locked' => true, 'auto' => false, 'by' => 'Quản lý Hà'])
        ->and(collect($data['rows'])->firstWhere('name', 'Thu ngân Mai')['lock'])->toBeNull();
    $rows = app(AttendanceReport::class)->exportRows('2026-12')['rows'];
    expect(array_slice($rows[0], -2))->toBe(['Chốt công', 'Diễn giải'])
        ->and(collect($rows)->first(fn ($r) => $r[0] === 'Thu ngân Lan'))->toContain('Đã chốt 02/01/2027 09:00 (Quản lý Hà)')
        ->and(collect($rows)->first(fn ($r) => $r[0] === 'Thu ngân Mai'))->toContain('Chưa chốt');

    $this->actingAs($this->manager)->get(route('attendance.timesheet', ['month' => '2026-12']))
        ->assertInertia(fn ($page) => $page->where('data.canClose', true)->where('data.rows', fn ($rows) => collect($rows)->firstWhere('name', 'Thu ngân Lan')['lock']['locked'] === true));
});

it('app tự chốt từ ngày 6 tháng sau (sau 07:00), bỏ qua người đã được Mở chốt, người còn yêu cầu chờ và người không cần chấm công', function () {
    $this->travelTo(now()->setDate(2026, 12, 28)->setTime(9, 0));
    $this->actingAs($this->other)->post(route('attendance.requests.store'), ['date' => '2026-12-28', 'check_in' => '07:55', 'reason' => 'Quên chấm'])->assertSessionHas('success');
    $untracked = lkUser('cashier', 'Thu ngân Vy');
    StaffSetting::create(['user_id' => $untracked->id, 'tracked' => false]);
    $locks = app(AttendanceLocks::class);
    $this->travelTo(now()->setDate(2027, 1, 2)->setTime(9, 0));
    $locks->lock($this->manager->id, '2026-12', $this->manager);
    $locks->unlock($this->manager->id, '2026-12', $this->manager); // quản lý đã Mở chốt cho chính mình

    // Tháng 11/2026 (trước khi có chốt công): không tự chốt
    AttendanceLocks::run(now()->setDate(2026, 12, 6)->setTime(8, 0));
    // Ngày 5 hoặc trước 07:00 ngày 6: chưa chốt
    AttendanceLocks::run(now()->setDate(2027, 1, 5)->setTime(23, 0));
    AttendanceLocks::run(now()->setDate(2027, 1, 6)->setTime(6, 59));
    expect(AttendanceLock::whereNotNull('locked_at')->count())->toBe(0);

    $this->travelTo(now()->setDate(2027, 1, 6)->setTime(7, 5));
    AttendanceLocks::run(now());
    AttendanceLocks::run(now()); // chạy lại cùng ngày: không làm gì thêm
    $lan = AttendanceLock::where('user_id', $this->cashier->id)->sole();
    expect($lan)->isLocked()->toBeTrue()->auto->toBeTrue()->locked_by->toBeNull()
        ->and($lan->history[0])->toMatchArray(['action' => 'lock', 'by' => null, 'by_name' => 'App tự chốt'])
        ->and($lan->present()['text'])->toBe('App tự chốt lúc 06/01/2027 07:05')
        ->and(AttendanceLock::where('user_id', $this->manager->id)->sole()->isLocked())->toBeFalse()
        ->and(AttendanceLock::where('user_id', $this->other->id)->exists())->toBeFalse()
        ->and(AttendanceLock::where('user_id', $untracked->id)->exists())->toBeFalse();

    // Hôm sau Mai đã được duyệt yêu cầu: lần chạy hôm sau tự chốt nốt
    $this->actingAs($this->manager)->post(route('attendance.requests.approve', CorrectionRequest::sole()))->assertSessionHas('success');
    $this->travelTo(now()->setDate(2027, 1, 7)->setTime(8, 0));
    AttendanceLocks::run(now());
    expect(AttendanceLock::where('user_id', $this->other->id)->sole()->isLocked())->toBeTrue()
        ->and(AttendanceLock::where('user_id', $this->manager->id)->sole()->isLocked())->toBeFalse();
});

/** Thông báo nhắc chốt công trên chuông của một người, mới nhất trước. */
function lkReminders(User $u): Collection
{
    return AppNotification::where('user_id', $u->id)->where('type', 'attendance.lock_reminder')->latest('id')->get();
}

it('nhắc chốt công: 16:00 ngày làm việc cuối tháng báo chuông cho người Cần chấm công chưa chốt, mỗi ngày một lần', function () {
    $untracked = lkUser('cashier', 'Thu ngân Vy');
    StaffSetting::create(['user_id' => $untracked->id, 'tracked' => false]);
    $future = lkUser('cashier', 'Thu ngân Yến');
    StaffSetting::create(['user_id' => $future->id, 'start_date' => '2027-01-04']);

    $this->travelTo(now()->setDate(2026, 12, 31)->setTime(9, 0));
    app(AttendanceLocks::class)->lock($this->manager->id, '2026-12', $this->manager);
    $this->actingAs($this->other)->post(route('attendance.requests.store'), ['date' => '2026-12-30', 'check_in' => '07:55', 'reason' => 'Quên chấm'])->assertSessionHas('success');

    // Ngày khác hoặc trước 16:00: chưa nhắc
    AttendanceLocks::remind(now()->setDate(2026, 12, 30)->setTime(17, 0));
    AttendanceLocks::remind(now()->setTime(15, 59));
    expect(AppNotification::where('type', 'attendance.lock_reminder')->count())->toBe(0);

    $this->travelTo(now()->setTime(16, 1));
    AttendanceLocks::remind(now());
    AttendanceLocks::remind(now()); // chạy lại cùng ngày: không nhắc thêm
    expect(lkReminders($this->cashier))->toHaveCount(1)
        ->and(lkReminders($this->cashier)[0]->title)->toBe('Nhớ chốt công tháng 12/2026')
        ->and(lkReminders($this->cashier)[0]->body)->toBe('Hôm nay là ngày làm việc cuối tháng 12, nhớ chốt công.')
        ->and(lkReminders($this->cashier)[0]->url)->toBe('/attendance')
        ->and(lkReminders($this->other)[0]->body)->toStartWith('Bạn còn 1 yêu cầu sửa chờ duyệt, duyệt xong mới chốt được.')
        ->and(lkReminders($this->manager))->toHaveCount(0)   // đã chốt
        ->and(lkReminders($untracked))->toHaveCount(0)
        ->and(lkReminders($future))->toHaveCount(0);

    // Hôm đó trang chỉ hiện nút ở lịch, chấm công xong chưa nhắc
    $this->actingAs($this->cashier)->get(route('attendance.index'))->assertInertia(fn ($page) => $page->where('lockOffer.month', '2026-12')->where('lockOffer.remind', false));
    $this->travelTo(now()->setTime(17, 0));
    lkPunch($this->cashier)->assertSessionHas('success');
    expect(lkReminders($this->cashier))->toHaveCount(1);
});

it('nhắc chốt công: từ đầu tháng sau tới hết ngày 5, mỗi ngày khi chấm công nhắc một lần; chốt rồi thì thôi', function () {
    $offer = fn (User $u) => $this->actingAs($u)->get(route('attendance.index'))->viewData('page')['props']['lockOffer'];

    $this->travelTo(now()->setDate(2027, 1, 2)->setTime(8, 0));
    expect($offer($this->cashier)['remind'])->toBeTrue()
        ->and(lkReminders($this->cashier))->toHaveCount(0); // chưa chấm công thì chuông chưa nhắc
    lkPunch($this->cashier)->assertSessionHas('success');
    expect(lkReminders($this->cashier))->toHaveCount(1)
        ->and(lkReminders($this->cashier)[0]->title)->toBe('Bạn chưa chốt công tháng 12/2026')
        ->and(lkReminders($this->cashier)[0]->body)->toBe('Chốt trước hết ngày 05/01, sau đó app tự chốt.');
    app(AttendanceLocks::class)->remindAfterPunch($this->cashier->id); // lượt chấm thứ hai trong ngày
    expect(lkReminders($this->cashier))->toHaveCount(1);

    // Hôm sau chưa chốt: nhắc tiếp
    $this->travelTo(now()->setDate(2027, 1, 4)->setTime(8, 0));
    lkPunch($this->cashier)->assertSessionHas('success');
    expect(lkReminders($this->cashier))->toHaveCount(2);

    // Chốt rồi: hết nhắc, trang không còn dải vàng
    $this->actingAs($this->cashier)->post(route('attendance.lock'), ['month' => '2026-12'])->assertSessionHas('success');
    $this->travelTo(now()->setDate(2027, 1, 5)->setTime(8, 0));
    lkPunch($this->cashier)->assertSessionHas('success');
    expect(lkReminders($this->cashier))->toHaveCount(2)->and($offer($this->cashier))->toBeNull();

    // Qua ngày 5: không nhắc nữa (app tự chốt)
    $this->travelTo(now()->setDate(2027, 1, 6)->setTime(8, 0));
    lkPunch($this->other)->assertSessionHas('success');
    expect(lkReminders($this->other))->toHaveCount(0);

    // Người mới vào tháng 1: không phải chốt tháng 12
    $new = lkUser('cashier', 'Thu ngân Vy');
    $new->forceFill(['created_at' => '2027-01-02 08:00:00'])->save();
    $this->travelTo(now()->setDate(2027, 1, 5)->setTime(8, 0));
    lkPunch($new)->assertSessionHas('success');
    expect(lkReminders($new))->toHaveCount(0)->and($offer($new))->toBeNull();
});
