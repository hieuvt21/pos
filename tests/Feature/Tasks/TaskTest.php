<?php

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Support\Backup;
use App\Modules\Core\Support\DataWiper;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Core\Support\PrivateUpload;
use App\Modules\Customers\Models\Customer;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskStaff;
use App\Modules\Tasks\Support\TaskCounter;
use App\Modules\Tasks\Support\TaskNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-28 08:00:00');
    Storage::fake('local');
    $this->artisan('pos:sync');
    Features::save('retail'); // mẫu Spa tắt Giao việc

    $this->manager = tkUser('manager', 'Hà');
    $this->cashier = tkUser('cashier', 'Ánh');
    $this->an = tkUser('warehouse', 'An');
    $this->binh = tkUser('warehouse', 'Bình');
    $this->customer = Customer::create(['code' => 'KH-T1', 'name' => 'Nguyễn Văn Khách', 'phone' => '0901234567', 'address' => '12 Lê Lợi, Huế']);
    $unit = Unit::where('is_default', true)->value('id');
    $category = Category::create(['name' => 'Máy lọc nước', 'is_active' => true])->id;
    foreach (['a' => 'Máy lọc nước', 'b' => 'Lõi lọc số 1'] as $k => $name) {
        $this->{$k} = Product::create(['code' => 'SP-T'.$k, 'name' => $name, 'category_id' => $category, 'unit_id' => $unit, 'track_stock' => false, 'cost_price' => 1000]);
        ProductPrice::create(['product_id' => $this->{$k}->id, 'price_list_id' => PriceList::where('is_default', true)->value('id'), 'price' => 10000, 'min_qty' => null]);
    }
});

function tkUser(?string $role, string $name): User
{
    $u = User::factory()->create(['name' => $name]);
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

function tkSale(bool $walkin = false): Sale
{
    $t = test();

    return app(SaleService::class)->checkout([
        'customer_id' => $walkin ? null : $t->customer->id, 'sold_by' => $t->cashier->id,
        'lines' => [['type' => 'product', 'id' => $t->a->id, 'qty' => 1], ['type' => 'product', 'id' => $t->b->id, 'qty' => 2]],
        'payments' => [['method' => 'cash', 'amount' => 30000]],
    ], $t->cashier->id);
}

function tkData(array $staff, array $over = []): array
{
    return $over + ['title' => 'Lắp đặt', 'staff' => array_map(fn (User $u) => $u->id, $staff), 'date' => '2026-12-28', 'time' => '14:00', 'customer_name' => 'Cô Tư', 'customer_phone' => '0912345678', 'address' => '5 Hùng Vương'];
}

/** Giao một việc qua route thật. */
function tkAssign(User $by, array $staff, array $over = []): Task
{
    $id = test()->actingAs($by)->postJson(route('tasks.store'), tkData($staff, $over))->assertCreated()->json('id');

    return Task::with('staff')->findOrFail($id);
}

function tkPost(User $user, string $action, Task $task, array $data = [])
{
    return test()->actingAs($user)->from(route('tasks.show', $task))->post(route("tasks.{$action}", $task), $data);
}

/** @return list<string> tiêu đề thông báo của một người, cũ trước */
function tkTitles(User $user, ?string $type = null): array
{
    return AppNotification::where('user_id', $user->id)->when($type, fn ($q) => $q->where('type', $type))->orderBy('id')->pluck('title')->all();
}

function tkStatus(Task $task, User $user): ?string
{
    return TaskStaff::where('task_id', $task->id)->where('user_id', $user->id)->value('status');
}

it('giao việc từ hóa đơn: điền sẵn khách, địa chỉ, hàng; giao nhiều người, báo từng người', function () {
    $sale = tkSale();
    $form = $this->actingAs($this->cashier)->getJson(route('tasks.form', ['sale' => $sale->id]))->assertOk();
    expect($form->json('sale'))->toMatchArray(['code' => $sale->code, 'customer_id' => $this->customer->id, 'customer_name' => 'Nguyễn Văn Khách', 'customer_phone' => '0901234567', 'address' => '12 Lê Lợi, Huế', 'existing' => 0])
        ->and(collect($form->json('sale.items'))->pluck('quantity', 'name')->all())->toBe(['Máy lọc nước' => 1, 'Lõi lọc số 1' => 2])
        ->and(collect($form->json('staff'))->pluck('name')->all())->toContain('An', 'Bình', 'Ánh', 'Hà');

    $line = $form->json('sale.items.0.line_id');
    $task = tkAssign($this->cashier, [$this->an, $this->binh], ['sale_id' => $sale->id, 'line_ids' => [$line], 'customer_name' => 'Nguyễn Văn Khách']);

    expect($task->code)->toBe('CV-2612-0001')
        ->and($task->status)->toBe(Task::PENDING)
        ->and($task->sale_id)->toBe($sale->id)->and($task->sale_code)->toBe($sale->code)->and($task->customer_id)->toBe($this->customer->id)
        ->and(array_column($task->items, 'name'))->toBe(['Máy lọc nước'])
        ->and($task->staff->pluck('status', 'user_name')->all())->toBe(['An' => 'pending', 'Bình' => 'pending'])
        ->and(tkTitles($this->an))->toBe(['Việc mới: Lắp đặt, Nguyễn Văn Khách (14:00 28/12)'])
        ->and(tkTitles($this->binh))->toHaveCount(1)
        ->and(tkTitles($this->cashier, TaskNotices::STAFF))->toBe([])
        ->and(TaskCounter::waiting($this->an))->toBe(1);

    // Giao thêm lần nữa thì được nhắc hóa đơn này đã có việc
    $this->getJson(route('tasks.form', ['sale' => $sale->id]))->assertJsonPath('sale.existing', 1);
    $this->getJson(route('tasks.for_sale', $sale))->assertOk()->assertJsonPath('tasks.0.code', $task->code)->assertJsonPath('others', 0);
});

it('giao việc không có hóa đơn: khách lẻ gõ tay, hoặc chọn khách có sẵn', function () {
    $walkin = tkAssign($this->manager, [$this->an], ['title' => 'Bảo hành', 'time' => null, 'note' => 'Mang theo thang']);
    expect($walkin->sale_id)->toBeNull()->and($walkin->customer_id)->toBeNull()->and($walkin->customer_name)->toBe('Cô Tư')
        ->and($walkin->timeLabel())->toBeNull()->and($walkin->items)->toBe([]);

    $this->getJson(route('tasks.customers', ['q' => '4567']))->assertOk()->assertJsonPath('0.address', '12 Lê Lợi, Huế');
    expect(tkAssign($this->manager, [$this->an], ['customer_id' => $this->customer->id])->customer_id)->toBe($this->customer->id);
});

it('kiểm tra dữ liệu giao việc: thiếu người, người không có quyền nhận, ngày đã qua, số điện thoại sai', function () {
    $outsider = tkUser(null, 'Khách vãng lai');
    $post = fn (array $over) => $this->actingAs($this->cashier)->postJson(route('tasks.store'), $over + tkData([$this->an]));

    $post(['staff' => []])->assertJsonValidationErrors(['staff' => 'Chọn ít nhất một nhân viên.']);
    $post(['staff' => [$outsider->id]])->assertJsonValidationErrors(['staff' => 'Có người chưa được cấp quyền nhận việc']);
    $post(['date' => '2026-12-27'])->assertJsonValidationErrors(['date' => 'Ngày làm không được ở quá khứ.']);
    $post(['customer_phone' => '0912'])->assertJsonValidationErrors(['customer_phone' => 'Số điện thoại chưa đúng']);
    $post(['title' => ''])->assertJsonValidationErrors(['title' => 'Vui lòng nhập việc cần làm.']);
    $post(['sale_id' => 999])->assertJsonValidationErrors(['sale_id' => 'Hóa đơn không còn']);
    expect(Task::count())->toBe(0);
});

it('bấm đúp nút Giao việc chỉ tạo một việc, báo một lần', function () {
    $one = tkAssign($this->cashier, [$this->an], ['idempotency_key' => 'khoa-1']);
    $two = tkAssign($this->cashier, [$this->an], ['idempotency_key' => 'khoa-1']);

    expect($two->id)->toBe($one->id)->and(Task::count())->toBe(1)->and(tkTitles($this->an))->toHaveCount(1);
});

it('tự giao cho mình thì coi như đã nhận; danh sách người chỉ gồm người có quyền làm việc', function () {
    $task = tkAssign($this->cashier, [$this->cashier]);
    expect($task->status)->toBe(Task::ACCEPTED)->and(tkTitles($this->cashier))->toBe([])->and(TaskCounter::waiting($this->cashier))->toBe(0);
});

it('nhận việc: việc thành đã nhận, người giao được báo; bấm hai lần không ghi trùng', function () {
    $task = tkAssign($this->cashier, [$this->an, $this->binh]);

    tkPost($this->an, 'accept', $task)->assertRedirect(route('tasks.show', $task))->assertSessionHas('success', 'Đã nhận việc.');
    tkPost($this->an, 'accept', $task)->assertSessionHas('success');

    expect($task->fresh()->status)->toBe(Task::ACCEPTED)
        ->and(tkStatus($task, $this->binh))->toBe('pending')
        ->and($task->events()->where('type', 'accepted')->count())->toBe(1)
        ->and(tkTitles($this->cashier))->toBe(['An đã nhận việc: Lắp đặt, Cô Tư (14:00 28/12)'])
        ->and(TaskCounter::waiting($this->an))->toBe(0)->and(TaskCounter::waiting($this->binh))->toBe(1);
});

it('từ chối và trả lại việc: bắt buộc lý do; mọi người đều từ chối thì phải chọn người khác', function () {
    $task = tkAssign($this->cashier, [$this->an, $this->binh]);

    tkPost($this->an, 'decline', $task, ['reason' => ''])->assertSessionHasErrors(['reason' => 'Vui lòng nhập lý do.']);
    tkPost($this->an, 'decline', $task, ['reason' => 'Bận việc khác'])->assertSessionHas('success');
    expect($task->fresh()->status)->toBe(Task::PENDING)->and(tkStatus($task, $this->an))->toBe('declined');

    // Nhận rồi trả lại: ghi là "Trả lại việc"
    tkPost($this->binh, 'accept', $task);
    tkPost($this->binh, 'decline', $task, ['reason' => 'Xe hỏng']);
    $task->refresh();
    expect($task->status)->toBe(Task::DECLINED)
        ->and($task->events()->pluck('type')->all())->toBe(['created', 'declined', 'accepted', 'returned'])
        ->and(tkTitles($this->cashier))->toBe([
            'An từ chối: Lắp đặt, Cô Tư (14:00 28/12)',
            'Bình đã nhận việc: Lắp đặt, Cô Tư (14:00 28/12)',
            'Cần chọn người khác: Lắp đặt, Cô Tư (14:00 28/12)',
        ]);
    $this->actingAs($this->cashier)->get(route('tasks.show', $task))
        ->assertInertia(fn (Assert $p) => $p->where('task.status_label', 'Cần chọn người khác')->where('task.staff.1.label', 'Trả lại việc')->where('task.staff.1.reason', 'Xe hỏng'));

    // Đổi ý: vẫn nhận lại được khi việc còn mở
    tkPost($this->an, 'accept', $task);
    expect($task->fresh()->status)->toBe(Task::ACCEPTED)->and(TaskStaff::where('user_id', $this->an->id)->value('reason'))->toBeNull();
});

it('hoàn thành: một người đã nhận bấm là xong cả nhóm, chọn lại ai thật sự đã làm, kèm ghi chú và ảnh', function () {
    $task = tkAssign($this->cashier, [$this->an, $this->binh]);

    // Chưa nhận thì chưa bấm Hoàn thành được
    tkPost($this->an, 'complete', $task, ['worked' => [$this->an->id]])->assertSessionHasErrors(['worked' => 'Hãy bấm Nhận việc trước khi bấm Hoàn thành.']);
    tkPost($this->an, 'accept', $task);
    tkPost($this->an, 'complete', $task, ['worked' => []])->assertSessionHasErrors(['worked' => 'Chọn ít nhất một người đã làm.']);
    tkPost($this->an, 'complete', $task, ['worked' => [$this->cashier->id]])->assertSessionHasErrors('worked');

    tkPost($this->an, 'complete', $task, [
        'worked' => [$this->an->id, $this->binh->id], 'note' => 'Đã test nước',
        'photos' => [UploadedFile::fake()->image('a.jpg', 300, 200), UploadedFile::fake()->image('b.png', 300, 200)],
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    $task->refresh();
    expect($task->status)->toBe(Task::DONE)->and($task->completed_by)->toBe($this->an->id)->and($task->result_note)->toBe('Đã test nước')
        ->and($task->staff()->pluck('worked', 'user_name')->all())->toBe(['An' => true, 'Bình' => true])
        ->and($task->photos()->count())->toBe(2)->and(PrivateUpload::all())->toHaveCount(2)
        ->and(tkTitles($this->cashier)[1])->toBe('Đã xong: Lắp đặt, Cô Tư (14:00 28/12)')
        ->and(AppNotification::latest('id')->value('body'))->toBe('Người làm: An, Bình · Đã test nước');

    // Người khác bấm trên trang cũ: báo rõ, không ghi đè
    tkPost($this->binh, 'accept', $task)->assertSessionHas('error', 'Việc này đã được bấm hoàn thành rồi.');
    tkPost($this->an, 'complete', $task, ['worked' => [$this->an->id]])->assertSessionHasErrors(['worked' => 'Việc này đã được bấm hoàn thành rồi.']);
    tkPost($this->cashier, 'cancel', $task, ['reason' => 'Nhầm'])->assertSessionHasErrors(['reason' => 'Việc này đã được bấm hoàn thành rồi.']);
    expect($task->events()->where('type', 'completed')->count())->toBe(1);
});

it('người giao bấm hoàn thành thay được; chỉ người được chọn là đã làm', function () {
    $task = tkAssign($this->cashier, [$this->an, $this->binh]);
    tkPost($this->binh, 'accept', $task);
    tkPost($this->cashier, 'complete', $task, ['worked' => [$this->binh->id]])->assertSessionHasNoErrors();

    expect($task->fresh()->status)->toBe(Task::DONE)
        ->and($task->staff()->pluck('worked', 'user_name')->all())->toBe(['An' => false, 'Bình' => true])
        ->and(tkTitles($this->cashier, TaskNotices::ASSIGNER))->toHaveCount(1); // tự bấm thì không tự báo mình
});

it('ảnh: chỉ người xem được việc mới mở được, tối đa 5 ảnh, mở lại việc thì bỏ được ảnh cũ', function () {
    $task = tkAssign($this->cashier, [$this->an]);
    tkPost($this->an, 'accept', $task);
    $six = array_map(fn ($i) => UploadedFile::fake()->image("{$i}.jpg"), range(1, 6));
    tkPost($this->an, 'complete', $task, ['worked' => [$this->an->id], 'photos' => $six])->assertSessionHasErrors(['photos' => 'Tối đa 5 ảnh cho một việc.']);
    tkPost($this->an, 'complete', $task, ['worked' => [$this->an->id], 'photos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('photos.0');
    expect(PrivateUpload::all())->toBe([]);

    tkPost($this->an, 'complete', $task, ['worked' => [$this->an->id], 'photos' => array_slice($six, 0, 4)])->assertSessionHasNoErrors();
    $photo = $task->photos()->first();
    $url = route('tasks.photo', [$task, $photo]);
    $this->actingAs($this->an)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($this->manager)->get($url)->assertOk();
    $this->actingAs($this->binh)->get($url)->assertForbidden();
    $other = tkAssign($this->cashier, [$this->binh]);
    $this->actingAs($this->binh)->get(route('tasks.photo', [$other, $photo]))->assertNotFound(); // ảnh của việc khác

    tkPost($this->cashier, 'reopen', $task)->assertSessionHas('success');
    expect($task->photos()->count())->toBe(4)->and($task->fresh()->status)->toBe(Task::ACCEPTED);
    tkPost($this->an, 'complete', $task, ['worked' => [$this->an->id], 'photos' => array_slice($six, 4)])->assertSessionHasErrors('photos'); // 4 + 2
    tkPost($this->an, 'complete', $task, ['worked' => [$this->an->id], 'keep_all' => 0, 'keep_photos' => [$photo->id], 'photos' => array_slice($six, 4)])->assertSessionHasNoErrors();
    expect($task->photos()->count())->toBe(3)->and(PrivateUpload::all())->toHaveCount(3);
});

it('sửa việc: đổi giờ, thêm bớt người; người đã nhận giữ nguyên; báo đúng người', function () {
    $chi = tkUser('warehouse', 'Chi');
    $task = tkAssign($this->cashier, [$this->an, $this->binh]);
    tkPost($this->an, 'accept', $task);
    AppNotification::query()->delete();

    $this->actingAs($this->cashier)->putJson(route('tasks.update', $task), tkData([$this->an, $chi], ['time' => '16:30', 'address' => '9 Trần Phú', 'revision' => 1]))->assertOk();

    $task->refresh();
    expect($task->status)->toBe(Task::ACCEPTED)->and($task->timeLabel())->toBe('16:30')->and($task->revision)->toBe(2)
        ->and(tkStatus($task, $this->an))->toBe('accepted')->and(tkStatus($task, $chi))->toBe('pending')->and(tkStatus($task, $this->binh))->toBeNull()
        ->and(tkTitles($this->an))->toBe(['Đổi lịch: Lắp đặt, Cô Tư (16:30 28/12)'])
        ->and(tkTitles($chi))->toBe(['Việc mới: Lắp đặt, Cô Tư (16:30 28/12)'])
        ->and(tkTitles($this->binh))->toBe(['Bạn không còn làm: Lắp đặt, Cô Tư (16:30 28/12)'])
        ->and(tkTitles($this->cashier))->toBe([]);

    $change = $task->events()->where('type', 'updated')->sole()->changes;
    expect(collect($change)->pluck('to', 'label')->all())->toBe(['Ngày giờ' => '16:30 28/12/2026', 'Địa chỉ' => '9 Trần Phú', 'Thêm người' => 'Chi', 'Bỏ người' => null]);

    // Form mở từ bản cũ (chưa thấy lần sửa vừa rồi) thì không lưu đè
    $this->putJson(route('tasks.update', $task), tkData([$this->an], ['revision' => 1]))->assertJsonValidationErrors(['title' => 'Việc này vừa được người khác sửa']);
    // Không đổi gì thì không ghi lịch sử, không báo
    AppNotification::query()->delete();
    $this->putJson(route('tasks.update', $task), tkData([$this->an, $chi], ['time' => '16:30', 'address' => '9 Trần Phú', 'revision' => 2]))->assertOk();
    expect($task->events()->where('type', 'updated')->count())->toBe(1)->and(AppNotification::count())->toBe(0);
});

it('người đã từ chối: không chọn lại thì vẫn lưu lý do; chọn lại thì được hỏi lại', function () {
    $task = tkAssign($this->cashier, [$this->an]);
    tkPost($this->an, 'decline', $task, ['reason' => 'Bận']);
    $this->actingAs($this->cashier)->putJson(route('tasks.update', $task), tkData([$this->binh], ['revision' => 1]))->assertOk();
    expect($task->fresh()->status)->toBe(Task::PENDING)->and(tkStatus($task, $this->an))->toBe('declined')->and(tkStatus($task, $this->binh))->toBe('pending');

    $this->putJson(route('tasks.update', $task), tkData([$this->an, $this->binh], ['revision' => 2]))->assertOk();
    expect(tkStatus($task, $this->an))->toBe('pending')->and(tkTitles($this->an))->toHaveCount(2);
});

it('sửa hàng cần làm: chọn lại trong hàng của hóa đơn', function () {
    $sale = tkSale();
    $task = tkAssign($this->cashier, [$this->an], ['sale_id' => $sale->id]);
    expect($task->items)->toHaveCount(2);
    $second = $task->items[1]['line_id'];

    $this->putJson(route('tasks.update', $task), tkData([$this->an], ['revision' => 1, 'line_ids' => [$second]]))->assertOk();
    expect(array_column($task->fresh()->items, 'name'))->toBe(['Lõi lọc số 1']);
    $this->putJson(route('tasks.update', $task), tkData([$this->an], ['revision' => 2, 'line_ids' => array_column($sale->lines->toArray(), 'id')]))->assertOk();
    expect($task->fresh()->items)->toHaveCount(2);
});

it('hủy việc cần lý do, báo người làm; mở lại thì về trạng thái cũ và báo lại', function () {
    $task = tkAssign($this->cashier, [$this->an]);
    tkPost($this->an, 'accept', $task);
    tkPost($this->cashier, 'cancel', $task, [])->assertSessionHasErrors(['reason' => 'Vui lòng nhập lý do hủy.']);
    tkPost($this->cashier, 'cancel', $task, ['reason' => 'Khách hoãn'])->assertSessionHas('success');
    expect($task->fresh()->status)->toBe(Task::CANCELLED)->and(tkTitles($this->an)[1])->toBe('Hủy việc: Lắp đặt, Cô Tư (14:00 28/12)');
    tkPost($this->an, 'decline', $task, ['reason' => 'x'])->assertSessionHasErrors(['reason' => 'Việc này đã bị hủy.']);

    tkPost($this->cashier, 'reopen', $task)->assertSessionHas('success');
    expect($task->fresh()->status)->toBe(Task::ACCEPTED)->and($task->fresh()->cancel_reason)->toBeNull()
        ->and(tkTitles($this->an)[2])->toBe('Mở lại việc: Lắp đặt, Cô Tư (14:00 28/12)');
    tkPost($this->cashier, 'reopen', $task)->assertSessionHas('error', 'Việc này đang mở.');
});

it('danh sách: việc đã từ chối không còn trong danh sách của mình; lọc theo nhân viên chỉ tính việc họ thật sự đã làm', function () {
    $done = tkAssign($this->cashier, [$this->an, $this->binh]);
    $refused = tkAssign($this->cashier, [$this->an, $this->binh], ['title' => 'Bảo hành']);
    tkPost($this->an, 'decline', $refused, ['reason' => 'Bận']);
    tkPost($this->an, 'accept', $done);
    tkPost($this->an, 'complete', $done, ['worked' => [$this->an->id]]); // Bình không tham gia
    $page = fn (User $u, array $q = []) => $this->actingAs($u)->get(route('tasks.index', $q))->assertOk()->viewData('page')['props'];
    $ids = fn (array $props) => collect($props['tasks']['data'])->pluck('id')->all();

    expect($page($this->an)['counts'])->toBe(['open' => 0, 'waiting' => 0, 'done' => 1, 'cancelled' => 0])
        ->and($page($this->binh)['counts'])->toBe(['open' => 1, 'waiting' => 1, 'done' => 0, 'cancelled' => 0]);
    $this->actingAs($this->an)->get(route('tasks.show', $refused))->assertOk(); // vẫn mở được từ thông báo, nhật ký

    expect($ids($page($this->manager, ['state' => 'done', 'staff' => $this->an->id])))->toBe([$done->id])
        ->and($ids($page($this->manager, ['state' => 'done', 'staff' => $this->binh->id])))->toBe([])
        ->and($ids($page($this->manager, ['staff' => $this->an->id])))->toBe([])
        ->and($ids($page($this->manager, ['staff' => $this->binh->id])))->toBe([$refused->id])
        ->and($ids($page($this->cashier, ['scope' => 'assigned'])))->toBe([$refused->id])
        ->and($ids($page($this->manager, ['scope' => 'mine'])))->toBe([])
        ->and($ids($page($this->manager, ['q' => 'bảo hành'])))->toBe([$refused->id]);
});

it('quyền: nhân viên chỉ thấy việc của mình, thu ngân chỉ thấy việc mình giao hoặc được giao, quản lý thấy hết', function () {
    $sale = tkSale();
    $mine = tkAssign($this->cashier, [$this->an], ['sale_id' => $sale->id]);
    $other = tkAssign($this->manager, [$this->binh], ['sale_id' => $sale->id]);
    $list = fn (User $u) => collect($this->actingAs($u)->get(route('tasks.index'))->assertOk()->viewData('page')['props']['tasks']['data'])->pluck('id')->all();

    expect($list($this->an))->toBe([$mine->id])
        ->and($list($this->binh))->toBe([$other->id])
        ->and($list($this->cashier))->toBe([$mine->id])
        ->and($list($this->manager))->toEqualCanonicalizing([$mine->id, $other->id]);

    // Mở thẳng việc của người khác: không thấy gì, kể cả JSON theo hóa đơn
    $this->actingAs($this->binh)->get(route('tasks.show', $mine))->assertRedirect(route('tasks.index'))->assertSessionHas('error');
    $this->actingAs($this->cashier)->getJson(route('tasks.for_sale', $sale))->assertOk()->assertJsonCount(1, 'tasks')->assertJsonPath('tasks.0.id', $mine->id)->assertJsonPath('others', 1);
    $this->actingAs($this->an)->getJson(route('tasks.for_sale', $sale))->assertForbidden(); // kho không xem hóa đơn

    // Người làm không giao, sửa, hủy, mở lại được
    $this->actingAs($this->an)->postJson(route('tasks.store'), tkData([$this->an]))->assertForbidden();
    $this->getJson(route('tasks.form'))->assertForbidden();
    $this->getJson(route('tasks.customers', ['q' => 'a']))->assertForbidden();
    $this->putJson(route('tasks.update', $mine), tkData([$this->an], ['revision' => 1]))->assertForbidden();
    tkPost($this->an, 'cancel', $mine, ['reason' => 'x'])->assertForbidden();
    tkPost($this->an, 'reopen', $mine)->assertForbidden();

    // Không được giao thì không nhận, không bấm hoàn thành hộ được
    tkPost($this->binh, 'accept', $mine)->assertRedirect(route('tasks.index'))->assertSessionHas('error', 'Việc này không còn giao cho bạn.');
    tkPost($this->binh, 'complete', $mine, ['worked' => [$this->an->id]])->assertSessionHas('error');
    // Thu ngân không sửa, hủy, bấm xong việc người khác giao; quản lý thì được
    $this->actingAs($this->cashier)->putJson(route('tasks.update', $other), tkData([$this->an], ['revision' => 1]))->assertForbidden();
    $this->getJson(route('tasks.form', ['task' => $other->id]))->assertForbidden();
    tkPost($this->cashier, 'cancel', $other, ['reason' => 'x'])->assertSessionHas('error');
    tkPost($this->cashier, 'complete', $other, ['worked' => [$this->binh->id]])->assertSessionHas('error');
    expect($mine->fresh()->status)->toBe(Task::PENDING)->and($other->fresh()->status)->toBe(Task::PENDING);
    tkPost($this->manager, 'cancel', $mine, ['reason' => 'Khách đổi ý'])->assertSessionHas('success');
    expect(collect(tkTitles($this->cashier))->last())->toBe('Hủy việc: Lắp đặt, Cô Tư (14:00 28/12)'); // người giao cũng được báo

    // Không có quyền nào thì không vào được
    $this->actingAs(tkUser(null, 'Lạ'))->get(route('tasks.index'))->assertForbidden();
    $this->get(route('task_journal.index'))->assertForbidden();
});

it('chỉ có quyền xem thì xem được hết nhưng không bấm được gì', function () {
    $task = tkAssign($this->cashier, [$this->an]);
    $viewer = tkUser(null, 'Kế toán');
    $viewer->givePermissionTo('tasks.view');

    $this->actingAs($viewer)->get(route('tasks.show', $task))->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('task.can', ['accept' => false, 'decline' => false, 'give_back' => false, 'complete' => false, 'edit' => false, 'cancel' => false, 'reopen' => false])
        ->where('task.sale_id', null));
    tkPost($viewer, 'complete', $task, ['worked' => [$this->an->id]])->assertSessionHas('error');
    expect($task->fresh()->status)->toBe(Task::PENDING);
});

it('nhắc trước giờ làm 60 phút, một lần; đổi giờ thì nhắc lại theo giờ mới', function () {
    $task = tkAssign($this->cashier, [$this->an, $this->binh], ['time' => '10:00']);
    tkAssign($this->cashier, [$this->an], ['time' => null]); // chưa hẹn giờ thì không nhắc
    tkPost($this->binh, 'decline', $task, ['reason' => 'Bận']);

    TaskNotices::run(now()->setTime(8, 59));
    expect(tkTitles($this->an, TaskNotices::REMINDER))->toBe([]);
    TaskNotices::run(now()->setTime(9, 5));
    TaskNotices::run(now()->setTime(9, 10));
    expect(tkTitles($this->an, TaskNotices::REMINDER))->toBe(['Sắp đến giờ làm lúc 10:00: Lắp đặt, Cô Tư'])
        ->and(tkTitles($this->binh, TaskNotices::REMINDER))->toBe([]); // đã từ chối

    $this->actingAs($this->cashier)->putJson(route('tasks.update', $task), tkData([$this->an], ['time' => '15:00', 'revision' => 1]))->assertOk();
    TaskNotices::run(now()->setTime(14, 30));
    expect(tkTitles($this->an, TaskNotices::REMINDER))->toHaveCount(2);
});

it('giao 30 phút chưa ai nhận thì báo người giao, một lần; có người nhận thì thôi', function () {
    tkAssign($this->cashier, [$this->an]);
    $taken = tkAssign($this->cashier, [$this->an, $this->binh], ['title' => 'Giao hàng']);
    tkPost($this->binh, 'accept', $taken);

    TaskNotices::run(now()->addMinutes(29));
    expect(tkTitles($this->cashier, TaskNotices::UNACCEPTED))->toBe([]);
    TaskNotices::run(now()->addMinutes(31));
    TaskNotices::run(now()->addMinutes(45));
    expect(tkTitles($this->cashier, TaskNotices::UNACCEPTED))->toBe(['Chưa ai nhận việc: Lắp đặt, Cô Tư (14:00 28/12)'])
        ->and(tkTitles($this->an, TaskNotices::UNACCEPTED))->toBe([]);
});

it('tắt Giao việc: ẩn menu, chặn đường dẫn và quyền, không gửi tin, không chạy việc theo giờ; dữ liệu còn nguyên', function () {
    $task = tkAssign($this->cashier, [$this->an]);
    $menu = fn (User $u) => collect(app(ModuleRegistry::class)->navigation($u))->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->all();
    expect(Features::inUse('tasks'))->toBe(['công việc chưa xong' => 1])
        ->and($menu($this->an))->toContain('Công việc', 'Nhật ký công việc');
    AppNotification::query()->delete();

    Features::save('spa');
    expect($menu($this->manager))->not->toContain('Công việc')->not->toContain('Nhật ký công việc')
        ->and($this->manager->can('tasks.assign'))->toBeFalse()->and($this->manager->can('tasks.access'))->toBeFalse()
        ->and(in_array([TaskNotices::class, 'run'], app(ModuleRegistry::class)->schedules(), true))->toBeFalse();
    $this->actingAs($this->manager)->get(route('tasks.index'))->assertRedirect(route('dashboard'));
    $this->get(route('task_journal.index'))->assertRedirect(route('dashboard'));
    $this->postJson(route('tasks.store'), tkData([$this->an]))->assertNotFound();
    TaskNotices::run(now()->addHour());
    expect(AppNotification::count())->toBe(0)->and(Task::count())->toBe(1);

    Features::save('retail');
    $this->get(route('tasks.show', $task))->assertOk();
});

it('xóa dữ liệu: xóa Công việc thì xóa cả ảnh; xóa Khách hàng, Bán hàng thì việc còn, chỉ gỡ liên kết', function () {
    $public = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pos-task-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($public);
    app()->usePublicPath($public);
    $sale = tkSale();
    $task = tkAssign($this->cashier, [$this->an], ['sale_id' => $sale->id, 'customer_name' => 'Nguyễn Văn Khách']);
    tkPost($this->an, 'accept', $task);
    tkPost($this->an, 'complete', $task, ['worked' => [$this->an->id], 'photos' => [UploadedFile::fake()->image('a.jpg')]]);
    $photo = $task->photos()->value('path');

    // Bản sao lưu kèm ảnh thì có ảnh của việc (mặc định không kèm, xem TaskPhotoCleanTest)
    $zip = new ZipArchive;
    $zip->open(Backup::path(Backup::create(stores: ['tasks'])));
    expect($zip->getFromName($photo))->toBe(file_get_contents(PrivateUpload::path($photo)));
    $zip->close();

    $wiper = app(DataWiper::class);
    $wiper->wipe(['sales', 'customers'], $this->manager, 'x.zip');
    $task->refresh();
    expect($task->sale_id)->toBeNull()->and($task->customer_id)->toBeNull()
        ->and($task->sale_code)->toBe($sale->code)->and($task->customer_name)->toBe('Nguyễn Văn Khách');
    $this->actingAs($this->manager)->get(route('tasks.show', $task))->assertOk();

    $wiper->wipe(['tasks'], $this->manager, 'x.zip');
    expect(Task::count())->toBe(0)->and(DB::table('task_staff')->count() + DB::table('task_events')->count() + DB::table('task_photos')->count())->toBe(0)
        ->and(PrivateUpload::all())->toBe([]);
    File::deleteDirectory($public);
});

it('xóa tài khoản nhân viên: việc và tên người làm vẫn còn', function () {
    $task = tkAssign($this->cashier, [$this->an]);
    tkPost($this->an, 'accept', $task);
    tkPost($this->an, 'complete', $task, ['worked' => [$this->an->id]]);
    $this->an->delete();
    $this->cashier->delete();

    $this->actingAs($this->manager)->get(route('tasks.show', $task))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('task.staff.0.name', 'An')->where('task.events.0.by', 'An'));
    $this->get(route('task_journal.index'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('people.0.name', 'An')->where('people.0.id', null)->where('people.0.done', 1));
});
