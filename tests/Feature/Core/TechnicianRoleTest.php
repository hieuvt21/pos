<?php

use App\Models\User;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Core\Support\StaffDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->artisan('pos:sync');
    Features::save('retail');
});

/** @return list<string> */
function ktPermissions(string $role): array
{
    return Role::findByName($role)->permissions()->pluck('name')->sort()->values()->all();
}

it('vai trò Kỹ thuật có sẵn quyền nhận việc và chấm công, chọn được ở form người dùng', function () {
    expect(ktPermissions('technician'))->toBe(['attendance.checkin', 'tasks.work']);
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $this->actingAs($manager)->get(route('users.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('roles', fn ($roles) => collect($roles)->contains(fn ($r) => ($r['name'] ?? $r) === 'technician')));
    $this->get(route('roles.index'))->assertOk()->assertSee('technician');
});

it('web đang chạy: pos:sync thêm vai trò mới, chạy lại không đè quyền đã sửa, không đụng vai trò "Kỹ thuật" tự tạo', function () {
    // Như web đang chạy: chưa có vai trò mới, cửa hàng đã tự tạo "Kỹ thuật" với quyền riêng
    Role::findByName('technician')->delete();
    $own = Role::create(['name' => 'Kỹ thuật', 'guard_name' => 'web']);
    $own->givePermissionTo('tasks.work', 'customers.view');
    $user = User::factory()->create();
    $user->assignRole($own);

    $this->artisan('pos:sync')->assertSuccessful();
    expect(ktPermissions('technician'))->toBe(['attendance.checkin', 'tasks.work'])
        ->and(ktPermissions('Kỹ thuật'))->toBe(['customers.view', 'tasks.work'])
        ->and($user->fresh()->getRoleNames()->all())->toBe(['Kỹ thuật'])
        ->and(StaffDirectory::technicianIds())->toBe([$user->id]);

    Role::findByName('technician')->syncPermissions(['tasks.work']);
    $this->artisan('pos:sync')->assertSuccessful();
    expect(ktPermissions('technician'))->toBe(['tasks.work'])->and(Role::where('name', 'technician')->count())->toBe(1);
});

it('vai trò tự tạo đúng tên technician: giữ nguyên quyền đã chọn', function () {
    Role::findByName('technician')->syncPermissions(['customers.view', 'tasks.work']);
    $this->artisan('pos:sync')->assertSuccessful();
    expect(ktPermissions('technician'))->toBe(['customers.view', 'tasks.work']);
});

it('người vai trò Kỹ thuật đăng nhập vào thẳng Công việc, menu chỉ có phần được dùng', function () {
    $user = User::factory()->create(['name' => 'Tuấn', 'username' => 'tuan', 'password' => 'mat-khau-thu']);
    $user->assignRole('technician');

    $this->post('/login', ['login' => 'tuan', 'password' => 'mat-khau-thu'])->assertRedirect(route('tasks.index'));
    $this->get(route('tasks.index'))->assertOk();
    $this->get(route('dashboard'))->assertOk(); // logo và mục Cửa hàng vẫn mở được

    $items = collect(app(ModuleRegistry::class)->navigation($user))->flatMap(fn ($g) => collect($g['items']));
    expect($items->pluck('label')->all())->toContain('Công việc', 'Nhật ký công việc')
        ->not->toContain('Bán hàng', 'Hóa đơn', 'Người dùng', 'Khách hàng');
    foreach ($items->pluck('route')->filter() as $route) {
        $this->followingRedirects()->get(route($route))->assertOk();
    }

    Features::save('spa'); // tắt Giao việc: về trang Cửa hàng, không bị chặn
    expect($user->fresh()->homeRoute())->toBe('dashboard');
    $this->get(route('dashboard'))->assertOk();
});

it('vai trò khác vẫn vào trang Cửa hàng', function (string $role) {
    $user = User::factory()->create();
    $user->assignRole($role);
    expect($user->homeRoute())->toBe('dashboard');
})->with(['admin', 'manager', 'cashier', 'warehouse']);
