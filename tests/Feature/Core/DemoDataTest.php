<?php

use App\Models\User;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\Backup;
use App\Modules\Core\Support\Features;
use App\Support\DemoData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/*
 * Cài đặt app > Dữ liệu mẫu (quyết định #125). Ảnh và file sao lưu dùng thư mục tạm như DataWipeTest.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->public = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pos-demo-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->public.'/uploads');
    app()->usePublicPath($this->public);
    Storage::fake('local');

    $this->artisan('pos:sync');
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['password' => 'mat-khau-1', 'must_change_password' => false])->save();
});

afterEach(fn () => File::deleteDirectory($this->public));

function dmCreate(array $data = [])
{
    return test()->actingAs(test()->admin)->from(route('app-data.index'))
        ->post(route('app-data.demo.store'), $data + ['days' => 7, 'demo_password' => 'thu-123', 'password' => 'mat-khau-1']);
}

function dmWipe(string $confirm = 'XOA', string $password = 'mat-khau-1')
{
    return test()->actingAs(test()->admin)->from(route('app-data.index'))
        ->delete(route('app-data.demo.destroy'), ['confirm' => $confirm, 'password' => $password]);
}

it('web trống: tạo dữ liệu mẫu đủ các phần, kèm chấm công, ghi lịch sử', function () {
    $this->actingAs($this->admin)->get(route('app-data.index'))->assertInertia(fn (Assert $p) => $p
        ->where('data.demo.accounts', [])
        ->where('data.demo.blockers', [])
        ->where('data.demo.days', DemoData::DAYS));

    Features::save('custom', ['assembled' => true]);
    dmCreate()->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(User::where('username', 'like', 'demo.%')->count())->toBe(5)
        ->and(DB::table('sales')->count())->toBeGreaterThan(5)
        ->and(DB::table('products')->count())->toBe(42) // 30 hàng tạp hóa, 10 linh kiện, 2 sản phẩm ghép
        ->and(DB::table('sale_line_components')->count())->toBeGreaterThan(0)
        ->and(DB::table('customers')->count())->toBe(25)
        ->and(DB::table('service_packages')->count())->toBe(3)
        ->and(DB::table('appointments')->count())->toBeGreaterThan(0)
        ->and(DB::table('attendance_records')->count())->toBeGreaterThan(10)
        ->and(DB::table('attendance_requests')->count())->toBeGreaterThan(0)
        ->and(DB::table('app_notifications')->count())->toBe(0); // tạo mẫu không gửi thông báo

    $quanly = User::where('username', 'demo.quanly')->first();
    expect(Hash::check('thu-123', $quanly->password))->toBeTrue()
        ->and($quanly->must_change_password)->toBeFalse()
        ->and($quanly->hasRole('manager'))->toBeTrue()
        ->and($quanly->created_at->lt(now()->subDays(7)))->toBeTrue(); // tạo trước ngày đầu của dữ liệu

    $this->actingAs($this->admin)->get(route('app-data.index'))->assertInertia(fn (Assert $p) => $p
        ->has('data.demo.accounts', 5)
        ->where('data.history.0.text', fn ($t) => str_starts_with($t, 'Tạo dữ liệu mẫu (7 ngày')));

    // Đã có tài khoản mẫu thì không tạo lần nữa
    dmCreate()->assertSessionHas('error');
    expect(User::where('username', 'like', 'demo.%')->count())->toBe(5);
});

it('web đang có dữ liệu thật thì không cho tạo', function () {
    DB::table('customers')->insert(['code' => 'KH1', 'name' => 'Khách thật', 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($this->admin)->get(route('app-data.index'))->assertInertia(fn (Assert $p) => $p->where('data.demo.blockers', ['1 khách hàng']));
    dmCreate()->assertSessionHas('error', fn ($m) => str_contains($m, '1 khách hàng'));
    expect(DemoData::exists())->toBeFalse()->and(DB::table('products')->count())->toBe(0);
});

it('sai mật khẩu, thiếu mật khẩu mẫu, số ngày lạ thì không tạo', function () {
    dmCreate(['password' => 'sai'])->assertSessionHasErrors('password');
    dmCreate(['demo_password' => '123'])->assertSessionHasErrors('demo_password');
    dmCreate(['days' => 5])->assertSessionHasErrors('days');
    expect(DemoData::exists())->toBeFalse();
});

it('chỉ quản trị viên tạo và xóa được', function () {
    $manager = User::factory()->create(['password' => 'mat-khau-2']);
    $manager->assignRole('manager');

    $this->actingAs($manager)->post(route('app-data.demo.store'), ['days' => 7, 'demo_password' => 'thu-123', 'password' => 'mat-khau-2'])->assertForbidden();
    $this->actingAs($manager)->delete(route('app-data.demo.destroy'), ['confirm' => 'XOA', 'password' => 'mat-khau-2'])->assertForbidden();
    expect(DemoData::exists())->toBeFalse();
});

it('theo Loại cửa hàng: bán lẻ không có combo, liệu trình, hoa hồng; tắt lịch hẹn thì không có lịch', function () {
    Features::save('custom', ['packages' => false, 'appointments' => false, 'commission' => false]);

    dmCreate()->assertSessionHas('success');

    expect(DB::table('service_packages')->count())->toBe(0)
        ->and(DB::table('customer_packages')->count())->toBe(0)
        ->and(DB::table('appointments')->count())->toBe(0)
        ->and(DB::table('products')->where('commission_value', '>', 0)->count())->toBe(0)
        ->and(DB::table('services')->where('commission_value', '>', 0)->count())->toBe(0)
        ->and(DB::table('sale_lines')->where('staff_id', User::where('username', 'demo.ktv')->value('id'))->count())->toBe(0) // không chọn KTV làm dịch vụ
        ->and(DB::table('sales')->count())->toBeGreaterThan(0);
});

it('xóa dữ liệu mẫu: xóa mọi dữ liệu và tài khoản mẫu, giữ cài đặt và tài khoản thật, đánh số lại từ đầu', function () {
    $staff = User::factory()->create(['username' => 'nv.that']);
    $staff->assignRole('cashier');
    dmCreate()->assertSessionHas('success');
    Setting::write(['shop_name' => 'Tiệm thử']);
    DB::table('customers')->insert(['code' => 'KH-THEM', 'name' => 'Khách nhập thêm khi thử', 'created_at' => now(), 'updated_at' => now()]);

    dmWipe('XOA', 'sai')->assertSessionHasErrors('password');
    dmWipe('XO')->assertSessionHasErrors('confirm');
    expect(DemoData::exists())->toBeTrue();

    dmWipe('xóa')->assertSessionHasNoErrors()->assertSessionHas('success');

    foreach (['sales', 'products', 'customers', 'services', 'service_packages', 'appointments', 'attendance_records', 'attendance_requests', 'attendance_locks', 'stock_movements', 'document_sequences'] as $table) {
        expect(DB::table($table)->count())->toBe(0, $table);
    }
    expect(DemoData::exists())->toBeFalse()
        ->and(User::whereKey([$this->admin->id, $staff->id])->count())->toBe(2)
        ->and(Setting::read('shop_name'))->toBe('Tiệm thử')
        ->and(Backup::all())->toHaveCount(1)
        ->and(Backup::all()[0]['kind'])->toBe(Backup::BEFORE_WIPE);

    // Web trống trở lại: tạo lại được
    $this->actingAs($this->admin)->get(route('app-data.index'))->assertInertia(fn (Assert $p) => $p
        ->where('data.demo.accounts', [])
        ->where('data.demo.blockers', [])
        ->where('data.history.0.text', 'Xóa dữ liệu mẫu'));
    dmCreate()->assertSessionHas('success');
});

it('lệnh pos:demo dùng chung phần tạo, không chạy ở production', function () {
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('pos:demo', ['--password' => 'thu-123', '--days' => 2])->assertFailed();
    expect(DemoData::exists())->toBeFalse();

    app()->detectEnvironment(fn () => 'testing');
    $this->artisan('pos:demo', ['--password' => 'thu-123', '--days' => 2, '--no-attendance' => true])->assertSuccessful();
    expect(DemoData::exists())->toBeTrue()->and(DB::table('attendance_records')->count())->toBe(0);
});
