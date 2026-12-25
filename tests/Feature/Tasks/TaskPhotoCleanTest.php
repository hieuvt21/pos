<?php

use App\Models\User;
use App\Modules\Core\Support\Backup;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\PrivateUpload;
use App\Modules\Core\Support\UploadStores;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskPhoto;
use App\Modules\Tasks\Models\TaskStaff;
use App\Modules\Tasks\Services\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/*
 * Hệ thống → Dữ liệu > Ảnh công việc (quyết định #150) và ảnh công việc trong bản sao lưu (#151).
 * Ảnh, file sao lưu, public/uploads đều nằm ở thư mục tạm.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-28 08:00:00');
    Storage::fake('local');
    $this->public = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pos-photo-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->public.'/uploads/products');
    File::put($this->public.'/uploads/products/sp.jpg', 'anh-san-pham');
    app()->usePublicPath($this->public);

    $this->artisan('pos:sync');
    Features::save('retail');
    $this->admin = User::where('username', 'admin')->first();
    $this->admin->forceFill(['name' => 'Chủ tiệm', 'password' => 'mat-khau-1', 'must_change_password' => false])->save();
    $this->an = User::factory()->create(['name' => 'An']);
    $this->an->assignRole('warehouse');
});

afterEach(fn () => File::deleteDirectory($this->public));

/** File ảnh giả nặng `$kb` KB, tạo cách đây `$hours` giờ. */
function tpFile(string $name, int $kb, int $hours = 48): string
{
    $path = 'private-uploads/'.TaskService::PHOTO_FOLDER."/{$name}.jpg";
    Storage::disk('local')->put($path, str_repeat('x', $kb * 1024));
    touch(Storage::disk('local')->path($path), now()->subHours($hours)->getTimestamp());

    return $path;
}

/** Một việc có `$photos` ảnh, mỗi ảnh 100 KB. `$at` = lúc xong / hủy. */
function tpTask(string $code, string $status, ?string $at, int $photos = 1): Task
{
    $task = Task::create([
        'code' => $code, 'title' => 'Lắp đặt', 'date' => '2026-01-05', 'status' => $status, 'result_note' => 'Đã thử nước', 'created_by' => test()->admin->id,
        'completed_at' => $status === Task::DONE ? $at : null, 'cancelled_at' => $status === Task::CANCELLED ? $at : null,
    ]);
    TaskStaff::create(['task_id' => $task->id, 'user_id' => test()->an->id, 'user_name' => 'An', 'status' => 'accepted', 'assigned_at' => '2026-01-04 08:00:00', 'accepted_at' => '2026-01-04 09:00:00', 'worked' => $status === Task::DONE ? true : null]);
    $task->events()->create(['type' => 'completed', 'user_name' => 'An', 'created_at' => $at ?? '2026-01-05 10:00:00']);
    for ($i = 1; $i <= $photos; $i++) {
        $task->photos()->create(['path' => tpFile(strtolower($code)."-{$i}", 100), 'created_at' => $at ?? '2026-01-05 10:00:00']);
    }

    return $task;
}

function tpStore(): ?array
{
    return app(UploadStores::class)->overview()[0] ?? null;
}

function tpClean(array $data, ?User $by = null, bool $confirmed = true)
{
    return test()->actingAs($by ?? test()->admin)->withSession($confirmed ? passwordConfirmed() : ['auth.password_confirmed_at' => 0])
        ->from(route('app-data.index'))->delete(route('app-data.uploads.clean', 'tasks'), $data);
}

/** @return list<string> tên ảnh công việc trong bản sao lưu */
function tpInBackup(string $name): array
{
    $zip = new ZipArchive;
    expect($zip->open(Backup::path($name)))->toBeTrue();
    $out = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        if (str_starts_with($zip->getNameIndex($i), 'private-uploads/')) {
            $out[] = $zip->getNameIndex($i);
        }
    }
    $zip->close();

    return $out;
}

function tpGuide(string $name): string
{
    $zip = new ZipArchive;
    $zip->open(Backup::path($name));
    $text = $zip->getFromName('HUONG-DAN.txt');
    $zip->close();

    return $text;
}

it('trang Dữ liệu: đếm ảnh và dung lượng, gộp theo ngày xong hoặc hủy, tính riêng ảnh thừa', function () {
    tpTask('CV-1', Task::DONE, '2026-03-10 15:00:00', 2);
    tpTask('CV-2', Task::CANCELLED, '2026-03-10 23:59:59');
    tpTask('CV-3', Task::DONE, '2026-11-20 09:00:00');
    tpTask('CV-4', Task::ACCEPTED, null); // đang mở: tính vào dung lượng, không nằm trong phần xóa được
    tpFile('thua-cu', 50, 25);
    tpFile('dang-luu', 50, 1);

    $kb = 1024;
    $this->actingAs($this->admin)->get(route('app-data.index'))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->has('data.stores', 1)
        ->where('data.stores.0.label', 'Ảnh công việc')
        ->where('data.stores.0.count', 7)->where('data.stores.0.bytes', 600 * $kb)
        ->where('data.stores.0.orphans', ['count' => 1, 'bytes' => 50 * $kb])
        ->where('data.stores.0.days', [
            ['date' => '2026-03-10', 'count' => 3, 'bytes' => 300 * $kb],
            ['date' => '2026-11-20', 'count' => 1, 'bytes' => 100 * $kb],
        ])
        ->where('data.stores.0.cutoffs', [
            ['months' => 3, 'date' => '2026-09-28'], ['months' => 6, 'date' => '2026-06-28'], ['months' => 12, 'date' => '2025-12-28'],
        ]));

    expect(UploadStores::sizeText(0))->toBe('0 KB')->and(UploadStores::sizeText(300 * $kb))->toBe('300 KB')->and(UploadStores::sizeText(25_480_000))->toBe('24,3 MB');
});

it('tắt Giao việc: không có ảnh thì ẩn khối, còn ảnh thì vẫn hiện để dọn', function () {
    expect(tpStore()['count'])->toBe(0);
    Features::save('spa');
    expect(tpStore())->toBeNull();
    tpTask('CV-1', Task::DONE, '2026-03-10 15:00:00');
    expect(tpStore()['count'])->toBe(1);
});

it('xóa ảnh cũ theo mốc: chỉ việc xong hoặc hủy trước ngày đó, giữ việc và ghi chú, ghi dấu vào lịch sử', function () {
    $done = tpTask('CV-1', Task::DONE, '2026-09-27 23:59:59', 2);
    $cancelled = tpTask('CV-2', Task::CANCELLED, '2026-03-01 08:00:00');
    $sameDay = tpTask('CV-3', Task::DONE, '2026-09-28 00:00:00'); // đúng ngày mốc: chưa xóa
    $open = tpTask('CV-4', Task::ACCEPTED, null); // việc cũ được mở lại
    $orphan = tpFile('thua-cu', 50, 25);
    $saving = tpFile('dang-luu', 50, 1);
    $journal = fn () => $this->actingAs($this->admin)->get(route('task_journal.index', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-28']))->viewData('page')['props']['journal'];
    $before = $journal();

    tpClean(['before' => '2026-09-28'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Đã xóa 4 ảnh, giải phóng 350 KB.');

    expect(array_keys(PrivateUpload::files('tasks')))->toEqualCanonicalizing([$saving, 'private-uploads/tasks/cv-3-1.jpg', 'private-uploads/tasks/cv-4-1.jpg'])
        ->and(PrivateUpload::path($orphan))->toBeNull()
        ->and(TaskPhoto::pluck('task_id')->all())->toEqualCanonicalizing([$sameDay->id, $open->id])
        ->and(Task::count())->toBe(4)->and($done->fresh()->result_note)->toBe('Đã thử nước')->and($done->fresh()->status)->toBe(Task::DONE)
        ->and($done->events()->where('type', 'photos_deleted')->sole()->only(['type', 'user_name', 'changes']))->toBe(['type' => 'photos_deleted', 'user_name' => 'Chủ tiệm', 'changes' => [['label' => 'Ảnh', 'from' => '2 ảnh', 'to' => null]]])
        ->and($cancelled->events()->where('type', 'photos_deleted')->count())->toBe(1)
        ->and($sameDay->events()->where('type', 'photos_deleted')->count())->toBe(0)
        ->and(DB::table('activity_log')->latest('id')->value('description'))->toBe('Xóa ảnh công việc trước ngày 28/09/2026: 4 ảnh, 350 KB')
        ->and($journal())->toBe($before); // dọn ảnh không phải việc của nhân viên

    $this->actingAs($this->an)->get(route('tasks.show', $done))->assertInertia(fn (Assert $p) => $p
        ->where('task.photos', [])->where('task.photos_missing', 0)
        ->where('task.photos_deleted_at', fn (string $at) => str_starts_with($at, '2026-12-28'))
        ->where('task.events.0.label', 'Xóa ảnh cũ'));
    $this->get(route('tasks.show', $open))->assertInertia(fn (Assert $p) => $p->has('task.photos', 1)->where('task.photos_deleted_at', null));

    tpClean(['before' => '2026-09-28'])->assertSessionHas('success', 'Không có ảnh nào cũ hơn mốc này.');
    expect($done->events()->where('type', 'photos_deleted')->count())->toBe(1);
});

it('việc đã dọn ảnh, mở lại rồi làm xong lần nữa: ảnh mới hiện bình thường, không còn báo đã xóa', function () {
    $task = tpTask('CV-1', Task::DONE, '2026-03-10 15:00:00', 5);
    tpClean(['before' => '2026-12-28']);
    $this->actingAs($this->admin)->post(route('tasks.reopen', $task))->assertSessionHas('success');
    $this->actingAs($this->an)->get(route('tasks.show', $task))->assertInertia(fn (Assert $p) => $p->whereNot('task.photos_deleted_at', null));

    $photos = array_map(fn (int $i) => UploadedFile::fake()->image("{$i}.jpg"), range(1, 5));
    $this->post(route('tasks.complete', $task), ['worked' => [$this->an->id], 'photos' => $photos])->assertSessionHasNoErrors();
    $this->get(route('tasks.show', $task))->assertInertia(fn (Assert $p) => $p->has('task.photos', 5)->where('task.photos_deleted_at', null));
    expect(tpStore()['count'])->toBe(5); // thư mục khai trong module.php đúng là nơi app lưu ảnh
});

it('chỉ quản trị viên, phải nhập mật khẩu, ngày phải hợp lệ', function () {
    tpTask('CV-1', Task::DONE, '2026-03-10 15:00:00');
    $manager = User::factory()->create();
    $manager->assignRole('manager');

    tpClean(['before' => '2026-12-28'], $manager)->assertForbidden();
    tpClean(['before' => '2026-12-28'], $this->an)->assertForbidden();
    tpClean(['before' => '2026-12-28'], confirmed: false)->assertSessionHasErrors('password_confirm');
    tpClean([])->assertSessionHasErrors(['before' => 'Chọn ngày.']);
    tpClean(['before' => '28/12/2026'])->assertSessionHasErrors('before');
    tpClean(['before' => '2026-12-29'])->assertSessionHasErrors(['before' => 'Chỉ chọn được ngày từ hôm nay trở về trước.']);
    $this->delete(route('app-data.uploads.clean', 'products'), ['before' => '2026-12-28'])->assertNotFound(); // kho không khai báo
    expect(TaskPhoto::count())->toBe(1)->and(PrivateUpload::files('tasks'))->toHaveCount(1);
});

it('sao lưu: mặc định không kèm ảnh công việc, tích ô thì kèm; file hướng dẫn ghi đúng', function () {
    $this->actingAs($this->admin)->post(route('app-data.backups.store'))->assertSessionHas('success');
    expect(tpGuide(Backup::all()[0]['name']))->toContain('Ảnh công việc: lúc sao lưu chưa có ảnh nào.');

    tpTask('CV-1', Task::DONE, '2026-03-10 15:00:00', 2);
    $this->travel(1)->minutes();
    $this->post(route('app-data.backups.store'))->assertSessionHas('success');
    $without = Backup::all()[0]['name'];
    $this->travel(1)->minutes();
    $this->post(route('app-data.backups.store'), ['stores' => ['tasks']])->assertSessionHas('success');
    $with = Backup::all()[0]['name'];

    expect(tpInBackup($without))->toBe([])->and(Backup::stores($without))->toBe([])
        ->and(tpGuide($without))->toContain('Ảnh công việc: KHÔNG kèm (2 ảnh vẫn nằm trên máy chủ lúc sao lưu)')
        ->and(tpInBackup($with))->toBe(['private-uploads/tasks/cv-1-1.jpg', 'private-uploads/tasks/cv-1-2.jpg'])->and(Backup::stores($with))->toBe(['Ảnh công việc'])
        ->and(tpGuide($with))->toContain('Ảnh công việc: CÓ kèm (2 ảnh), trong thư mục private-uploads/tasks.');
    foreach ([$without, $with] as $name) { // ảnh ở public/uploads luôn có
        $zip = new ZipArchive;
        $zip->open(Backup::path($name));
        expect($zip->getFromName('uploads/products/sp.jpg'))->toBe('anh-san-pham');
        $zip->close();
    }

    $this->post(route('app-data.backups.store'), ['stores' => ['khac']])->assertSessionHasErrors('stores.0');
    $this->get(route('app-data.index'))->assertInertia(fn (Assert $p) => $p->where('data.backups.0.stores', ['Ảnh công việc'])->where('data.backups.1.stores', []));
});

it('bản sao lưu tự tạo trước khi xóa: có xóa Công việc thì luôn kèm ảnh, xóa mục khác thì không', function () {
    tpTask('CV-1', Task::DONE, '2026-03-10 15:00:00');
    $wipe = fn (array $items, string $confirm = 'XOA') => $this->actingAs($this->admin)->post(route('app-data.wipe'), ['items' => $items, 'confirm' => $confirm, 'password' => 'mat-khau-1'])->assertSessionHasNoErrors();

    $wipe(['notifications']);
    expect(tpInBackup(Backup::all()[0]['name']))->toBe([])->and(PrivateUpload::files('tasks'))->toHaveCount(1);

    $this->travel(1)->minutes();
    $wipe(['tasks']);
    expect(tpInBackup(Backup::all()[0]['name']))->toBe(['private-uploads/tasks/cv-1-1.jpg'])->and(PrivateUpload::files('tasks'))->toBe([]);

    tpTask('CV-2', Task::ACCEPTED, null);
    $this->travel(1)->minutes();
    $wipe(['all'], 'XOA TAT CA');
    expect(tpInBackup(Backup::all()[0]['name']))->toBe(['private-uploads/tasks/cv-2-1.jpg'])->and(PrivateUpload::files('tasks'))->toBe([]);
});

it('xóa dữ liệu mẫu cũng xóa công việc nên bản sao lưu phải kèm ảnh', function () {
    User::factory()->create(['username' => 'demo.quanly']);
    tpTask('CV-1', Task::DONE, '2026-03-10 15:00:00');
    $this->actingAs($this->admin)->delete(route('app-data.demo.destroy'), ['confirm' => 'XOA', 'password' => 'mat-khau-1'])->assertSessionHas('success');
    expect(tpInBackup(Backup::all()[0]['name']))->toBe(['private-uploads/tasks/cv-1-1.jpg'])->and(Task::count())->toBe(0);
});

it('mất file ảnh (khôi phục từ bản sao lưu không kèm ảnh): báo thiếu mấy ảnh, không hiện ảnh hỏng', function () {
    $task = tpTask('CV-1', Task::DONE, '2026-03-10 15:00:00', 3);
    PrivateUpload::delete([$task->photos()->value('path')]);

    $this->actingAs($this->an)->get(route('tasks.show', $task))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->has('task.photos', 2)->where('task.photos_missing', 1)->where('task.photos_deleted_at', null));
    expect(tpStore())->toMatchArray(['count' => 2, 'days' => [['date' => '2026-03-10', 'count' => 2, 'bytes' => 200 * 1024]]]);
});

it('máy chủ chặn ảnh nặng hơn 400 KB', function () {
    $task = tpTask('CV-1', Task::ACCEPTED, null, 0);
    $send = fn (int $kb) => $this->actingAs($this->an)->post(route('tasks.complete', $task), ['worked' => [$this->an->id], 'photos' => [UploadedFile::fake()->image('a.jpg')->size($kb)]]);

    $send(401)->assertSessionHasErrors(['photos.0' => 'Ảnh quá nặng (tối đa 400 KB). Hãy tải lại trang rồi chọn lại ảnh.']);
    $send(400)->assertSessionHasNoErrors();
    expect($task->photos()->count())->toBe(1);
});

it('vừa mở nhiều trang (chuông hỏi liên tục) thì vẫn bấm được nút ở trang Dữ liệu', function () {
    $this->actingAs($this->admin);
    foreach (range(1, 12) as $i) {
        $this->getJson(route('notifications.feed'))->assertOk();
    }
    $this->post(route('app-data.backups.store'))->assertSessionHas('success'); // trước đây 429 vì giới hạn đếm chung
});
