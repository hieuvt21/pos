<?php

use App\Models\User;
use App\Modules\Core\Support\Features;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-28 08:00:00');
    Storage::fake('local');
    $this->artisan('pos:sync');
    Features::save('retail');
    foreach (['manager' => 'Hà', 'cashier' => 'Ánh', 'an' => 'An', 'binh' => 'Bình'] as $key => $name) {
        $this->{$key} = User::factory()->create(['name' => $name]);
        $this->{$key}->assignRole(in_array($key, ['manager', 'cashier'], true) ? $key : 'warehouse');
    }
    $this->tasks = app(TaskService::class);
});

function tjTask(User $by, array $staff, array $over = []): Task
{
    return test()->tasks->create($over + ['title' => 'Lắp đặt', 'staff' => array_map(fn (User $u) => $u->id, $staff), 'date' => now()->toDateString(), 'customer_name' => 'Cô Tư'], $by);
}

/** Nhật ký một người xem được. */
function tjJournal(User $user, array $query = []): array
{
    return test()->actingAs($user)->get(route('task_journal.index', $query))->assertOk()->viewData('page')['props']['journal'];
}

/** @return array<string, array{int, int, int}> [tên => [xong, đang làm, hủy]] */
function tjCounts(array $journal): array
{
    return collect($journal['people'])->mapWithKeys(fn ($p) => [$p['name'] => [$p['done'], $p['doing'], $p['cancelled']]])->sortKeys()->all();
}

/** @return list<string> các mốc của một người trong một ngày: "accepted 08:10" */
function tjMarks(array $journal, string $date, string $name): array
{
    $day = collect($journal['days'])->firstWhere('date', $date);
    $group = collect($day['groups'] ?? [])->firstWhere('name', $name);

    return collect($group['entries'] ?? [])->flatMap(fn ($e) => array_map(fn ($m) => trim($m['type'].' '.$m['time']), $e['marks']))->all();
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

    $today = tjJournal($this->manager);
    expect(tjCounts($today))->toBe(['An' => [1, 1, 0], 'Bình' => [0, 0, 1]])
        ->and(tjMarks($today, '2026-12-28', 'An'))->toBe(['assigned 08:00', 'accepted 08:10', 'done 11:00', 'assigned 08:10'])
        ->and(tjMarks($today, '2026-12-28', 'Bình'))->toBe(['assigned 08:00', 'accepted 08:10', 'skipped 11:00', 'assigned 11:00', 'cancelled 11:00']);

    // Hôm sau: việc hẹn hôm nay hiện dù chưa bấm gì; xong thì ghi vào đúng ngày xong
    $this->travelTo('2026-12-29 08:00:00');
    $next = tjJournal($this->manager);
    expect(tjCounts($next))->toBe(['An' => [0, 1, 0]])->and(tjMarks($next, '2026-12-29', 'An'))->toBe(['planned 09:00']);
    $this->tasks->accept($later->id, $this->an);
    $this->travelTo('2026-12-29 10:00:00');
    $this->tasks->complete($later->id, [$this->an->id], 'Thay lõi', [], null, $this->an);

    $week = tjJournal($this->manager, ['period' => '7d']);
    expect(array_column($week['days'], 'date'))->toBe(['2026-12-29', '2026-12-28'])
        ->and(tjCounts($week))->toBe(['An' => [2, 0, 0], 'Bình' => [0, 0, 1]])
        ->and(tjCounts(tjJournal($this->manager, ['period' => 'yesterday'])))->toBe(['An' => [1, 0, 0], 'Bình' => [0, 0, 1]]);
});

it('việc từ chối không tính là đang làm; lọc theo nhân viên', function () {
    $task = tjTask($this->cashier, [$this->an, $this->binh]);
    $this->tasks->decline($task->id, 'Bận', $this->an);

    $all = tjJournal($this->manager);
    expect(tjCounts($all))->toBe(['An' => [0, 0, 0], 'Bình' => [0, 1, 0]])->and(tjMarks($all, '2026-12-28', 'An'))->toBe(['assigned 08:00', 'declined 08:00']);
    expect(array_column(tjJournal($this->manager, ['staff' => $this->binh->id])['people'], 'name'))->toBe(['Bình']);
});

it('nhân viên chỉ thấy nhật ký của mình, thu ngân thấy thêm việc mình giao', function () {
    tjTask($this->cashier, [$this->an, $this->binh]);
    tjTask($this->manager, [$this->binh, $this->cashier]);

    expect(array_column(tjJournal($this->an)['people'], 'name'))->toBe(['An'])
        ->and(array_column(tjJournal($this->an, ['staff' => $this->binh->id])['people'], 'name'))->toBe(['An']) // sửa địa chỉ trang cũng không xem được
        ->and(tjCounts(tjJournal($this->cashier)))->toBe(['An' => [0, 1, 0], 'Bình' => [0, 1, 0], 'Ánh' => [0, 1, 0]])
        ->and(tjCounts(tjJournal($this->manager)))->toBe(['An' => [0, 1, 0], 'Bình' => [0, 2, 0], 'Ánh' => [0, 1, 0]]);
});

it('mỗi trang 7 ngày', function () {
    foreach (range(1, 9) as $i) {
        $this->travelTo("2026-12-{$i} 08:00:00");
        $task = tjTask($this->manager, [$this->an]);
        $this->tasks->cancel($task->id, 'x', $this->manager);
    }
    $one = tjJournal($this->manager, ['period' => 'month']);
    $two = tjJournal($this->manager, ['period' => 'month', 'page' => 2]);
    expect($one['total_days'])->toBe(9)->and($one['days'])->toHaveCount(7)->and(array_column($two['days'], 'date'))->toBe(['2026-12-02', '2026-12-01']);
});
