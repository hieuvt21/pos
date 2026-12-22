<?php

use App\Models\User;
use App\Modules\Core\Support\PasswordGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/*
 * Hỏi mật khẩu trước thao tác quan trọng (quyết định #124): nhập đúng thì 10 phút không hỏi lại, sai 5 lần khóa 1 phút.
 */
beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->artisan('pos:sync');
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['password' => 'mat-khau-1', 'must_change_password' => false])->save();
    $this->staff = User::factory()->create(['name' => 'Thu Ngân', 'username' => 'thungan', 'password' => 'cu-123456']);
    $this->staff->assignRole('cashier');
    $this->actingAs($this->admin);
});

function pwgUser(array $override = []): array
{
    $u = test()->staff;

    return $override + ['name' => $u->name, 'username' => $u->username, 'phone' => null, 'email' => null, 'password' => '', 'role' => 'cashier'];
}

it('chưa nhập mật khẩu thì chặn; nhập đúng thì 10 phút sau mới hỏi lại', function () {
    $this->delete(route('users.destroy', $this->staff))->assertSessionHasErrors(PasswordGate::ERROR);
    expect(User::whereKey($this->staff->id)->exists())->toBeTrue();

    $this->postJson(route('password.confirm'), ['password' => 'sai'])->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->postJson(route('password.confirm'), ['password' => 'mat-khau-1'])->assertOk()->assertJson(['ok' => true, 'fresh' => PasswordGate::WINDOW]);

    $this->travel(9)->minutes();
    $this->put(route('roles.update', Role::findByName('cashier')), ['name' => 'cashier', 'permissions' => []])->assertSessionHasNoErrors();

    $this->travel(2)->minutes(); // quá 10 phút
    $this->delete(route('users.destroy', $this->staff))->assertSessionHasErrors(PasswordGate::ERROR);
    expect(User::whereKey($this->staff->id)->exists())->toBeTrue();
});

it('sai 5 lần thì khóa 1 phút, kể cả khi nhập đúng', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson(route('password.confirm'), ['password' => 'sai'])->assertUnprocessable();
    }
    $this->postJson(route('password.confirm'), ['password' => 'mat-khau-1'])->assertUnprocessable()
        ->assertJsonPath('errors.password.0', fn ($m) => str_starts_with($m, 'Nhập sai quá nhiều lần.'));

    $this->travel(61)->seconds();
    $this->postJson(route('password.confirm'), ['password' => 'mat-khau-1'])->assertOk();
});

it('người dùng: đặt lại mật khẩu người khác, cấp quyền quản trị cần mật khẩu; sửa tên thì không', function () {
    $this->post(route('users.update', $this->staff), pwgUser(['name' => 'Thu Ngân Mới', '_method' => 'put']))->assertSessionHasNoErrors();
    expect($this->staff->fresh()->name)->toBe('Thu Ngân Mới');

    $this->post(route('users.update', $this->staff), pwgUser(['password' => 'moi-123456', '_method' => 'put']))->assertSessionHasErrors(PasswordGate::ERROR);
    $this->post(route('users.update', $this->staff), pwgUser(['role' => 'admin', '_method' => 'put']))->assertSessionHasErrors(PasswordGate::ERROR);
    $this->post(route('users.store'), pwgUser(['name' => 'Chủ 2', 'username' => 'chu2', 'password' => 'abc123', 'role' => 'admin']))->assertSessionHasErrors(PasswordGate::ERROR);
    expect(Hash::check('cu-123456', $this->staff->fresh()->password))->toBeTrue()
        ->and($this->staff->fresh()->hasRole('admin'))->toBeFalse()
        ->and(User::where('username', 'chu2')->exists())->toBeFalse();

    $this->withSession(passwordConfirmed());
    $this->post(route('users.update', $this->staff), pwgUser(['password' => 'moi-123456', 'role' => 'admin', '_method' => 'put']))->assertSessionHasNoErrors();
    expect(Hash::check('moi-123456', $this->staff->fresh()->password))->toBeTrue()
        ->and($this->staff->fresh()->hasRole('admin'))->toBeTrue();
});

it('loại cửa hàng, vai trò, sao lưu, Drive đều cần mật khẩu', function () {
    $this->put(route('store.features'), ['store_type' => 'retail'])->assertSessionHasErrors(PasswordGate::ERROR);
    $this->delete(route('roles.destroy', Role::findByName('warehouse')))->assertSessionHasErrors(PasswordGate::ERROR);
    $this->delete(route('app-data.drive.disconnect'))->assertSessionHasErrors(PasswordGate::ERROR);
    $this->from(route('app-data.index'))->get(route('app-data.backups.download', 'pos-20261222-101500-thu-cong.zip'))
        ->assertRedirect(route('app-data.index'))->assertSessionHas('error', PasswordGate::message());
});

it('mật khẩu nhập ở hộp Xóa dữ liệu cũng tính là vừa xác nhận', function () {
    $this->from(route('app-data.index'))->post(route('app-data.wipe'), ['items' => ['notifications'], 'confirm' => 'XOA', 'password' => 'mat-khau-1'])
        ->assertSessionHasNoErrors();
    $this->delete(route('users.destroy', $this->staff))->assertSessionHasNoErrors();
    expect(User::whereKey($this->staff->id)->exists())->toBeFalse();
});

it('trang nhận số giây còn lại để không hỏi lại', function () {
    $this->get(route('apps.index'))->assertInertia(fn ($p) => $p->where('auth.password_fresh', 0));
    $this->withSession(passwordConfirmed())->get(route('apps.index'))->assertInertia(fn ($p) => $p->where('auth.password_fresh', PasswordGate::WINDOW));
});
