<?php

use App\Models\User;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\AppTables;
use App\Modules\Core\Support\Backup;
use App\Modules\Core\Support\DataWiper;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleReturnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/*
 * Ảnh và file sao lưu dùng thư mục tạm: test không bao giờ đụng tới public/uploads và storage thật.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->public = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pos-wipe-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->public.'/uploads/products');
    app()->usePublicPath($this->public);
    Storage::fake('local');

    $this->artisan('pos:sync');
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['password' => 'mat-khau-1', 'must_change_password' => false])->save();
});

afterEach(fn () => File::deleteDirectory($this->public));

/** Dữ liệu mẫu của mọi module (pos:demo không tạo thông báo; thêm tay vài dòng chấm công, chốt công, thông báo). */
function dwSeed(): void
{
    test()->artisan('pos:demo', ['--password' => 'demo-123', '--days' => 4])->assertSuccessful();

    $now = now();
    $uid = User::where('username', 'demo.quanly')->value('id');
    DB::table('attendance_records')->insert(['user_id' => $uid, 'user_name' => 'Quản lý', 'work_date' => $now->toDateString(), 'mode' => 'daily', 'check_in_at' => $now, 'in_place' => 'office', 'place' => 'office', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('attendance_locks')->insert(['user_id' => $uid, 'month' => '2026-11', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('app_notifications')->insert(['user_id' => $uid, 'type' => 'sale.created', 'title' => 'Đơn mới', 'created_at' => $now]);
    DB::table('sale_lines')->limit(1)->update(['customer_package_id' => DB::table('customer_packages')->value('id')]);
    $request = DB::table('booking_requests')->insertGetId(['customer_id' => DB::table('customers')->value('id'), 'date' => $now->toDateString(), 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('booking_request_items')->insert(['booking_request_id' => $request, 'service_id' => DB::table('services')->value('id'), 'service_name' => 'Gội đầu', 'customer_package_id' => DB::table('customer_packages')->value('id')]);
    $task = DB::table('tasks')->insertGetId(['code' => 'CV-1', 'title' => 'Lắp đặt', 'sale_id' => DB::table('sales')->whereNotNull('customer_id')->value('id'), 'customer_id' => DB::table('customers')->value('id'), 'date' => $now->toDateString(), 'created_by' => $uid, 'created_at' => $now, 'updated_at' => $now]);
    DB::table('task_staff')->insert(['task_id' => $task, 'user_id' => $uid, 'user_name' => 'Quản lý', 'assigned_at' => $now]);
    DB::table('task_events')->insert(['task_id' => $task, 'user_id' => $uid, 'type' => 'created', 'created_at' => $now]);
    DB::table('task_photos')->insert(['task_id' => $task, 'path' => 'private-uploads/tasks/khong-co.jpg', 'created_at' => $now]);
}

/** @return array<string, int> */
function dwCounts(): array
{
    return collect(AppTables::all())->mapWithKeys(fn (string $t) => [$t => DB::table($t)->count()])->all();
}

function dwWipe(array $items, string $confirm = 'XOA', string $password = 'mat-khau-1')
{
    return test()->actingAs(test()->admin)->from(route('app-data.index'))
        ->post(route('app-data.wipe'), ['items' => $items, 'confirm' => $confirm, 'password' => $password]);
}

it('tìm ra mọi bảng của app từ file migration, bảng con trước bảng cha', function () {
    $all = Schema::getTableListing(Schema::getCurrentSchemaName(), false);
    $tables = AppTables::all();

    expect(array_values(array_diff($all, $tables, ['migrations', 'sqlite_sequence'])))->toBe([]);
    foreach ($tables as $i => $table) {
        foreach (Schema::getForeignKeys($table) as $fk) {
            if ($fk['foreign_table'] !== $table) {
                expect(array_search($fk['foreign_table'], $tables, true))->toBeGreaterThan($i);
            }
        }
    }
});

it('chỉ quản trị viên thấy trang Dữ liệu và gọi được', function () {
    $manager = User::factory()->create();
    $manager->assignRole('manager');

    $this->actingAs($manager)->get(route('app-data.index'))->assertForbidden();
    $this->actingAs($manager)->get(route('apps.index'))->assertOk() // Cài đặt app vẫn mở cho mọi người (cài app)
        ->assertInertia(fn (Assert $p) => $p->missing('data')->where('navigation', fn ($nav) => ! in_array('app-data.index', collect($nav)->pluck('items')->flatten(1)->pluck('route')->all(), true)));
    $this->actingAs($manager)->post(route('app-data.wipe'), ['items' => ['all'], 'confirm' => 'XOA TAT CA', 'password' => 'password'])->assertForbidden();
    $this->actingAs($manager)->post(route('app-data.backups.store'))->assertForbidden();
    $this->actingAs($manager)->get(route('app-data.backups.download', 'pos-20261218-101500-thu-cong.zip'))->assertForbidden();

    $this->actingAs($this->admin)->get(route('app-data.index'))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Data/Index')->has('data.sets')->where('data.confirm.all', 'XOA TAT CA')
            ->where('navigation', fn ($nav) => in_array('app-data.index', collect($nav)->pluck('items')->flatten(1)->pluck('route')->all(), true)));
});

it('sai mật khẩu hoặc sai chữ xác nhận thì không xóa, không sao lưu', function () {
    dwSeed();
    $before = dwCounts();

    dwWipe(['customers'], 'XOA', 'sai-mat-khau')->assertSessionHasErrors('password');
    dwWipe(['customers'], 'XONG')->assertSessionHasErrors('confirm');
    dwWipe(['all'], 'XOA')->assertSessionHasErrors('confirm'); // Tất cả phải gõ chữ riêng
    dwWipe([])->assertSessionHasErrors('items');
    dwWipe(['users'])->assertSessionHasErrors('items.0');
    dwWipe(['customer_packages'])->assertSessionHasErrors('items.0'); // mục ẩn chỉ bị xóa kèm

    expect(dwCounts())->toBe($before)->and(Backup::all())->toBe([]);
});

it('xóa từng mục: đúng các bảng bị dọn, mọi bảng khác giữ nguyên', function () {
    dwSeed();
    $packages = ['customer_packages', 'customer_package_items', 'customer_package_uses', 'customer_package_adjustments'];
    $stock = ['stock_movements', 'stock_document_lines', 'stock_documents', 'stock_levels'];
    $expected = [
        'customers' => ['customers', 'customer_debt_entries', 'appointments', 'appointment_items', 'booking_requests', 'booking_request_items', ...$packages],
        'products' => ['products', 'product_prices', 'product_option_groups', 'product_options', 'product_components', 'categories', ...$stock],
        'services' => ['services', 'service_packages', 'service_package_items', 'service_categories', ...$packages],
        'sales' => ['sales', 'sale_lines', 'sale_line_components', 'sale_payments', 'sale_returns', 'sale_return_lines', 'customer_debt_entries', ...$packages],
        'stock' => ['suppliers', ...$stock],
        'appointments' => ['appointments', 'appointment_items', 'booking_requests', 'booking_request_items'],
        'attendance' => ['attendance_records', 'attendance_requests', 'attendance_locks', 'attendance_pet_marks', 'attendance_pet_picks', 'attendance_pet_trees', 'attendance_pet_months'],
        'notifications' => ['app_notifications', 'notification_deliveries'],
        'tasks' => ['tasks', 'task_staff', 'task_events', 'task_photos'],
    ];
    $wiper = app(DataWiper::class);
    expect($wiper->selectable())->toEqualCanonicalizing(array_keys($expected)); // thêm mục mới thì thêm ở đây

    $before = dwCounts();
    foreach ($expected as $key => $tables) {
        expect(array_sum(array_intersect_key($before, array_flip($tables))))->toBeGreaterThan(0);

        DB::beginTransaction();
        $wiper->wipe([$key], $this->admin, 'x.zip');
        $after = dwCounts();
        DB::rollBack();

        $want = array_replace($before, array_fill_keys($tables, 0), ['activity_log' => $before['activity_log'] + 1]);
        expect($after)->toBe($want, "Mục {$key}");
    }
});

it('xóa khách: hóa đơn vẫn còn tên khách, gỡ liên kết, có bản sao lưu và nhật ký', function () {
    dwSeed();
    $sale = Sale::whereNotNull('customer_id')->first();

    dwWipe(['customers'], ' xóa ')->assertRedirect(route('app-data.index'))->assertSessionHas('success');

    expect(DB::table('customers')->count())->toBe(0)
        ->and($sale->fresh()->customer_id)->toBeNull()
        ->and($sale->fresh()->customer_name)->toBe($sale->customer_name)
        ->and(DB::table('sale_lines')->whereNotNull('customer_package_id')->count())->toBe(0)
        ->and(DB::table('sale_returns')->whereNotNull('customer_id')->count())->toBe(0);

    $backup = Backup::all();
    expect($backup)->toHaveCount(1)->and($backup[0]['kind'])->toBe(Backup::BEFORE_WIPE);
    $this->actingAs($this->admin)->get(route('app-data.index'))
        ->assertInertia(fn (Assert $p) => $p->where('data.history.0.text', 'Xóa dữ liệu: Khách hàng')->where('data.history.0.by', $this->admin->name));
    $this->get(route('sales.index'))->assertOk();
    $this->get(route('dashboard'))->assertOk();
});

it('xóa bán hàng: chi tiêu và nợ của khách về 0, tồn kho giữ nguyên', function () {
    dwSeed();
    $stock = DB::table('stock_levels')->orderBy('id')->pluck('on_hand', 'product_id')->all();

    dwWipe(['sales'])->assertSessionHas('success');

    expect((float) DB::table('customers')->sum('total_spent'))->toBe(0.0)
        ->and((float) DB::table('customers')->sum('debt_balance'))->toBe(0.0)
        ->and(DB::table('stock_levels')->orderBy('id')->pluck('on_hand', 'product_id')->all())->toBe($stock);
});

it('xóa sản phẩm: ảnh sản phẩm bị xóa, hóa đơn cũ vẫn trả hàng được (chỉ hoàn tiền)', function () {
    dwSeed();
    File::put($this->public.'/uploads/products/a.jpg', 'anh');
    File::ensureDirectoryExists($this->public.'/uploads/branding');
    File::put($this->public.'/uploads/branding/logo.png', 'logo');
    DB::table('products')->limit(1)->update(['image' => 'uploads/products/a.jpg']);
    DB::table('products')->orderByDesc('id')->limit(1)->update(['image' => '../.env']); // đường dẫn lạ thì bỏ qua

    $line = DB::table('sale_lines')->where('type', 'product')->where('returned_qty', 0)->first();
    dwWipe(['products'])->assertSessionHas('success');

    expect(File::exists($this->public.'/uploads/products/a.jpg'))->toBeFalse()
        ->and(File::exists($this->public.'/uploads/branding/logo.png'))->toBeTrue()
        ->and(DB::table('units')->count())->toBeGreaterThan(0);

    $return = app(SaleReturnService::class)->create(Sale::find($line->sale_id), [['line_id' => $line->id, 'quantity' => $line->quantity]], 'cash', null, $this->admin->id);
    expect($return->refund_total)->toBeGreaterThan(0)
        ->and((bool) DB::table('sale_return_lines')->where('sale_return_id', $return->id)->value('restocked'))->toBeFalse();
});

it('Tất cả: app về như mới cài, còn một tài khoản admin giữ mật khẩu người xóa', function () {
    $fresh = dwCounts();
    dwSeed();
    Setting::write(['shop_name' => 'Đông Á']);
    DB::table('roles')->insert(['name' => 'thu-kho-2', 'guard_name' => 'web']);
    File::put($this->public.'/uploads/products/a.jpg', 'anh');

    // Quản trị viên khác (không phải tài khoản "admin") bấm xóa
    $boss = User::factory()->create(['username' => 'chu.tiem', 'password' => 'mat-khau-chu']);
    $boss->assignRole('admin');

    $this->actingAs($boss)->post(route('app-data.wipe'), ['items' => ['all'], 'confirm' => 'xoa tat ca', 'password' => 'mat-khau-chu'])
        ->assertRedirect(route('login'))->assertSessionHas('status');
    $this->assertGuest();

    expect(dwCounts())->toBe(array_replace($fresh, ['activity_log' => 1]))
        ->and(Setting::branding()['name'])->toBe('Pos')
        ->and(DB::table('units')->pluck('name')->all())->toBe(['Cái'])
        ->and(DB::table('price_lists')->pluck('name')->all())->toBe(['Bán lẻ'])
        ->and(Backup::uploads())->toBe([])
        ->and(Backup::all())->toHaveCount(1);

    $admin = User::sole();
    expect($admin->username)->toBe('admin')->and($admin->hasRole('admin'))->toBeTrue()
        ->and(Hash::check('mat-khau-chu', $admin->password))->toBeTrue()
        ->and(Hash::check('admin', $admin->password))->toBeFalse();

    $this->post(route('login'), ['login' => 'admin', 'password' => 'mat-khau-chu'])->assertRedirect();
    $this->assertAuthenticatedAs($admin);
    $this->get(route('dashboard'))->assertOk();
});

it('không sao lưu được thì không xóa gì', function () {
    dwSeed();
    $before = dwCounts();
    Storage::disk('local')->put('backups', 'một file chiếm chỗ thư mục');

    dwWipe(['customers'])->assertSessionHas('error');
    dwWipe(['all'], 'XOA TAT CA')->assertSessionHas('error');

    expect(dwCounts())->toBe($before);
    $this->assertAuthenticatedAs($this->admin);
});
