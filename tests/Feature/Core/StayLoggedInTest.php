<?php

use App\Models\User;
use App\Modules\Core\Http\Middleware\KeepLoginAlive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->artisan('pos:sync')->assertSuccessful();

    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['must_change_password' => false])->save();
    $this->recaller = Auth::guard('web')->getRecallerName();
});

/** Giá trị cookie ghi nhớ đúng cho người dùng ở thời điểm hiện tại. */
function recallerValue(User $user): string
{
    $user->refresh();

    return $user->id.'|'.$user->remember_token.'|'.Auth::guard('web')->hashPasswordForCookie($user->password);
}

it('luôn ghi nhớ đăng nhập dù không gửi ô ghi nhớ', function () {
    $this->post('/login', ['login' => 'admin', 'password' => 'admin'])
        ->assertRedirect()
        ->assertCookie($this->recaller);

    expect($this->admin->fresh()->remember_token)->not->toBeEmpty();
});

it('đăng xuất chỉ thoát máy đang dùng, máy khác vẫn vào được bằng cookie ghi nhớ', function () {
    $this->post('/login', ['login' => 'admin', 'password' => 'admin']);
    $otherDevice = recallerValue($this->admin);

    $this->post('/logout')->assertRedirect(route('login'));
    $this->assertGuest();
    expect(recallerValue($this->admin))->toBe($otherDevice); // mã ghi nhớ không bị đổi

    // Máy khác: phiên đã hết, chỉ còn cookie ghi nhớ
    Auth::forgetGuards();
    $this->flushSession();
    $this->withCookie($this->recaller, $otherDevice)->get('/dashboard')->assertOk();
    $this->assertAuthenticatedAs($this->admin);
});

it('gia hạn cookie ghi nhớ mỗi ngày, trong ngày không gửi lại', function () {
    $this->actingAs($this->admin);

    // Lần đầu (chưa có cookie): tạo mã ghi nhớ và gửi cookie hạn 400 ngày
    $first = $this->get('/dashboard')->assertOk()->assertCookie($this->recaller, recallerValue($this->admin));
    $cookie = collect($first->headers->getCookies())->first(fn ($c) => $c->getName() === $this->recaller);
    expect($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(399)->getTimestamp());

    // Cùng ngày, đã có cookie đúng: không gửi lại
    // (trong test, hàng đợi cookie không tự xoá giữa các request như khi chạy thật)
    Cookie::flushQueuedCookies();
    $this->withCookie($this->recaller, recallerValue($this->admin))
        ->get('/dashboard')->assertOk()->assertCookieMissing($this->recaller);

    // Sang ngày mới: gửi lại
    $this->travel(1)->days();
    Cookie::flushQueuedCookies();
    $this->withCookie($this->recaller, recallerValue($this->admin))
        ->get('/dashboard')->assertOk()->assertCookie($this->recaller);

    expect(session(KeepLoginAlive::SESSION_KEY))->toBe(now()->toDateString());
});

it('tự đổi mật khẩu xong vẫn giữ đăng nhập trên máy đang dùng', function () {
    $this->actingAs($this->admin);
    $old = recallerValue($this->admin);

    $this->withCookie($this->recaller, $old)
        ->put('/password', ['current_password' => 'admin', 'password' => 'mkmoi1', 'password_confirmation' => 'mkmoi1'])
        ->assertSessionDoesntHaveErrors()
        ->assertCookie($this->recaller, recallerValue($this->admin));

    expect(recallerValue($this->admin))->not->toBe($old);
});

it('lỗi 419 (trang để lâu) quay lại trang cũ kèm lời nhắc thay cho trang lỗi', function () {
    Route::middleware('web')->post('/_test/het-han', fn () => throw new TokenMismatchException);

    $this->from('/dashboard')->post('/_test/het-han')
        ->assertStatus(303)
        ->assertRedirect('/dashboard')
        ->assertSessionHas('error');

    // Gọi kiểu JSON (fetch) thì vẫn trả 419 để trình duyệt tự lấy mã mới rồi gửi lại
    $this->postJson('/_test/het-han')->assertStatus(419);
});
