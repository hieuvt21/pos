<?php

use App\Models\User;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\AppTables;
use App\Modules\Core\Support\Backup;
use App\Modules\Core\Support\DriveBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const BK_URL = 'https://script.google.com/macros/s/AKfycbTestTestTestTestTest_-1/exec';

beforeEach(function () {
    $this->withoutVite();
    $this->public = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pos-backup-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->public.'/uploads/products');
    app()->usePublicPath($this->public);
    Storage::fake('local');
    Http::preventStrayRequests();

    $this->artisan('pos:sync');
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['must_change_password' => false])->save();
    $this->actingAs($this->admin)->withSession(passwordConfirmed()); // tải, xóa bản sao lưu, Drive hỏi mật khẩu (nhớ 10 phút)
});

afterEach(fn () => File::deleteDirectory($this->public));

/** Trả lời giống đoạn Apps Script: ping và nhận file. */
function bkFakeDrive(): void
{
    Http::fake([BK_URL => function (HttpRequest $r) {
        $size = strlen(base64_decode($r['data'] ?? ''));

        return Http::response(['ok' => true, 'folder' => 'https://drive.google.com/drive/folders/abc'] + ($r['action'] === 'upload' ? ['size' => $size] : []));
    }]);
}

it('bản sao lưu nhập lại được: đủ mọi bảng, đúng từng dòng, kèm ảnh', function () {
    $this->artisan('pos:demo', ['--password' => 'demo-123', '--days' => 3])->assertSuccessful();
    Setting::write(['shop_name' => "Tiệm 'Cô Ba' \\ 100%\nDòng 2 ; -- x"]); // ký tự dễ hỏng câu SQL
    File::put($this->public.'/uploads/products/a.jpg', 'anh-san-pham');

    $zip = new ZipArchive;
    expect($zip->open(Backup::path(Backup::create())))->toBeTrue()
        ->and($zip->getFromName('uploads/products/a.jpg'))->toBe('anh-san-pham')
        ->and($zip->getFromName('HUONG-DAN.txt'))->toContain('phpMyAdmin');

    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec($zip->getFromName('database.sql'));
    $zip->close();

    foreach (['migrations', ...AppTables::all()] as $table) {
        $old = in_array($table, AppTables::RUNTIME, true) ? [] : DB::table($table)->get()->map(fn ($r) => (array) $r)->all();
        $new = $pdo->query("SELECT * FROM \"{$table}\"")->fetchAll(PDO::FETCH_ASSOC);
        expect($new)->toEqual($old, "Bảng {$table}");
    }
});

it('giữ 5 bản gần nhất, tải về và xóa được, không đọc được file khác', function () {
    foreach (range(1, 6) as $i) {
        $this->travel(1)->minutes();
        Backup::create();
    }
    $this->travel(1)->minutes();
    $this->post(route('app-data.backups.store'))->assertSessionHas('success');
    $all = Backup::all();
    expect($all)->toHaveCount(Backup::KEEP)->and($all[0]['created_at'] > $all[4]['created_at'])->toBeTrue()
        ->and(Storage::disk('local')->files('backups'))->toHaveCount(Backup::KEEP); // không sót file tạm

    $name = $all[0]['name'];
    $this->get(route('app-data.backups.download', $name))->assertOk()->assertDownload($name);
    $this->delete(route('app-data.backups.destroy', $name))->assertSessionHas('success');
    $this->get(route('app-data.backups.download', $name))->assertNotFound();

    $this->get('/app-data/backups/..%2F..%2F.env')->assertNotFound();
    $this->get('/app-data/backups/pos-20261218-101500-khac.zip')->assertNotFound();
});

it('kết nối Drive: chỉ nhận đường dẫn Apps Script và phải trả lời đúng', function () {
    $this->put(route('app-data.drive.connect'), ['url' => 'https://example.com/macros/s/AKfycbTestTestTestTestTest/exec'])->assertSessionHasErrors('url');
    $this->put(route('app-data.drive.connect'), ['url' => 'https://script.google.com.evil.vn/macros/s/AKfycbTestTestTestTestTest/exec'])->assertSessionHasErrors('url');
    Http::assertNothingSent();

    Http::fake([BK_URL => Http::sequence()->push('<html>Đăng nhập</html>')->push(['ok' => false, 'message' => 'Sai khóa.'])]);
    $this->put(route('app-data.drive.connect'), ['url' => BK_URL])->assertSessionHasErrors(['url' => 'Google không trả lời đúng. Kiểm tra lại bước Triển khai: ai có quyền truy cập phải chọn "Bất kỳ ai" (Anyone), và đã bấm cho phép truy cập Drive.']);
    $this->put(route('app-data.drive.connect'), ['url' => BK_URL])->assertSessionHasErrors(['url' => 'Google Drive báo lỗi: Sai khóa.']);
    expect(DriveBackup::config()['url'])->toBeNull();
});

it('gửi bản sao lưu nhỏ lên Drive trong một lần, đánh dấu đã gửi', function () {
    bkFakeDrive();
    $this->put(route('app-data.drive.connect'), ['url' => BK_URL])->assertSessionHasNoErrors();
    expect(DriveBackup::config()['folder'])->toBe('https://drive.google.com/drive/folders/abc');

    $name = Backup::create();
    $this->postJson(route('app-data.backups.drive', $name), ['part' => 0])->assertOk()->assertJson(['ok' => true, 'total' => 1, 'done' => true]);

    Http::assertSent(fn (HttpRequest $r) => $r['action'] === 'upload' && $r['name'] === $name
        && base64_decode($r['data']) === file_get_contents(Backup::path($name))
        && str_contains(DriveBackup::script(), $r['key']));
    expect(DriveBackup::config()['sent'])->toHaveKey($name);

    $this->delete(route('app-data.drive.disconnect'));
    $this->postJson(route('app-data.backups.drive', $name))->assertOk()->assertJson(['ok' => false, 'message' => 'Chưa kết nối Google Drive.']);
});

it('bản sao lưu lớn được chia phần: dữ liệu riêng, ảnh riêng, mỗi phần mở được', function () {
    bkFakeDrive();
    DriveBackup::connect(BK_URL);
    foreach (range(1, 4) as $i) {
        File::put($this->public."/uploads/products/{$i}.jpg", random_bytes(4 * 1024 * 1024));
    }
    $name = Backup::create();

    $sent = [];
    for ($part = 0, $done = false; ! $done; $part++) {
        $done = $this->postJson(route('app-data.backups.drive', $name), ['part' => $part])->assertOk()->assertJson(['ok' => true, 'total' => 3])->json('done');
    }
    Http::assertSent(function (HttpRequest $r) use (&$sent) {
        if ($r['action'] === 'upload') {
            $tmp = tempnam(sys_get_temp_dir(), 'bk');
            file_put_contents($tmp, base64_decode($r['data']));
            $zip = new ZipArchive;
            expect($zip->open($tmp))->toBeTrue()->and(filesize($tmp))->toBeLessThanOrEqual(Backup::PART_BYTES + 4096);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $sent[$r['name']][] = $zip->getNameIndex($i);
            }
            $zip->close();
            unlink($tmp);
        }

        return true;
    });

    $base = substr($name, 0, -4);
    expect($sent)->toBe([
        "{$base}-phan-1-tren-3.zip" => ['database.sql', 'HUONG-DAN.txt'],
        "{$base}-phan-2-tren-3.zip" => ['uploads/products/1.jpg', 'uploads/products/2.jpg'],
        "{$base}-phan-3-tren-3.zip" => ['uploads/products/3.jpg', 'uploads/products/4.jpg'],
    ])->and(Storage::disk('local')->files('backups'))->toHaveCount(1);
});
