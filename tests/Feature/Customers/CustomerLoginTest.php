<?php

use App\Models\User;
use App\Modules\Core\Support\PasswordGate;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->artisan('pos:sync')->assertSuccessful();
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['must_change_password' => false])->save();
    $this->manager = User::factory()->create();
    $this->manager->assignRole('manager');
    $this->customer = Customer::create(['code' => 'KH-1', 'name' => 'Lan', 'phone' => '0901234567']);
});

it('mặc định chỉ quản trị viên cấp được đăng nhập cho khách', function () {
    $this->actingAs($this->manager)->withSession(passwordConfirmed())
        ->put(route('customers.login.update', $this->customer), ['enabled' => true])->assertForbidden();
    $this->actingAs($this->manager)->post(route('customers.login.reset', $this->customer))->assertForbidden();
    $this->actingAs($this->manager)->get(route('customers.index'))
        ->assertInertia(fn (Assert $p) => $p->where('customers.data.0.login', null)->missing('customers.data.0.password'));

    $this->manager->givePermissionTo('customers.login');
    $this->actingAs($this->manager)->put(route('customers.login.update', $this->customer), ['enabled' => true])->assertSessionHas('success');
});

it('bật đăng nhập: hỏi mật khẩu người bấm, cấp mật khẩu tạm 123456 trong 24 giờ', function () {
    $this->actingAs($this->admin)->put(route('customers.login.update', $this->customer), ['enabled' => true])
        ->assertSessionHasErrors(PasswordGate::ERROR);
    expect($this->customer->fresh()->can_login)->toBeFalse();

    $this->withSession(passwordConfirmed())->put(route('customers.login.update', $this->customer), ['enabled' => true])->assertSessionHasNoErrors();
    $c = $this->customer->fresh();
    expect($c->can_login)->toBeTrue()->and($c->must_change_password)->toBeTrue()
        ->and(Hash::check('123456', $c->password))->toBeTrue()
        ->and((int) round(now()->diffInHours($c->temp_password_expires_at)))->toBe(24);

    $this->get(route('customers.index'))->assertInertia(fn (Assert $p) => $p
        ->where('customers.data.0.login.enabled', true)->where('customers.data.0.login.temp.expired', false));
});

it('khách chưa có số điện thoại thì không cấp được; bỏ số hoặc xóa khách thì tắt đăng nhập', function () {
    $noPhone = Customer::create(['code' => 'KH-2', 'name' => 'Mai']);
    $this->actingAs($this->admin)->withSession(passwordConfirmed())
        ->put(route('customers.login.update', $noPhone), ['enabled' => true])->assertSessionHasErrors('login');

    app(CustomerLogin::class)->enable($this->customer);
    $stamp = $this->customer->login_stamp;
    $this->customer->update(['phone' => null]);
    expect($this->customer->fresh()->can_login)->toBeFalse()->and($this->customer->fresh()->login_stamp)->not->toBe($stamp);
});

it('tắt rồi bật lại: khách đã tự đặt mật khẩu thì giữ mật khẩu đó', function () {
    app(CustomerLogin::class)->enable($this->customer);
    $this->customer->forceFill(['password' => 'mat-khau-lan', 'must_change_password' => false, 'temp_password_expires_at' => null])->save();
    $stamp = $this->customer->login_stamp;

    // Tắt không cần hỏi mật khẩu, mọi máy của khách bị thoát
    $this->actingAs($this->admin)->put(route('customers.login.update', $this->customer), ['enabled' => false])->assertSessionHas('success');
    expect($this->customer->fresh()->can_login)->toBeFalse()->and($this->customer->fresh()->login_stamp)->not->toBe($stamp);

    app(CustomerLogin::class)->enable($this->customer->fresh());
    $c = $this->customer->fresh();
    expect(Hash::check('mat-khau-lan', $c->password))->toBeTrue()->and($c->must_change_password)->toBeFalse();
});

it('đặt lại mật khẩu cho khách: chỉ khi đang cho đăng nhập', function () {
    $this->actingAs($this->admin)->withSession(passwordConfirmed())
        ->post(route('customers.login.reset', $this->customer))->assertSessionHasErrors('login');

    app(CustomerLogin::class)->enable($this->customer);
    $this->customer->forceFill(['password' => 'mat-khau-lan', 'must_change_password' => false])->save();
    $this->post(route('customers.login.reset', $this->customer))->assertSessionHas('success');
    expect(Hash::check('123456', $this->customer->fresh()->password))->toBeTrue()->and($this->customer->fresh()->must_change_password)->toBeTrue();
});
