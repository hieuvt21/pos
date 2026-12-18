<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\Holiday;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\PunchReminder;
use App\Modules\Core\Models\AppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/*
 * Nhắc chấm công trước giờ vào (quyết định #102). Giờ vào chung 08:00, nhắc trước 15 phút, thôi nhắc sau 08:30.
 * Hôm nay: thứ Ba 15/12/2026; đóng cửa Chủ nhật.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->cashier = prUser('Thu ngân Lan');
    $this->other = prUser('Thu ngân Mai');
    AttendanceSettings::save(['start_time' => '08:00', 'grace_minutes' => 10, 'address_source' => 'off']);
    Http::preventStrayRequests();
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(7, 0));
});

function prUser(string $name): User
{
    $u = User::factory()->create(['name' => $name, 'created_at' => '2026-11-01 08:00:00']);
    $u->assignRole('cashier');

    return $u;
}

/** Chạy việc theo giờ lúc `$time` của hôm nay (hoặc ngày `$date`). */
function prRun(string $time, ?string $date = null): void
{
    [$h, $m] = explode(':', $time);
    $at = now()->setTime((int) $h, (int) $m);
    test()->travelTo($date ? $at->setDateFrom($date) : $at);
    PunchReminder::run(now());
}

function prBodies(User $u): array
{
    return AppNotification::where('user_id', $u->id)->where('type', PunchReminder::TYPE)->orderBy('id')->pluck('body')->all();
}

it('nhắc từ 15 phút trước giờ vào, mỗi người mỗi ngày một lần, chỉ gửi cho chính người đó', function () {
    prRun('07:44');
    expect(AppNotification::where('type', PunchReminder::TYPE)->count())->toBe(0);

    // Mai có giờ vào riêng 09:00: chưa tới lượt
    StaffSetting::create(['user_id' => $this->other->id, 'start_time' => '09:00']);
    prRun('07:45');
    prRun('07:50');
    expect(prBodies($this->cashier))->toBe(['Sắp tới giờ làm (08:00), nhớ chấm công.'])
        ->and(prBodies($this->other))->toBe([])
        ->and(AppNotification::where('user_id', $this->cashier->id)->first()->url)->toBe('/attendance');

    prRun('08:46');
    expect(prBodies($this->other))->toBe(['Sắp tới giờ làm (09:00), nhớ chấm công.'])->and(prBodies($this->cashier))->toHaveCount(1);

    // Hôm sau nhắc lại
    prRun('07:50', '2026-12-16');
    expect(prBodies($this->cashier))->toHaveCount(2);
});

it('hosting chạy việc theo giờ trễ: tới 30 phút sau giờ vào vẫn nhắc, quá thì thôi', function () {
    prRun('08:30');
    expect(prBodies($this->cashier))->toBe(['Đã tới giờ làm (08:00), nhớ chấm công.']);
    prRun('08:31', '2026-12-16');
    expect(prBodies($this->cashier))->toHaveCount(1);
});

it('không nhắc người đã chấm, không cần chấm công, chưa bắt đầu làm, chấm theo ca / theo giờ', function () {
    $off = prUser('Thu ngân Vy');
    $new = prUser('Thu ngân Yến');
    $shift = prUser('Thu ngân Hoa');
    $hours = prUser('Thu ngân Cúc');
    StaffSetting::create(['user_id' => $off->id, 'tracked' => false]);
    StaffSetting::create(['user_id' => $new->id, 'start_date' => '2026-12-16']);
    StaffSetting::create(['user_id' => $shift->id, 'mode' => 'shift']);
    StaffSetting::create(['user_id' => $hours->id, 'mode' => 'hours']);
    $punch = fn (User $u, string $status) => AttendanceRecord::create(['user_id' => $u->id, 'user_name' => $u->name, 'work_date' => '2026-12-15', 'mode' => 'daily', 'workday' => 1,
        'check_in_at' => '2026-12-15 07:30:00', 'in_place' => 'office', 'place' => 'office', 'status' => $status, 'source' => 'self']);
    $punch($this->cashier, 'valid');
    $punch($this->other, 'rejected'); // lượt bị từ chối coi như chưa chấm

    prRun('07:50');
    expect(array_map(prBodies(...), [$this->cashier, $off, $new, $shift, $hours]))->toBe([[], [], [], [], []])
        ->and(prBodies($this->other))->toHaveCount(1);
});

it('ngày cửa hàng nghỉ hoặc đặt 0 phút thì không nhắc', function () {
    Holiday::create(['name' => 'Nghỉ kiểm kê', 'start_date' => '2026-12-16', 'end_date' => '2026-12-16']);
    prRun('07:50', '2026-12-16');
    prRun('07:50', '2026-12-20'); // Chủ nhật
    AttendanceSettings::save(['remind_before' => 0]);
    prRun('07:50', '2026-12-17');
    expect(AppNotification::where('type', PunchReminder::TYPE)->count())->toBe(0);
});

it('cài đặt: mặc định 15 phút, lưu được 0 tới 120, form cũ không gửi thì giữ nguyên', function () {
    $manager = User::factory()->create();
    $manager->assignRole('manager');
    $base = ['radius' => 100, 'mode' => 'daily', 'start_time' => '08:00', 'grace_minutes' => 10];
    $save = fn (array $more) => $this->actingAs($manager)->put(route('attendance.settings.update'), $base + $more);

    expect(AttendanceSettings::get()['remind_before'])->toBe(15);
    $save(['remind_before' => 30])->assertSessionHas('success');
    expect(AttendanceSettings::get()['remind_before'])->toBe(30);
    $save([])->assertSessionHas('success');
    expect(AttendanceSettings::get()['remind_before'])->toBe(30);
    $save(['remind_before' => 121])->assertSessionHasErrors('remind_before');
    $save(['remind_before' => 0])->assertSessionHas('success');
    expect(AttendanceSettings::get()['remind_before'])->toBe(0);
});
