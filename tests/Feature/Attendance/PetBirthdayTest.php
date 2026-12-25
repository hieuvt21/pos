<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\PetSettings;
use App\Modules\Core\Support\Birthday;
use App\Modules\Core\Support\StaffDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
 * Bóng bay sinh nhật ở Vườn thú (25/12/2026, quyết định #163): ô Ngày sinh không bắt buộc ở trang Người dùng,
 * trang Vườn thú / Chấm công chỉ nhận cờ `birthday`, không nhận ngày sinh. Tính theo giờ Việt Nam, 29/2 tính là 28/2 năm không nhuận.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->artisan('pos:sync');
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['must_change_password' => false])->save();
    $this->manager = bdUser('manager', 'Quản lý Hà', 'quanlyha');
    $this->cashier = bdUser('cashier', 'Thu ngân Lan', 'thunganlan');
    AttendanceSettings::save(['lat' => 10.7769, 'lng' => 106.7009, 'radius' => 100, 'start_time' => '08:00', 'grace_minutes' => 10, 'address_source' => 'off']);
    PetSettings::save(['start' => '2027-01-01']);
    Http::preventStrayRequests();
    $this->travelTo(Carbon::parse('2027-01-20 07:30:00', 'Asia/Ho_Chi_Minh'));
    foreach ([$this->manager, $this->cashier] as $u) {
        AttendanceRecord::create(['user_id' => $u->id, 'user_name' => $u->name, 'work_date' => '2027-01-19', 'mode' => 'daily', 'workday' => 1,
            'check_in_at' => '2027-01-19 08:00:00', 'late_minutes' => 0, 'in_place' => 'office', 'place' => 'office', 'status' => 'valid', 'source' => 'self']);
    }
});

function bdUser(string $role, string $name, string $username): User
{
    $u = User::factory()->create(['name' => $name, 'username' => $username, 'created_at' => '2026-11-01 08:00:00']);
    $u->assignRole($role);

    return $u;
}

/** Dữ liệu gửi form Người dùng (sửa). */
function bdForm(User $u, array $override = []): array
{
    return $override + ['name' => $u->name, 'username' => $u->username, 'phone' => null, 'email' => null, 'password' => '', 'role' => $u->roles->first()->name, '_method' => 'put'];
}

it('ô Ngày sinh ở trang Người dùng: không bắt buộc, lưu được, xóa được; phải trước hôm nay và từ năm 1900', function () {
    $this->actingAs($this->admin);

    $this->post(route('users.store'), ['name' => 'Kỹ thuật Vy', 'username' => 'kythuatvy', 'password' => 'abc123', 'role' => 'cashier', 'birth_date' => '1995-03-08'])
        ->assertSessionHasNoErrors();
    expect(User::where('username', 'kythuatvy')->first()->birth_date->format('Y-m-d'))->toBe('1995-03-08');
    $this->post(route('users.store'), ['name' => 'Không ngày sinh', 'username' => 'khongngaysinh', 'password' => 'abc123', 'role' => 'cashier'])
        ->assertSessionHasNoErrors();
    expect(User::where('username', 'khongngaysinh')->first()->birth_date)->toBeNull();

    $this->post(route('users.update', $this->cashier), bdForm($this->cashier, ['birth_date' => '1998-01-20']))->assertSessionHasNoErrors();
    expect($this->cashier->fresh()->birth_date->format('Y-m-d'))->toBe('1998-01-20');
    // Form không gửi ô này thì giữ nguyên; gửi trống thì xóa
    $this->post(route('users.update', $this->cashier), bdForm($this->cashier, ['name' => 'Thu ngân Lan B']))->assertSessionHasNoErrors();
    expect($this->cashier->fresh()->birth_date->format('Y-m-d'))->toBe('1998-01-20');
    $this->post(route('users.update', $this->cashier), bdForm($this->cashier, ['birth_date' => '']))->assertSessionHasNoErrors();
    expect($this->cashier->fresh()->birth_date)->toBeNull();

    $this->post(route('users.update', $this->cashier), bdForm($this->cashier, ['birth_date' => '2027-01-20']))->assertSessionHasErrors(['birth_date' => 'Ngày sinh phải trước hôm nay.']);
    $this->post(route('users.update', $this->cashier), bdForm($this->cashier, ['birth_date' => '1899-12-31']))->assertSessionHasErrors(['birth_date' => 'Ngày sinh phải từ năm 1900.']);
    $this->post(route('users.update', $this->cashier), bdForm($this->cashier, ['birth_date' => '20/01/1998']))->assertSessionHasErrors('birth_date');
    $this->post(route('users.update', $this->cashier), bdForm($this->cashier, ['birth_date' => '1998-02-30']))->assertSessionHasErrors('birth_date');

    // Trang Người dùng có ngày sinh để sửa; dữ liệu chung của mọi trang (auth.user) thì không
    $this->cashier->forceFill(['birth_date' => '1998-01-20'])->save();
    $this->get(route('users.index'))->assertInertia(fn ($page) => $page
        ->where('users', fn ($users) => collect($users)->firstWhere('id', $this->cashier->id)['birth_date'] === '1998-01-20'));
    expect($this->cashier->fresh()->toArray())->not->toHaveKey('birth_date');

    // Nhân viên không có quyền sửa người dùng thì không đổi được
    $this->actingAs($this->cashier)->post(route('users.update', $this->manager), bdForm($this->manager, ['birth_date' => '1990-05-05']))->assertForbidden();
});

it('sinh nhật tính theo giờ Việt Nam', function () {
    $birth = Carbon::parse('1990-12-25');
    // 24/12 17:30 UTC = 25/12 00:30 giờ Việt Nam
    expect(Birthday::isToday($birth, Carbon::parse('2027-12-24 17:30:00', 'UTC')))->toBeTrue()
        ->and(Birthday::isToday($birth, Carbon::parse('2027-12-24 16:30:00', 'UTC')))->toBeFalse() // 24/12 23:30 giờ Việt Nam
        ->and(Birthday::isToday($birth, Carbon::parse('2027-12-25 16:59:00', 'UTC')))->toBeTrue() // 25/12 23:59 giờ Việt Nam
        ->and(Birthday::isToday($birth, Carbon::parse('2027-12-25 17:00:00', 'UTC')))->toBeFalse() // 26/12 00:00 giờ Việt Nam
        ->and(Birthday::isToday(null))->toBeFalse();

    $this->manager->forceFill(['birth_date' => '1990-01-20'])->save();
    $this->cashier->forceFill(['birth_date' => '1990-01-21'])->save();
    expect(StaffDirectory::birthdaysToday([$this->manager->id, $this->cashier->id]))->toBe([$this->manager->id]);
    $this->travelTo(Carbon::parse('2027-01-20 17:00:00', 'UTC')); // 21/01 00:00 giờ Việt Nam
    expect(StaffDirectory::birthdaysToday([$this->manager->id, $this->cashier->id]))->toBe([$this->cashier->id]);
});

it('sinh 29/2: năm nhuận đúng 29/2, năm không nhuận tính là 28/2', function () {
    $birth = Carbon::parse('2000-02-29');
    $at = fn (string $date) => Birthday::isToday($birth, Carbon::parse($date.' 09:00:00', 'Asia/Ho_Chi_Minh'));

    expect($at('2027-02-28'))->toBeTrue()->and($at('2027-03-01'))->toBeFalse()
        ->and($at('2028-02-28'))->toBeFalse()->and($at('2028-02-29'))->toBeTrue()->and($at('2028-03-01'))->toBeFalse();
});

it('Vườn thú và trang Chấm công chỉ nhận cờ sinh nhật, không nhận ngày sinh', function () {
    $this->manager->forceFill(['birth_date' => '1990-01-20'])->save(); // hôm nay sinh nhật
    $this->cashier->forceFill(['birth_date' => '1993-07-15'])->save();

    $garden = $this->actingAs($this->cashier)->get(route('attendance.garden'));
    $garden->assertInertia(fn ($page) => $page
        ->where('pets', fn ($pets) => collect($pets)->firstWhere('user_id', $this->manager->id)['birthday'] === true
            && collect($pets)->firstWhere('user_id', $this->cashier->id)['birthday'] === false));
    $html = $garden->getContent();
    expect($html)->not->toContain('birth_date')->not->toContain('1990-01-20')->not->toContain('1993-07-15')
        ->not->toContain('20/01/1990')->not->toContain('15/07/1993');

    $this->actingAs($this->manager)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('pet.birthday', true));
    $card = $this->actingAs($this->cashier)->get(route('attendance.index'));
    $card->assertInertia(fn ($page) => $page->where('pet.birthday', false));
    expect($card->getContent())->not->toContain('birth_date')->not->toContain('1993-07-15')->not->toContain('1990-01-20');
});

it('?sinhnhat=1 chỉ người có quyền Cài đặt chấm công xem thử được: bóng trên thú của mình', function () {
    expect($this->manager->can('attendance.settings'))->toBeTrue()->and($this->cashier->can('attendance.settings'))->toBeFalse();

    $this->actingAs($this->manager)->get(route('attendance.garden', ['sinhnhat' => 1]))
        ->assertInertia(fn ($page) => $page->where('pets', fn ($pets) => collect($pets)->where('birthday', true)->pluck('user_id')->all() === [$this->manager->id]));
    $this->actingAs($this->manager)->get(route('attendance.index', ['sinhnhat' => 1]))->assertInertia(fn ($page) => $page->where('pet.birthday', true));
    $this->actingAs($this->manager)->get(route('attendance.garden'))
        ->assertInertia(fn ($page) => $page->where('pets', fn ($pets) => collect($pets)->where('birthday', true)->isEmpty()));

    // Nhân viên thường thêm ?sinhnhat=1 thì không có tác dụng
    $this->actingAs($this->cashier)->get(route('attendance.garden', ['sinhnhat' => 1]))
        ->assertInertia(fn ($page) => $page->where('pets', fn ($pets) => collect($pets)->where('birthday', true)->isEmpty()));
    $this->actingAs($this->cashier)->get(route('attendance.index', ['sinhnhat' => 1]))->assertInertia(fn ($page) => $page->where('pet.birthday', false));
});

it('?sinhnhat=1: quản lý chưa có thú tháng này thì bóng hiện trên thú đầu tiên', function () {
    StaffSetting::create(['user_id' => $this->manager->id, 'start_date' => '2027-02-01']); // tháng sau mới bắt đầu nuôi
    $this->actingAs($this->manager)->get(route('attendance.garden', ['sinhnhat' => 1]))
        ->assertInertia(fn ($page) => $page->where('pets', fn ($pets) => collect($pets)->where('me', true)->isEmpty()
            && collect($pets)->where('birthday', true)->count() === 1 && $pets[0]['birthday'] === true));
});
