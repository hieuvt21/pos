<?php

use App\Models\User;
use App\Modules\Attendance\Services\PetGame;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\PetCatalog;
use App\Modules\Attendance\Support\PetSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
 * Cây may mắn trồng trong cảnh Vườn thú (26/12/2026, quyết định #165): mỗi cây một chỗ ngẫu nhiên trên cỏ,
 * cố định theo năm + người; người mới không làm cây của người cũ đổi chỗ. Quản trị xem thử cây mẫu bằng ?cay=1.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->artisan('pos:sync');
    $this->manager = cayoUser('manager', 'Quản lý Hà', 'quanlyha');
    $this->cashier = cayoUser('cashier', 'Thu ngân Lan', 'thunganlan');
    AttendanceSettings::save(['lat' => 10.7769, 'lng' => 106.7009, 'radius' => 100, 'start_time' => '08:00', 'grace_minutes' => 10, 'address_source' => 'off']);
    PetSettings::save(['start' => '2027-01-01', 'garden_public' => true, 'tree' => true, 'tree_mode' => 'own']);
    Http::preventStrayRequests();
    $this->travelTo(Carbon::parse('2027-03-10 09:00:00', 'Asia/Ho_Chi_Minh'));
});

function cayoUser(string $role, string $name, string $username): User
{
    $u = User::factory()->create(['name' => $name, 'username' => $username, 'created_at' => '2026-11-01 08:00:00']);
    $u->assignRole($role);

    return $u;
}

/** Số người nuôi thú (có quyền chấm công). */
function cayoPlayers(): int
{
    return count(app(PetGame::class)->players());
}

/** Chỗ trồng của từng người trên trang Vườn thú: user_id => chỗ. */
function cayoSpots($test, User $viewer, array $query = []): array
{
    $spots = null;
    $test->actingAs($viewer)->get(route('attendance.garden', $query))
        ->assertInertia(function ($page) use (&$spots) {
            $spots = collect($page->toArray()['props']['trees'])->pluck('spot', 'user_id')->all();
        });
    ksort($spots);

    return $spots;
}

it('chỗ trồng: số lượng khớp danh sách chỗ trong cảnh', function () {
    $land = file_get_contents(app_path('Modules/Attendance/Resources/js/Pages/Attendance/pet/zooLand.js'));
    preg_match('/^    tree: \[\n(.*?)\n    \],/ms', $land, $m);
    expect($m)->not->toBeEmpty();
    preg_match_all('/\[\d+, \d+\]/', $m[1], $pairs);
    expect(count($pairs[0]))->toBe(PetCatalog::TREE_SPOTS);
});

it('chỗ trồng cố định theo năm + người, không trùng nhau, sang năm thì đổi', function () {
    $ids = range(1, 30);
    $a = PetGame::treeSpots($ids, 2027);
    expect(PetGame::treeSpots(array_reverse($ids), 2027))->toBe($a) // thứ tự đưa vào không quan trọng
        ->and(array_unique($a))->toHaveCount(30)
        ->and(min($a))->toBeGreaterThanOrEqual(0)->and(max($a))->toBeLessThan(PetCatalog::TREE_SPOTS)
        ->and(PetGame::treeSpots($ids, 2028))->not->toBe($a);
});

it('người mới (id lớn hơn) không làm cây của người cũ đổi chỗ; đông hơn số chỗ thì người sau không có chỗ riêng', function () {
    $old = PetGame::treeSpots(range(1, 20), 2027);
    $more = PetGame::treeSpots(range(1, 25), 2027);
    expect(array_slice($more, 0, 20, true))->toBe($old);

    $all = PetGame::treeSpots(range(1, PetCatalog::TREE_SPOTS + 1), 2027);
    $given = array_filter($all, fn ($s) => $s !== null);
    expect($given)->toHaveCount(PetCatalog::TREE_SPOTS)
        ->and(array_unique($given))->toHaveCount(PetCatalog::TREE_SPOTS)
        ->and($all[PetCatalog::TREE_SPOTS + 1])->toBeNull();
});

it('trang Vườn thú: mỗi cây có chỗ trồng, mở lại vẫn ở chỗ cũ, thêm người mới không đổi chỗ cây cũ', function () {
    $first = cayoSpots($this, $this->cashier);
    expect($first)->toHaveKeys([$this->manager->id, $this->cashier->id])
        ->and(array_filter($first, fn ($s) => ! is_int($s)))->toBeEmpty()
        ->and(array_unique($first))->toHaveCount(count($first));
    expect(cayoSpots($this, $this->cashier))->toBe($first)
        ->and(cayoSpots($this, $this->manager))->toBe($first);

    $new = cayoUser('cashier', 'Thu ngân Vy', 'thunganvy');
    $after = cayoSpots($this, $this->cashier);
    expect($after)->toHaveKey($new->id);
    foreach ($first as $id => $spot) {
        expect($after[$id])->toBe($spot);
    }

    // Năm sau đổi chỗ (cùng cách tính trên máy chủ)
    $this->travelTo(Carbon::parse('2028-03-10 09:00:00', 'Asia/Ho_Chi_Minh'));
    $next = PetGame::treeSpots(array_keys($after), 2028);
    ksort($next);
    expect(cayoSpots($this, $this->cashier))->toBe($next)->not->toBe($after);
});

it('chỉ xem được cây của mình thì chỗ trồng vẫn như khi xem cả vườn', function () {
    $all = cayoSpots($this, $this->cashier);
    PetSettings::save(['garden_public' => false]);
    $own = cayoSpots($this, $this->cashier);
    expect($own)->toBe([$this->cashier->id => $all[$this->cashier->id]]);
});

it('?cay=1: chỉ người có quyền Cài đặt chấm công xem thử cây mẫu, kể cả trước năm 2027', function () {
    $this->travelTo(Carbon::parse('2026-12-26 09:00:00', 'Asia/Ho_Chi_Minh'));
    expect($this->manager->can('attendance.settings'))->toBeTrue()->and($this->cashier->can('attendance.settings'))->toBeFalse();

    // Chưa tới 2027: chưa có cây, trang báo năm bắt đầu (biển gỗ trong cảnh)
    $this->actingAs($this->cashier)->get(route('attendance.garden'))
        ->assertInertia(fn ($page) => $page->where('trees', [])->where('treeOn', true)->where('treeYear', 2027)->where('treeTry', false));
    $this->actingAs($this->cashier)->get(route('attendance.garden', ['cay' => 1]))
        ->assertInertia(fn ($page) => $page->where('trees', [])->where('treeTry', false));

    $this->actingAs($this->manager)->get(route('attendance.garden', ['cay' => 1]))
        ->assertInertia(fn ($page) => $page->where('treeTry', true)->has('trees', cayoPlayers())
            ->where('trees', fn ($trees) => collect($trees)->every(fn ($t) => is_int($t['spot']) && $t['loc'] === PetCatalog::TREE_STEPS[$t['stage']])));

    // Tắt cây may mắn trong Cài đặt game: quản trị vẫn xem thử được, nhân viên thì không thấy cây
    PetSettings::save(['tree' => false]);
    $this->travelTo(Carbon::parse('2027-03-10 09:00:00', 'Asia/Ho_Chi_Minh'));
    $this->actingAs($this->cashier)->get(route('attendance.garden', ['cay' => 1]))
        ->assertInertia(fn ($page) => $page->where('trees', [])->where('treeOn', false));
    $this->actingAs($this->manager)->get(route('attendance.garden', ['cay' => 1]))
        ->assertInertia(fn ($page) => $page->has('trees', cayoPlayers())->where('treeOn', true));
});

it('?cay=1 khi cả tiệm chung một cây: mỗi người một cây, cùng loài của năm', function () {
    PetSettings::save(['tree_mode' => 'shared']);
    $this->actingAs($this->manager)->get(route('attendance.garden', ['cay' => 1]))
        ->assertInertia(fn ($page) => $page->has('trees', cayoPlayers())
            ->where('trees', fn ($trees) => collect($trees)->pluck('tree')->unique()->all() === [PetCatalog::sharedTree(2027)]));
});
