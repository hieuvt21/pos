<?php

use App\Models\User;
use App\Modules\Core\Support\LoginThrottle;
use App\Modules\Core\Support\PasswordGate;
use App\Modules\Core\Support\TempPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->artisan('pos:sync')->assertSuccessful();
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['must_change_password' => false])->save();
    $this->staff = rpUser('cashier', 'thungan');
});

function rpUser(string $role, string $username): User
{
    $u = User::factory()->create(['username' => $username, 'password' => 'mat-khau-cu']);
    $u->assignRole($role);

    return $u;
}

function rpReset(User $target, ?User $by = null)
{
    return test()->actingAs($by ?? test()->admin, 'web')->withSession(passwordConfirmed())
        ->from(route('users.index'))->post(route('users.reset_password', $target));
}

/** Lượt sau như một lần mở trang mới: đọc lại người dùng từ phiên. */
function rpNewRequest(): void
{
    Auth::forgetGuards();
}

it('đặt lại mật khẩu: thành 123456, dùng được 24 giờ, đăng nhập xong phải đổi', function () {
    rpReset($this->staff)->assertRedirect(route('users.index'))->assertSessionHas('success');

    $u = $this->staff->fresh();
    expect(Hash::check('123456', $u->password))->toBeTrue()
        ->and($u->must_change_password)->toBeTrue()
        ->and((int) round(now()->diffInMinutes($u->temp_password_expires_at)))->toBe(24 * 60);

    $this->actingAs($this->admin, 'web')->get(route('users.index'))->assertInertia(fn (Assert $p) => $p
        ->where('tempPassword.value', '123456')->where('tempPassword.hours', 24)
        ->where('users', fn ($rows) => collect($rows)->firstWhere('username', 'thungan')['temp']['expired'] === false
            && collect($rows)->firstWhere('username', 'admin')['temp'] === null));

    $this->flushSession();
    rpNewRequest();
    $this->post('/login', ['login' => 'thungan', 'password' => '123456'])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertRedirect(route('password.force'));
    // Không được giữ 123456
    $this->put('/password', ['password' => '123456', 'password_confirmation' => '123456'])->assertSessionHasErrors('password');
    $this->put('/password', ['password' => 'cua-rieng-em', 'password_confirmation' => 'cua-rieng-em'])->assertSessionHasNoErrors();

    $u->refresh();
    expect($u->must_change_password)->toBeFalse()->and($u->temp_password_expires_at)->toBeNull();
    rpNewRequest();
    $this->get('/dashboard')->assertOk();
});

it('mật khẩu tạm quá 24 giờ thì không đăng nhập được, không đổi được mật khẩu', function () {
    rpReset($this->staff);
    $this->flushSession();
    rpNewRequest();

    // Đăng nhập trong hạn nhưng để quá hạn mới đổi
    $this->post('/login', ['login' => 'thungan', 'password' => '123456'])->assertSessionHasNoErrors();
    $this->travel(TempPassword::HOURS)->hours();
    $this->travel(1)->minutes();
    rpNewRequest();
    $this->put('/password', ['password' => 'cua-rieng-em', 'password_confirmation' => 'cua-rieng-em'])
        ->assertRedirect(route('login'))->assertSessionHas('error');
    expect(Hash::check('123456', $this->staff->fresh()->password))->toBeTrue();

    $this->flushSession();
    rpNewRequest();
    $this->post('/login', ['login' => 'thungan', 'password' => '123456'])->assertSessionHasErrors('login');
    expect(session('errors')->first('login'))->toContain('hết hạn');
    $this->assertGuest('web');

    // Sai mật khẩu thì không lộ là tài khoản đang có mật khẩu tạm
    $this->post('/login', ['login' => 'thungan', 'password' => 'sai-roi'])->assertSessionHasErrors('login');
    expect(session('errors')->first('login'))->not->toContain('hết hạn');
});

it('đặt lại mật khẩu thì mọi máy của người đó bị thoát, kể cả máy có cookie ghi nhớ', function () {
    $this->post('/login', ['login' => 'thungan', 'password' => 'mat-khau-cu'])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertOk();
    $token = $this->staff->fresh()->remember_token;

    TempPassword::issue($this->staff->fresh()); // quản trị viên đặt lại trên máy khác

    rpNewRequest();
    $this->get('/dashboard')->assertRedirect(route('login'))->assertSessionHas('error');
    $this->assertGuest('web');
    expect($this->staff->fresh()->remember_token)->not->toBe($token);
});

it('phiên đang đăng nhập từ trước khi có tính năng này vẫn dùng tiếp', function () {
    expect($this->staff->fresh()->login_stamp)->toBeNull();
    $this->actingAs($this->staff, 'web')->get('/dashboard')->assertOk();
});

it('chỉ người có quyền sửa người dùng mới đặt lại, không đặt lại của mình, chỉ quản trị viên đụng tới quản trị viên', function () {
    $other = rpUser('cashier', 'thungan2');
    rpReset($other, $this->staff)->assertForbidden();

    rpReset($this->admin)->assertSessionHas('error');
    expect(Hash::check('admin', $this->admin->fresh()->password))->toBeTrue();

    $manager = rpUser('manager', 'quanly');
    $manager->givePermissionTo('users.update');
    rpReset($this->admin, $manager)->assertForbidden();
    rpReset($other, $manager)->assertSessionHas('success');

    // Chưa nhập mật khẩu của mình trong 10 phút qua
    $this->flushSession();
    $this->actingAs($this->admin, 'web')->post(route('users.reset_password', $this->staff))->assertSessionHasErrors(PasswordGate::ERROR);
    expect(Hash::check('mat-khau-cu', $this->staff->fresh()->password))->toBeTrue();
});

it('quản trị viên gõ mật khẩu riêng ở form Sửa: không có hạn 24 giờ, máy cũ bị thoát', function () {
    TempPassword::issue($this->staff);
    $stamp = $this->staff->login_stamp;

    $this->actingAs($this->admin, 'web')->withSession(passwordConfirmed())->put(route('users.update', $this->staff), [
        'name' => 'Thu ngân', 'username' => 'thungan', 'role' => 'cashier', 'password' => 'mat-khau-khac',
    ])->assertSessionHasNoErrors();

    $u = $this->staff->fresh();
    expect($u->temp_password_expires_at)->toBeNull()->and($u->must_change_password)->toBeTrue()
        ->and($u->login_stamp)->not->toBe($stamp);
});

it('một nơi thử quá nhiều tài khoản thì bị khóa dù mỗi tài khoản chỉ sai một lần', function () {
    foreach (range(1, LoginThrottle::PER_IP) as $i) {
        $this->post('/login', ['login' => "nguoi{$i}", 'password' => '123456'])->assertSessionHasErrors('login');
    }

    $this->post('/login', ['login' => 'thungan', 'password' => 'mat-khau-cu'])->assertSessionHasErrors('login');
    expect(session('errors')->first('login'))->toContain('quá nhiều lần');
    $this->assertGuest('web');

    $this->travel(11)->minutes();
    $this->post('/login', ['login' => 'thungan', 'password' => 'mat-khau-cu'])->assertSessionHasNoErrors();
    $this->assertAuthenticated('web');
});
