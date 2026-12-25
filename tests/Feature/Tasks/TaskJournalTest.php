<?php

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Core\Support\Features;
use App\Modules\Customers\Models\Customer;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleReturnService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskJournal;
use App\Modules\Tasks\Services\TaskService;
use App\Modules\Tasks\Support\JournalAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-28 08:00:00');
    Storage::fake('local');
    $this->artisan('pos:sync');
    Features::save('retail');
    foreach (['manager' => 'Hà', 'cashier' => 'Ánh', 'an' => 'An', 'binh' => 'Bình'] as $key => $name) {
        $this->{$key} = User::factory()->create(['name' => $name]);
        $this->{$key}->assignRole(in_array($key, ['manager', 'cashier'], true) ? $key : 'technician');
    }
    $this->tasks = app(TaskService::class);
});

function tjTask(User $by, array $staff, array $over = []): Task
{
    return test()->tasks->create($over + ['title' => 'Lắp đặt', 'staff' => array_map(fn (User $u) => $u->id, $staff), 'date' => now()->toDateString(), 'customer_name' => 'Cô Tư', 'address' => '5 Hùng Vương'], $by);
}

/** Hóa đơn bán đúng số mặt hàng này, mỗi mặt hàng 1 cái (riêng món đầu 2 cái). */
function tjSale(User $seller, int $items = 1, ?Customer $customer = null): Sale
{
    static $n = 0;
    $lines = [];
    foreach (range(1, $items) as $i) {
        $p = Product::create(['code' => 'NK'.++$n, 'name' => "Hàng {$i}", 'unit_id' => Unit::where('is_default', true)->value('id'), 'track_stock' => false, 'cost_price' => 1000,
            'category_id' => Category::firstOrCreate(['name' => 'Tạp hóa'], ['is_active' => true])->id]);
        ProductPrice::create(['product_id' => $p->id, 'price_list_id' => PriceList::where('is_default', true)->value('id'), 'price' => 10000, 'min_qty' => null]);
        $lines[] = ['type' => 'product', 'id' => $p->id, 'qty' => $i === 1 ? 2 : 1];
    }

    return app(SaleService::class)->checkout([
        'customer_id' => $customer?->id, 'sold_by' => $seller->id, 'lines' => $lines, 'payments' => [['method' => 'cash', 'amount' => 1000000]],
    ], test()->cashier->id);
}

/** Danh sách nhân viên có gì đó trong kỳ. @return array<string, array{int, int, int, int}> [tên => [xong, đang làm, hủy, trong đó hóa đơn]] */
function tjPeople(User $viewer, array $query = []): array
{
    $people = test()->actingAs($viewer)->get(route('task_journal.index', $query))->assertOk()->viewData('page')['props']['people'];

    return collect($people)->mapWithKeys(fn ($p) => [$p['name'] => [$p['done'], $p['doing'], $p['cancelled'], $p['sales']]])
        ->filter(fn ($n) => array_sum($n) > 0)->sortKeys()->all();
}

/** Trang riêng của một người. */
function tjPage(User $viewer, User|string $of, array $query = []): array
{
    $key = $of instanceof User ? $of->id : $of;

    return test()->actingAs($viewer)->get(route('task_journal.show', ['person' => $key] + $query))->assertOk()->viewData('page')['props']['journal'];
}

/** @return list<string> các mốc trong một ngày: "accepted 08:10" */
function tjMarks(array $journal, string $date): array
{
    return collect(collect($journal['days'])->firstWhere('date', $date)['entries'] ?? [])
        ->flatMap(fn ($e) => array_map(fn ($m) => trim($m['type'].' '.$m['time']), $e['marks']))->all();
}

it('tự ghi giờ giao, nhận, xong theo từng ngày; đếm xong, đang làm, hủy của từng người', function () {
    $two = tjTask($this->cashier, [$this->an, $this->binh]);
    $this->travelTo('2026-12-28 08:10:00');
    $this->tasks->accept($two->id, $this->an);
    $this->tasks->accept($two->id, $this->binh);
    $later = tjTask($this->cashier, [$this->an], ['title' => 'Bảo hành', 'date' => '2026-12-29', 'time' => '09:00']);
    $this->travelTo('2026-12-28 11:00:00');
    $this->tasks->complete($two->id, [$this->an->id], null, [], null, $this->an); // Bình không làm
    $gone = tjTask($this->cashier, [$this->binh], ['title' => 'Giao hàng']);
    $this->tasks->cancel($gone->id, 'Khách hoãn', $this->cashier);

    expect(tjPeople($this->manager))->toBe(['An' => [1, 1, 0, 0], 'Bình' => [0, 0, 1, 0]])
        ->and(tjMarks(tjPage($this->manager, $this->an), '2026-12-28'))->toBe(['assigned 08:00', 'accepted 08:10', 'done 11:00', 'assigned 08:10'])
        ->and(tjMarks(tjPage($this->manager, $this->binh), '2026-12-28'))->toBe(['assigned 08:00', 'accepted 08:10', 'skipped 11:00', 'assigned 11:00', 'cancelled 11:00']);

    // Hôm sau: việc hẹn hôm nay hiện dù chưa bấm gì; xong thì ghi vào đúng ngày xong
    $this->travelTo('2026-12-29 08:00:00');
    expect(tjPeople($this->manager))->toBe(['An' => [0, 1, 0, 0]])->and(tjMarks(tjPage($this->manager, $this->an), '2026-12-29'))->toBe(['planned 09:00']);
    $this->tasks->accept($later->id, $this->an);
    $this->travelTo('2026-12-29 10:00:00');
    $this->tasks->complete($later->id, [$this->an->id], 'Thay lõi', [], null, $this->an);

    $week = tjPage($this->manager, $this->an, ['period' => '7d']);
    expect(array_column($week['days'], 'date'))->toBe(['2026-12-29', '2026-12-28'])
        ->and([$week['person']['name'], $week['person']['done'], $week['person']['doing'], $week['person']['cancelled']])->toBe(['An', 2, 0, 0])
        ->and(tjPeople($this->manager, ['period' => '7d']))->toBe(['An' => [2, 0, 0, 0], 'Bình' => [0, 0, 1, 0]])
        ->and(tjPeople($this->manager, ['period' => 'yesterday']))->toBe(['An' => [1, 0, 0, 0], 'Bình' => [0, 0, 1, 0]]);
});

it('việc từ chối không tính là đang làm; người chưa có việc vẫn có trong danh sách, đứng sau', function () {
    $task = tjTask($this->cashier, [$this->binh, $this->cashier]);
    $this->tasks->decline($task->id, 'Bận', $this->binh);

    $people = $this->actingAs($this->manager)->get(route('task_journal.index'))->assertOk()->viewData('page')['props']['people'];
    expect($people[0]['name'])->toBe('Ánh')->and($people[0]['doing'])->toBe(1)
        ->and(array_column($people, 'name'))->toContain('An', 'Bình')
        ->and(array_column($people, 'doing', 'name')['Bình'])->toBe(0)
        ->and(tjMarks(tjPage($this->manager, $this->binh), '2026-12-28'))->toBe(['assigned 08:00', 'declined 08:00']);
});

it('mặc định: nhân viên và thu ngân vào thẳng nhật ký của mình, mở của người khác bị chặn', function () {
    $task = tjTask($this->cashier, [$this->an, $this->binh]);

    foreach ([$this->an, $this->cashier] as $user) {
        $this->actingAs($user)->get(route('task_journal.index', ['period' => '7d']))->assertRedirect(route('task_journal.show', ['person' => $user->id, 'period' => '7d']));
        $this->get(route('task_journal.show', $user->id))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Tasks/JournalPerson')->where('mine', true)->where('canList', false)->where('journal.person.name', $user->name));
        $this->get(route('task_journal.show', $this->binh->id))->assertForbidden();
        $this->getJson(route('task_journal.sales', ['person' => $this->binh->id, 'date' => '2026-12-28']))->assertForbidden();
        $this->get(route('task_journal.show', TaskJournal::NO_SELLER))->assertForbidden();
        $this->put(route('task_journal.share'), ['shared' => true])->assertForbidden();
    }
    // Thu ngân đã giao việc cho người khác: nhật ký của thu ngân không có việc đó, theo dõi ở trang Giao việc
    expect(tjPage($this->cashier, $this->cashier)['days'])->toBe([]);
    $this->actingAs($this->cashier)->get(route('tasks.show', $task))->assertOk();
    expect(JournalAccess::shared())->toBeFalse();
});

it('quản lý bật xem của nhau: nhân viên thấy mọi người nhưng không mở được việc người khác, không thấy địa chỉ khách', function () {
    $task = tjTask($this->manager, [$this->binh]);
    $both = tjTask($this->manager, [$this->an, $this->binh], ['title' => 'Bảo hành']);
    $this->actingAs($this->manager)->get(route('task_journal.index'))->assertInertia(fn (Assert $p) => $p->where('canShare', true)->where('shared', false));
    $this->put(route('task_journal.share'), ['shared' => true])->assertSessionHasNoErrors()->assertRedirect();
    $this->put(route('task_journal.share'), ['shared' => 'x'])->assertSessionHasErrors('shared');

    $this->actingAs($this->an)->get(route('task_journal.index'))->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Tasks/Journal')->where('canShare', false)->where('shared', true));
    expect(tjPeople($this->an))->toBe(['An' => [0, 1, 0, 0], 'Bình' => [0, 2, 0, 0]]);

    $entries = collect(tjPage($this->an, $this->binh)['days'][0]['entries'])->keyBy('id');
    expect($entries[$task->id]['open'])->toBeFalse()->and($entries[$task->id]['address'])->toBeNull()
        ->and($entries[$task->id])->not->toHaveKeys(['customer_phone', 'note'])
        ->and($entries[$both->id]['open'])->toBeTrue()->and($entries[$both->id]['address'])->toBe('5 Hùng Vương'); // việc chung thì mở được
    $this->get(route('tasks.show', $task))->assertRedirect(route('tasks.index'))->assertSessionHas('error'); // chi tiết việc không nới
    $this->put(route('task_journal.share'), ['shared' => false])->assertForbidden();

    $none = User::factory()->create(); // không có quyền nào của Giao việc
    $this->actingAs($none)->get(route('task_journal.index'))->assertForbidden();

    $this->actingAs($this->manager)->put(route('task_journal.share'), ['shared' => false]);
    $this->actingAs($this->an)->get(route('task_journal.show', $this->binh->id))->assertForbidden();
});

it('hóa đơn không giao cho ai là việc đã xong của người bán; đã giao thì chỉ tính cho người làm; việc hủy thì về lại người bán', function () {
    $customer = Customer::create(['code' => 'KH-NK', 'name' => 'Chị Lan', 'phone' => '0901234567', 'address' => '12 Lê Lợi']);
    $own = tjSale($this->cashier, 5, $customer);
    $given = tjSale($this->cashier);
    $task = tjTask($this->cashier, [$this->an], ['sale_id' => $given->id]);

    expect(tjPeople($this->manager))->toBe(['An' => [0, 1, 0, 0], 'Ánh' => [1, 0, 0, 1]]);
    $day = tjPage($this->manager, $this->cashier)['days'][0];
    expect($day['entries'])->toBe([])->and($day['sales'])->toBe(['count' => 1, 'rows' => [[
        'id' => $own->id, 'code' => $own->code, 'date' => '2026-12-28', 'time' => '08:00', 'customer_name' => 'Chị Lan',
        'items' => 'Hàng 1 × 2, Hàng 2, Hàng 3 và 2 mặt hàng khác', // không có số tiền
    ]]]);
    expect(Task::count())->toBe(1); // hóa đơn không sinh dòng nào trong bảng việc

    $this->tasks->cancel($task->id, 'Khách tự lắp', $this->cashier);
    expect(tjPeople($this->manager))->toBe(['An' => [0, 0, 1, 0], 'Ánh' => [2, 0, 0, 2]]);

    // Hai việc cho một hóa đơn, còn một việc hiệu lực là đủ để không tính cho người bán
    tjTask($this->cashier, [$this->binh], ['sale_id' => $given->id]);
    expect(tjPeople($this->manager)['Ánh'])->toBe([1, 0, 0, 1]);
});

it('hóa đơn trả hết hàng coi như hủy, trả một phần vẫn tính và chỉ ghi hàng còn lại', function () {
    $full = tjSale($this->cashier);
    $part = tjSale($this->cashier, 2);
    $return = fn (Sale $s, float $qty) => app(SaleReturnService::class)->create($s, [['line_id' => $s->lines->first()->id, 'quantity' => $qty]], 'cash', null, $this->manager->id);
    $return($full, 2);
    $return($part, 2);

    expect($full->fresh()->status)->toBe(Sale::RETURNED)->and($part->fresh()->status)->toBe(Sale::PARTIAL_RETURN)
        ->and(tjPeople($this->manager))->toBe(['Ánh' => [1, 0, 0, 1]])
        ->and(tjPage($this->manager, $this->cashier)['days'][0]['sales']['rows'][0]['items'])->toBe('Hàng 2');
});

it('ngày có nhiều hóa đơn thì gom một nhóm, mở ra mới tải; mỗi ngày một dòng', function () {
    tjSale($this->cashier);
    $this->travelTo('2026-12-29 09:00:00');
    foreach (range(1, TaskJournal::INLINE_SALES + 1) as $i) {
        tjSale($this->cashier);
    }

    $days = tjPage($this->manager, $this->cashier, ['period' => '7d'])['days'];
    expect(array_column($days, 'date'))->toBe(['2026-12-29', '2026-12-28'])
        ->and($days[0]['sales'])->toBe(['count' => 4, 'rows' => null])->and($days[1]['sales']['rows'])->toHaveCount(1);

    $this->getJson(route('task_journal.sales', ['person' => $this->cashier->id, 'date' => '2026-12-29']))->assertOk()->assertJsonCount(4);
    $this->getJson(route('task_journal.sales', ['person' => $this->cashier->id, 'date' => 'x']))->assertJsonValidationErrors('date');
    $this->actingAs($this->cashier)->getJson(route('task_journal.sales', ['person' => $this->cashier->id, 'date' => '2026-12-29']))->assertOk()->assertJsonCount(4); // của mình thì xem được
});

it('link hóa đơn chỉ cho người có quyền Xem hóa đơn', function () {
    $this->actingAs($this->an)->get(route('task_journal.show', $this->an->id))->assertInertia(fn (Assert $p) => $p->where('canViewSales', false));
    $this->actingAs($this->cashier)->get(route('task_journal.show', $this->cashier->id))->assertInertia(fn (Assert $p) => $p->where('canViewSales', true));
});

it('tài khoản đã xóa: quản lý vẫn xem được việc theo tên, hóa đơn gom vào một nhóm', function () {
    $task = tjTask($this->manager, [$this->an]);
    $this->tasks->accept($task->id, $this->an);
    $this->tasks->complete($task->id, [$this->an->id], null, [], null, $this->an);
    tjSale($this->binh);
    $this->an->delete();
    $this->binh->delete();

    $people = $this->actingAs($this->manager)->get(route('task_journal.index'))->assertOk()->viewData('page')['props']['people'];
    $gone = collect($people)->whereNull('id')->pluck('done', 'name')->all();
    expect($gone)->toEqual(['An' => 1, 'Tài khoản đã xóa' => 1]);

    $key = collect($people)->firstWhere('name', 'An')['key'];
    expect(tjMarks(tjPage($this->manager, $key), '2026-12-28'))->toContain('done 08:00')
        ->and(tjPage($this->manager, TaskJournal::NO_SELLER)['person']['sales'])->toBe(1);
    $this->get(route('task_journal.show', '999999'))->assertNotFound();
    $this->get(route('task_journal.show', 'xabc'))->assertNotFound();
});

it('số truy vấn không tăng theo số việc, số hóa đơn, số người', function () {
    $count = function (string $url): int {
        $this->actingAs($this->manager)->get($url)->assertOk(); // làm nóng bộ nhớ đệm quyền
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();

        return count(DB::getQueryLog());
    };
    $fill = function () {
        tjTask($this->manager, [$this->an, $this->binh]);
        tjSale($this->an, 2);
    };
    $urls = [route('task_journal.index'), route('task_journal.show', $this->an->id)];
    $fill();
    $before = array_map($count, $urls);
    $fill();
    $fill();
    expect(array_map($count, $urls))->toBe($before);
});

it('mỗi trang 7 ngày', function () {
    foreach (range(1, 9) as $i) {
        $this->travelTo("2026-12-{$i} 08:00:00");
        $i % 2 ? tjSale($this->an) : tjTask($this->manager, [$this->an]);
    }
    $one = tjPage($this->manager, $this->an, ['period' => 'month']);
    $two = tjPage($this->manager, $this->an, ['period' => 'month', 'page' => 2]);
    expect($one['total_days'])->toBe(9)->and($one['days'])->toHaveCount(7)->and(array_column($two['days'], 'date'))->toBe(['2026-12-02', '2026-12-01']);
});
