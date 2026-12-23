<?php

use App\Models\User;
use App\Modules\Core\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['must_change_password' => false])->save();
});

it('màu nền mặc định bật trên mọi thiết bị, tắt riêng được từng loại và áp dụng cả cửa hàng', function () {
    expect(Setting::backgroundOn())->toBe(['pc' => true, 'tablet' => true, 'phone' => true]);

    $this->actingAs($this->admin)->put(route('appearance.background'), ['pc' => false, 'tablet' => true, 'phone' => false])->assertSessionHasNoErrors();

    $cashier = User::factory()->create();
    $cashier->assignRole('cashier');
    $this->actingAs($cashier)->get(route('appearance.edit'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('branding.background_on', ['pc' => false, 'tablet' => true, 'phone' => false]));
});

it('trang đăng nhập cũng nhận cài đặt màu nền ngay trong trang gốc (không nháy màu)', function () {
    Setting::putJson('background_on', ['phone' => false]);

    $this->get(route('login'))->assertOk()->assertSee('dataset.tint', false)
        ->assertInertia(fn (AssertableInertia $p) => $p->where('branding.background_on', ['pc' => true, 'tablet' => true, 'phone' => false]));
});

it('chỉ người có quyền Cài đặt mới đổi được, và phải gửi đủ 3 loại thiết bị', function () {
    $cashier = User::factory()->create();
    $cashier->assignRole('cashier');
    $this->actingAs($cashier)->put(route('appearance.background'), ['pc' => false, 'tablet' => false, 'phone' => false])->assertForbidden();

    $this->actingAs($this->admin)->put(route('appearance.background'), ['pc' => false])->assertSessionHasErrors(['tablet', 'phone']);
    expect(Setting::backgroundOn()['pc'])->toBeTrue();
});
