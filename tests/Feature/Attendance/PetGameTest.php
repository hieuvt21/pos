<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\PetMonth;
use App\Modules\Attendance\Models\PetPick;
use App\Modules\Attendance\Models\PetTree;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Services\PetGame;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\PetCatalog;
use App\Modules\Attendance\Support\PetNotices;
use App\Modules\Attendance\Support\PetSettings;
use App\Modules\Core\Models\AppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/*
 * Game nuôi thú chấm công. Tháng 1/2027 có 26 ngày làm việc (đóng cửa Chủ nhật 3, 10, 17, 24, 31) => mốc 30 / 100 / 200.
 * Hôm nay: thứ Tư 20/01/2027, game bắt đầu 01/01/2027.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->manager = pgUser('manager', 'Quản lý Hà');
    $this->cashier = pgUser('cashier', 'Thu ngân Lan');
    $this->other = pgUser('cashier', 'Thu ngân Mai');
    AttendanceSettings::save(['lat' => 10.7769, 'lng' => 106.7009, 'radius' => 100, 'start_time' => '08:00', 'grace_minutes' => 10, 'address_source' => 'off']);
    PetSettings::save(['start' => '2027-01-01']);
    Http::preventStrayRequests();
    $this->travelTo(now()->setDate(2027, 1, 20)->setTime(7, 30));
});

function pgUser(?string $role, string $name): User
{
    $u = User::factory()->create(['name' => $name, 'created_at' => '2026-11-01 08:00:00']);
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

/** Một ngày chấm công (kiểu 1 lần/ngày), trễ `$late` phút. */
function pgDay(User $u, string $date, int $late = 0, float $workday = 1): void
{
    AttendanceRecord::create(['user_id' => $u->id, 'user_name' => $u->name, 'work_date' => $date, 'mode' => 'daily', 'workday' => $workday,
        'check_in_at' => $date.' 08:00:00', 'late_minutes' => $late, 'in_place' => 'office', 'place' => 'office', 'status' => 'valid', 'source' => 'self']);
}

/** Các ngày cửa hàng mở trong tháng 1/2027 từ `$from` tới `$to`. */
function pgWorkdays(int $from, int $to): array
{
    return array_values(array_filter(array_map(fn ($d) => sprintf('2027-01-%02d', $d), range($from, $to)), fn ($date) => date('N', strtotime($date)) !== '7'));
}

it('tính điểm từng ngày: đúng giờ lớn lên, vắng quá số ngày miễn thì chết, hôm sau trứng mới, ốm thì ngừng lớn', function () {
    $level = PetCatalog::LEVELS['normal'];
    $days = fn (string $kind, int $n, int $start = 1) => array_map(fn ($i) => ['date' => sprintf('2027-01-%02d', $start + $i), 'kind' => $kind], range(0, $n - 1));

    expect(PetGame::steps(26))->toBe([30, 100, 200])
        ->and(PetGame::steps(13))->toBe([20, 50, 100]);

    $r = PetGame::simulate($days('ontime', 20), $level, 2, PetGame::steps(26));
    expect($r)->toMatchArray(['stage' => 3, 'exp' => 200, 'hp' => 100, 'deaths' => 0]);

    // 2 ngày miễn + 4 ngày vắng (−25 mỗi ngày) => chết ngày thứ 6; ngày 7 trứng mới
    $r = PetGame::simulate($days('absent', 6), $level, 2, PetGame::steps(26));
    expect($r)->toMatchArray(['dead' => true, 'deaths' => 1, 'hp' => 0, 'free_used' => 2]);
    $r = PetGame::simulate([...$days('absent', 6), ['date' => '2027-01-07', 'kind' => 'ontime']], $level, 2, PetGame::steps(26));
    expect($r)->toMatchArray(['dead' => false, 'deaths' => 1, 'hp' => 100, 'exp' => 10]);

    // Đi muộn liên tục: sức khỏe dưới 40 thì không lớn nữa
    $r = PetGame::simulate($days('late', 7), $level, 2, PetGame::steps(26));
    expect($r)->toMatchArray(['hp' => 30, 'exp' => 30, 'late_days' => 7]);

    // Dễ / khó trừ khác nhau
    expect(PetGame::simulate($days('late', 1), PetCatalog::LEVELS['easy'], 0, [30, 100, 200])['hp'])->toBe(95)
        ->and(PetGame::simulate($days('absent', 1), PetCatalog::LEVELS['hard'], 0, [30, 100, 200])['hp'])->toBe(65);
});

it('lộc cây may mắn: trưởng thành +3, không muộn +2, Thú nhỡ +1, chết 0, hai tháng liền chết −2; người vào giữa năm mốc rút ngắn', function () {
    $adult = ['deaths' => 0, 'stage' => 3, 'late_days' => 0];
    $mid = ['deaths' => 0, 'stage' => 2, 'late_days' => 2];
    $died = ['deaths' => 1, 'stage' => 1, 'late_days' => 0];

    expect(PetGame::monthLoc($adult, null))->toBe(5)
        ->and(PetGame::monthLoc(['late_days' => 1] + $adult, null))->toBe(3)
        ->and(PetGame::monthLoc($mid, null))->toBe(1)
        ->and(PetGame::monthLoc($died, $adult))->toBe(0)
        ->and(PetGame::monthLoc($died, $died))->toBe(-2)
        ->and(PetGame::monthLoc(null, null))->toBe(0);

    expect(PetGame::treeSteps(1))->toBe([0, 5, 15, 30, 52])
        ->and(PetGame::treeSteps(7))->toBe([0, 3, 8, 15, 26]);
    expect(PetCatalog::sharedTree(2027))->toBe('dao')->and(PetCatalog::sharedTree(2032))->toBe('buoi')
        ->and(PetCatalog::sharedTree(2033))->toBe('kimtien')->and(PetCatalog::sharedTree(2036))->toBe('sung')
        ->and(PetCatalog::sharedTree(2037))->toBe('locvung')->and(PetCatalog::sharedTree(2040))->toBe('luu')
        ->and(PetCatalog::sharedTree(2041))->toBe('kimngan')->and(PetCatalog::sharedTree(2044))->toBe('xuongrong')->and(PetCatalog::sharedTree(2045))->toBe('dao');
});

it('thẻ thú trên trang Chấm công: lớn theo ngày đi làm, 7 ngày qua', function () {
    foreach (pgWorkdays(1, 19) as $d) {
        pgDay($this->cashier, $d); // 16 ngày đúng giờ = 160 điểm => Thú nhỡ
    }

    $this->actingAs($this->cashier)->get(route('attendance.index'))->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pet.species', 'meo')->where('pet.pet_name', 'Mướp')
            ->where('pet.stage', 2)->where('pet.stage_name', 'Thú nhỡ')
            ->where('pet.hp', 100)->where('pet.mood', 'khoe')->where('pet.grow', 60)
            ->has('pet.days', 7)->where('pet.days.6.kind', 'pending')->where('pet.days.3.kind', 'closed')
            ->where('pet.tree.year', 2027)->where('pet.tree.tree', null)->where('pet.tree.can_pick', true));

    // Mai không đi làm ngày nào: 2 ngày miễn rồi mỗi ngày −25 => đã chết và đã nhận trứng mới nhiều lần
    $this->actingAs($this->other)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('pet.stage', 0)->where('pet.deaths', 3));

    // Loài tháng đã chốt
    expect(PetMonth::find('2027-01')->species)->toBe('meo');
});

it('người tắt "Cần chấm công": thú tự lớn mỗi ngày tiệm mở (tính cả hôm nay), không ốm, không chết, vẫn có huy hiệu; trang chỉ còn thẻ thú', function () {
    StaffSetting::create(['user_id' => $this->other->id, 'tracked' => false]); // Mai không chấm ngày nào

    // 1–20/1: 17 ngày tiệm mở (bỏ 3 Chủ nhật) x 10 = 170 => Thú nhỡ, sức khỏe đầy, chưa chết lần nào
    $this->actingAs($this->other)->get(route('attendance.index'))->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('me.tracked', false)->where('month', null)->where('lockOffer', null)->where('requests', [])
            ->where('pet.auto', true)->where('pet.exp', 170)->where('pet.stage', 2)->where('pet.hp', 100)->where('pet.mood', 'khoe')->where('pet.deaths', 0)
            ->where('pet.today.kind', 'auto')->where('pet.days.6.kind', 'auto')->where('pet.days.6.mark', 'Đ')->where('pet.days.3.kind', 'closed')
            ->where('pet.days.6.title', 'T4 20/01: Tự tăng (không cần chấm công)')
            ->where('pet.say', 'Bạn không cần chấm công, Mướp tự lớn mỗi ngày tiệm mở.'));

    // Vườn thú hiện Mai như mọi người
    $this->actingAs($this->cashier)->get(route('attendance.garden'))
        ->assertInertia(fn ($page) => $page->where('pets', fn ($pets) => collect($pets)->firstWhere('name', 'Thu ngân Mai')['stage'] === 2));

    // Hết tháng: trưởng thành, không chết => huy hiệu tháng, cả tháng không muộn => viền vàng; lộc cây như mọi người
    $this->travelTo(now()->setDate(2027, 2, 2)->setTime(9, 0));
    $jan = app(PetGame::class)->months([$this->other->id], '2027-01', '2027-01')[$this->other->id]['2027-01'];
    expect($jan)->toMatchArray(['stage' => 3, 'deaths' => 0, 'badge' => true, 'gold' => true, 'late_days' => 0])
        ->and(PetGame::monthLoc($jan, null))->toBe(5);
    $this->actingAs($this->other)->get(route('attendance.garden'))->assertInertia(fn ($page) => $page->where('collection.0.state', 'earned')->where('collection.0.gold', true));
});

it('chấm công đúng giờ: thú được cộng điểm ngay, trứng nở thì báo cho chủ thú', function () {
    $this->withoutDefer();
    $this->travelTo(now()->setDate(2027, 1, 5)->setTime(7, 55));
    pgDay($this->cashier, '2027-01-01');
    pgDay($this->cashier, '2027-01-02'); // 20 điểm, 4/1 vắng (ngày miễn) => còn là trứng (mốc nở 30)

    // Lần đầu xem tháng: chỉ ghi mốc, chưa báo
    app(PetGame::class)->check($this->cashier->id);
    expect(AppNotification::where('type', 'attendance.pet')->count())->toBe(0);

    $this->actingAs($this->cashier)->post(route('attendance.punch'), ['action' => 'in', 'lat' => 10.7769, 'lng' => 106.7009, 'accuracy' => 15])
        ->assertSessionHas('success');

    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('pet.today.kind', 'ontime')->where('pet.today.exp', 10)->where('pet.today.hp', 5)
            ->where('pet.stage', 1)->where('pet.free_left', 1));
    $n = AppNotification::where('type', 'attendance.pet')->sole();
    expect($n->user_id)->toBe($this->cashier->id)->and($n->title)->toBe('Trứng đã nở: chào Mướp!');
});

it('theo ca: ca sau trễ thì thú nói "trễ X phút" (không phải "về sớm"); chỉ về sớm thì ghi số phút về sớm', function () {
    $this->travelTo(now()->setTime(18, 0));
    $shift = fn (User $u, string $in, string $out, int $late, int $early) => AttendanceRecord::create(['user_id' => $u->id, 'user_name' => $u->name,
        'work_date' => '2027-01-20', 'mode' => 'shift', 'workday' => 0.5, 'check_in_at' => '2027-01-20 '.$in.':00', 'check_out_at' => '2027-01-20 '.$out.':00',
        'late_minutes' => $late, 'early_minutes' => $early, 'in_place' => 'office', 'place' => 'office', 'status' => 'valid', 'source' => 'self']);

    $shift($this->cashier, '07:58', '12:00', 0, 0);
    $shift($this->cashier, '13:25', '17:00', 25, 0);
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('pet.today.kind', 'late')
            ->where('pet.say', fn ($say) => str_contains($say, 'Hôm nay trễ 25 phút') && ! str_contains($say, 'về sớm')));

    $shift($this->other, '07:58', '11:45', 0, 15);
    $this->actingAs($this->other)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('pet.today.kind', 'late')->where('pet.say', fn ($say) => str_contains($say, 'Hôm nay về sớm 15 phút')));
});

it('theo ca / theo giờ: ngày không đi làm không trừ sức khỏe, không dùng ngày miễn; kiểu 1 lần/ngày vẫn bị trừ', function () {
    // Lan chấm theo ca (riêng), không đi làm ngày nào từ 1/1: thú không lớn nhưng không mất sức khỏe
    StaffSetting::create(['user_id' => $this->cashier->id, 'mode' => 'shift', 'tracked' => true]);
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('pet.flex', true)->where('pet.hp', 100)->where('pet.deaths', 0)->where('pet.exp', 0)
            ->where('pet.free_left', 2)->where('pet.days.5.kind', 'rest')->where('pet.days.3.kind', 'closed')->where('pet.days.6.kind', 'pending'));

    // Mai theo cài đặt chung (1 lần/ngày): vắng vẫn bị trừ, đã chết 3 lần
    $this->actingAs($this->other)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('pet.flex', false)->where('pet.deaths', 3)->where('pet.days.5.kind', 'absent'));

    // Cửa hàng đổi kiểu chung sang theo giờ: Mai cũng không bị trừ; Bảng công vẫn đếm vắng như cũ (không đổi)
    AttendanceSettings::save(['mode' => 'hours']);
    $this->actingAs($this->other)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('pet.flex', true)->where('pet.deaths', 0)->where('pet.hp', 100));
});

it('mỗi sáng báo thú ốm do vắng, mỗi việc một lần', function () {
    PetSettings::save(['start' => '2027-01-18']); // 18, 19 vắng nhưng là 2 ngày miễn => vẫn khỏe
    app(PetGame::class)->check($this->other->id);

    PetSettings::save(['start' => '2027-01-14']); // 14, 15 miễn; 16, 18, 19 vắng => sức khỏe 25 (ốm)
    PetNotices::run(now());
    PetNotices::run(now());

    expect(AppNotification::where('user_id', $this->other->id)->where('type', 'attendance.pet')->pluck('title')->all())->toBe(['Mướp đang ốm']);
});

it('chọn loài: theo lịch thì đổi được tháng sau, tháng đang nuôi đã chốt; ngẫu nhiên thì không trùng tháng trước', function () {
    $this->actingAs($this->manager)->get(route('attendance.settings.pet'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('months', 12)->where('months.0.species', 'meo')->where('months.0.locked', true)->where('months.1.species', 'tho'));

    $this->actingAs($this->manager)->put(route('attendance.settings.pet.update'), [
        'enabled' => true, 'pick' => 'schedule', 'schedule' => ['2027-01' => 'cao', '2027-02' => 'vit'], 'excluded' => [],
        'level' => 'hard', 'free_absences' => 3, 'garden_public' => false, 'tree' => true, 'tree_mode' => 'own',
    ])->assertSessionHas('success');
    expect(PetSettings::get())->toMatchArray(['schedule' => ['2027-02' => 'vit'], 'level' => 'hard', 'free_absences' => 3, 'garden_public' => false])
        ->and(app(PetGame::class)->speciesFor('2027-01'))->toBe('meo')
        ->and(app(PetGame::class)->speciesFor('2027-02'))->toBe('vit');

    // Giữ ít nhất 2 loài
    $this->actingAs($this->manager)->put(route('attendance.settings.pet.update'), [
        'enabled' => true, 'pick' => 'random', 'excluded' => array_slice(array_keys(PetCatalog::SPECIES), 0, count(PetCatalog::SPECIES) - 1),
        'level' => 'normal', 'free_absences' => 2, 'garden_public' => true, 'tree' => true, 'tree_mode' => 'own',
    ])->assertSessionHasErrors('excluded');

    // Ngẫu nhiên: 2 loài, tháng 2 phải khác tháng 1 (mèo), tháng 3 phải khác tháng 2
    PetSettings::save(['pick' => 'random', 'excluded' => array_slice(array_keys(PetCatalog::SPECIES), 2)]); // còn mèo, thỏ
    $this->travelTo(now()->setDate(2027, 2, 2));
    expect(app(PetGame::class)->speciesFor('2027-02'))->toBe('tho');
    $this->travelTo(now()->setDate(2027, 3, 2));
    expect(app(PetGame::class)->speciesFor('2027-03'))->toBe('meo');

    // Nhân viên không vào được cài đặt game
    $this->actingAs($this->cashier)->get(route('attendance.settings.pet'))->assertForbidden();

    // Lịch là 12 tháng từ tháng này: tháng 12 vẫn đặt được loài cho tháng của năm sau
    $this->travelTo(now()->setDate(2027, 12, 5));
    $this->actingAs($this->manager)->get(route('attendance.settings.pet'))
        ->assertInertia(fn ($page) => $page->where('months.0.ym', '2027-12')->where('months.0.locked', true)
            ->where('months.1.ym', '2028-01')->where('months.1.locked', false)->where('months.11.ym', '2028-11'));
});

it('Vườn thú: mọi người xem được thú của nhau; tắt cho xem thì nhân viên chỉ thấy thú của mình; tắt game thì ẩn', function () {
    pgDay($this->cashier, '2027-01-19');
    // 3 nhân viên + tài khoản admin do pos:sync tạo (admin cũng chấm công như Bảng công)
    $this->actingAs($this->cashier)->get(route('attendance.garden'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('Attendance/Garden', false)->has('pets', 4)->where('month.species', 'meo')->has('collection', 12)->where('collection.0.state', 'now'));

    PetSettings::save(['garden_public' => false]);
    $this->actingAs($this->cashier)->get(route('attendance.garden'))->assertInertia(fn ($page) => $page->has('pets', 1)->where('pets.0.me', true));
    $this->actingAs($this->manager)->get(route('attendance.garden'))->assertInertia(fn ($page) => $page->has('pets', 4));

    PetSettings::save(['enabled' => false]);
    $this->actingAs($this->cashier)->get(route('attendance.garden'))->assertForbidden();
    $this->actingAs($this->cashier)->get(route('attendance.index'))->assertInertia(fn ($page) => $page->where('pet', null));
});

it('Vườn thú: tên ngắn trên đầu thú (trùng thì thêm chữ đầu, vẫn trùng thì đánh số), có sức khỏe và tiến hóa', function () {
    expect(PetGame::shortNames([1 => 'Nguyễn Văn An', 2 => 'Trần Bình', 3 => 'Lê An', 4 => 'Quản trị viên', 5 => 'Phạm An', 6 => 'Phan An', 7 => 'Mai']))
        ->toBe([1 => 'An (N.V.)', 2 => 'Bình', 3 => 'An (L.)', 4 => 'Quản trị viên', 5 => 'An (P.)', 6 => 'An (P.) 2', 7 => 'Mai']);

    $an = pgUser('cashier', 'Nguyễn Văn An');
    pgUser('cashier', 'Lê Thị An');
    // 16 ngày đúng giờ => 160 điểm, mốc 100 / 200 => Thú nhỡ, 60% tới Trưởng thành
    foreach (pgWorkdays(1, 19) as $d) {
        pgDay($an, $d);
    }
    $this->actingAs($an)->get(route('attendance.garden'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('pets', 6)
            ->where('pets.0.me', true)->where('pets.0.short', 'An (N.V.)')->where('pets.0.species_name', 'Mèo')
            ->where('pets.0.stage', 2)->where('pets.0.hp', 100)->where('pets.0.grow', 60)->where('pets.0.grow_text', '60% tới Trưởng thành')
            ->where('pets', fn ($pets) => collect($pets)->pluck('short', 'name')->only(['Lê Thị An', 'Thu ngân Lan', 'Quản lý Hà'])->sortKeys()->all()
                === ['Lê Thị An' => 'An (L.T.)', 'Quản lý Hà' => 'Hà', 'Thu ngân Lan' => 'Lan'])
            ->where('trees', fn ($trees) => collect($trees)->firstWhere('user_id', $an->id)['short'] === 'An (N.V.)'));
});

it('cây may mắn có 18 loại, tên mốc theo kiểu hoa / quả / lá, cây nào cũng có hình vẽ', function () {
    expect(array_keys(PetCatalog::TREES))->toBe(['dao', 'mai', 'quat', 'lan', 'cuc', 'buoi', 'kimtien', 'truc', 'hoagiay', 'sung', 'locvung', 'maudon', 'tung', 'luu', 'kimngan', 'hoahong', 'cam', 'xuongrong'])
        ->and(PetCatalog::treeOptions())->toHaveCount(18);
    foreach (['dao' => ['Ra nụ', 'Nở rộ'], 'hoagiay' => ['Ra nụ', 'Nở rộ'], 'buoi' => ['Ra quả xanh', 'Trĩu quả'], 'sung' => ['Ra quả xanh', 'Trĩu quả'],
        'kimtien' => ['Ra chồi lộc', 'Sum suê'], 'truc' => ['Ra chồi lộc', 'Sum suê'], 'locvung' => ['Ra nụ', 'Nở rộ'], 'maudon' => ['Ra nụ', 'Nở rộ'],
        'tung' => ['Ra chồi lộc', 'Sum suê'], 'luu' => ['Ra quả xanh', 'Trĩu quả'], 'kimngan' => ['Ra chồi lộc', 'Sum suê'], 'hoahong' => ['Ra nụ', 'Nở rộ'],
        'cam' => ['Ra quả xanh', 'Trĩu quả'], 'xuongrong' => ['Ra nụ', 'Nở rộ']] as $tree => [$three, $four]) {
        expect(array_map(fn ($i) => PetCatalog::treeStage($tree, $i), range(0, 4)))->toBe(['Hạt giống', 'Nảy mầm', 'Cây non', $three, $four]);
    }
    // Dòng mốc lộc ở Vườn thú: theo kiểu các cây đang hiện, khác kiểu thì ghép, chưa ai chọn thì ghi đủ
    expect(PetCatalog::treeStageNames(['kimtien', null, 'truc']))->toBe(['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra chồi lộc', 'Sum suê'])
        ->and(PetCatalog::treeStageNames(['sung', 'dao'])[4])->toBe('Nở rộ / Trĩu quả')
        ->and(PetCatalog::treeStageNames([null])[3])->toBe('Ra nụ / Ra quả xanh / Ra chồi lộc');

    $art = file_get_contents(app_path('Modules/Attendance/Resources/js/Pages/Attendance/pet/treeArt.js'));
    foreach (PetCatalog::TREES as $key => $t) {
        expect($art)->toContain("    {$key}: { name: '{$t['name']}'");
    }

    // Nhân viên chọn được cây mới, Vườn thú và Cài đặt game hiện theo
    $this->actingAs($this->cashier)->post(route('attendance.garden.tree'), ['tree' => 'kimtien'])->assertSessionHas('success');
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->has('pet.trees', 18)->where('pet.tree.name', 'Kim tiền')->where('pet.tree.next.name', 'Nảy mầm'));
    $this->actingAs($this->cashier)->get(route('attendance.garden'))
        ->assertInertia(fn ($page) => $page->where('treeStages', ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra chồi lộc', 'Sum suê']));
    $this->actingAs($this->manager)->get(route('attendance.settings.pet'))
        ->assertInertia(fn ($page) => $page->has('trees', 18)->has('species', 24)
            ->where('sharedOrder', fn ($text) => str_ends_with($text, '2040 Lựu, 2041 Kim ngân, 2042 Hoa hồng, 2043 Cam, 2044 Xương rồng')));
});

it('linh vật có 24 loài, loài mới thêm vào cuối, loài nào cũng có hình vẽ', function () {
    expect(array_keys(PetCatalog::SPECIES))->toBe(['meo', 'tho', 'cun', 'nhim', 'cu', 'rua', 'canhcut', 'soc', 'gautruc', 'cao', 'raica', 'vit', 'heo', 'voi', 'ho', 'khi', 'ech', 'hamster',
        'cuu', 'bo', 'ngua', 'huou', 'sutu', 'koala'])
        ->and(array_unique(array_column(PetCatalog::SPECIES, 'pet')))->toHaveCount(24)
        ->and(PetCatalog::speciesName('hamster'))->toBe('Chuột hamster')->and(PetCatalog::petName('heo'))->toBe('Ủn')
        ->and(PetCatalog::speciesName('huou'))->toBe('Hươu cao cổ')->and(PetCatalog::petName('koala'))->toBe('Ú');

    $art = file_get_contents(app_path('Modules/Attendance/Resources/js/Pages/Attendance/pet/petArt.js'));
    foreach (PetCatalog::SPECIES as $key => $sp) {
        expect($art)->toContain("    {$key}: { body: '#")->toContain("{$key}: '{$sp['name']}'");
    }

    // Thứ tự gợi ý đếm từ 1/2027: 12 tháng đầu như trước khi thêm loài, rồi tới các loài mới
    $game = app(PetGame::class);
    $pool = PetSettings::pool();
    expect(array_map(fn ($ym) => $game->suggested($ym, $pool), ['2027-01', '2027-02', '2027-12', '2028-01', '2028-06', '2028-07', '2028-12', '2029-01', '2026-12']))
        ->toBe(['meo', 'tho', 'vit', 'heo', 'hamster', 'cuu', 'koala', 'meo', 'koala']);
});

it('cây may mắn: tự chọn khi còn hạt giống, cả tiệm chung thì không chọn; lộc cộng khi tháng đã chốt', function () {
    $this->actingAs($this->cashier)->post(route('attendance.garden.tree'), ['tree' => 'lan'])->assertSessionHas('success');
    expect(PetTree::where('user_id', $this->cashier->id)->value('tree'))->toBe('lan');
    $this->actingAs($this->cashier)->post(route('attendance.garden.tree'), ['tree' => 'xoai'])->assertSessionHasErrors('tree');

    // Tháng 1 hoàn hảo => 1/2 có 5 lộc, cây nảy mầm và không đổi cây được nữa
    foreach (pgWorkdays(1, 30) as $d) {
        if ($d < '2027-01-20') {
            pgDay($this->cashier, $d);
        }
    }
    $this->travelTo(now()->setDate(2027, 1, 30)->setTime(9, 0));
    foreach (pgWorkdays(20, 30) as $d) {
        pgDay($this->cashier, $d);
    }
    $this->travelTo(now()->setDate(2027, 2, 1)->setTime(7, 0));
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('pet.tree.loc', 5)->where('pet.tree.stage', 1)->where('pet.tree.stage_name', 'Nảy mầm')->where('pet.tree.can_pick', false)->where('pet.frame.name', 'Đồng'));
    $this->actingAs($this->cashier)->post(route('attendance.garden.tree'), ['tree' => 'dao'])->assertSessionHasErrors('tree');

    PetSettings::save(['tree_mode' => 'shared']);
    $this->actingAs($this->other)->post(route('attendance.garden.tree'), ['tree' => 'dao'])->assertSessionHasErrors('tree');
    $this->actingAs($this->other)->get(route('attendance.index'))->assertInertia(fn ($page) => $page->where('pet.tree.tree', 'dao')->where('pet.tree.shared', true));
});

it('nhân viên tự chọn thú: mỗi tháng một lần, chỉ đổi loài, chưa chọn thì nuôi linh vật của tháng', function () {
    PetSettings::save(['pick' => 'self']);
    foreach (pgWorkdays(1, 19) as $d) {
        pgDay($this->cashier, $d);
    }
    $card = fn (User $u) => $this->actingAs($u)->get(route('attendance.index'))->viewData('page')['props']['pet'];
    $before = $card($this->cashier);
    expect($before['species'])->toBe('meo')->and($before['pick']['options'])->toHaveCount(24) // có cả các loài mới thêm 25/12/2026
        ->and($before['pick']['options'][0])->toBe(['value' => 'meo', 'label' => 'Mèo', 'pet' => PetCatalog::petName('meo')]);

    // Loài không có hoặc đang bỏ thì không chọn được
    PetSettings::save(['excluded' => ['vit']]);
    $pick = fn (User $u, string $species) => $this->actingAs($u)->from(route('attendance.index'))->post(route('attendance.garden.species'), ['species' => $species]);
    $pick($this->cashier, 'khunglong')->assertSessionHasErrors('species');
    $pick($this->cashier, 'vit')->assertSessionHasErrors(['species' => 'Loài này hiện không dùng, vui lòng chọn loài khác.']);

    // Chọn giữa tháng: chỉ đổi loài, điểm giữ nguyên; chọn lần hai bị chặn
    $pick($this->cashier, 'tho')->assertSessionHas('success');
    $after = $card($this->cashier);
    expect($after)->toMatchArray(['species' => 'tho', 'species_name' => 'Thỏ', 'pet_name' => PetCatalog::petName('tho'), 'pick' => null])
        ->and(collect($after)->only(['hp', 'grow', 'stage', 'deaths'])->all())->toBe(collect($before)->only(['hp', 'grow', 'stage', 'deaths'])->all());
    $pick($this->cashier, 'cao')->assertSessionHasErrors(['species' => 'Bạn đã chọn thú tháng này rồi, sang tháng mới chọn lại.']);
    expect(PetPick::count())->toBe(1)->and($card($this->cashier)['species'])->toBe('tho');

    // Người chưa chọn vẫn nuôi linh vật của tháng; Vườn thú có nhiều loài
    $this->actingAs($this->other)->get(route('attendance.garden'))->assertInertia(fn ($page) => $page->where('month.self', true)
        ->where('pets', fn ($pets) => collect($pets)->pluck('species', 'user_id')->only([$this->cashier->id, $this->other->id])->all() == [$this->cashier->id => 'tho', $this->other->id => 'meo']));

    // Đổi cách chọn linh vật: ai đã chọn vẫn giữ tháng này, không ai chọn thêm được
    PetSettings::save(['pick' => 'schedule']);
    expect($card($this->cashier)['species'])->toBe('tho')->and($card($this->other)['pick'])->toBeNull();
    $pick($this->other, 'cao')->assertSessionHasErrors(['species' => 'Cửa hàng đang chọn linh vật chung cho cả tiệm, không tự chọn được.']);

    // Sang tháng mới được chọn lại; tháng cũ vẫn là thỏ
    PetSettings::save(['pick' => 'self']);
    $this->travelTo(now()->setDate(2027, 2, 2)->setTime(8, 0));
    expect($card($this->cashier)['pick'])->not->toBeNull();
    $pick($this->cashier, 'cao')->assertSessionHas('success');
    expect($card($this->cashier)['species'])->toBe('cao');
    $this->actingAs($this->cashier)->get(route('attendance.garden'))->assertInertia(fn ($page) => $page->where('collection.0.species', 'tho'));
});

it('nhân viên tự chọn thú: lưu được ở Cài đặt game; chưa tới ngày bắt đầu hoặc tắt game thì không chọn được', function () {
    $this->actingAs($this->manager)->put(route('attendance.settings.pet.update'), [
        'enabled' => true, 'pick' => 'self', 'schedule' => ['2027-02' => 'vit'], 'excluded' => [],
        'level' => 'normal', 'free_absences' => 2, 'garden_public' => true, 'tree' => true, 'tree_mode' => 'own',
    ])->assertSessionHas('success');
    expect(PetSettings::get())->toMatchArray(['pick' => 'self', 'schedule' => ['2027-02' => 'vit']])
        ->and(app(PetGame::class)->speciesFor('2027-02'))->toBe('vit'); // lịch dùng cho người chưa chọn

    StaffSetting::create(['user_id' => $this->other->id, 'start_date' => '2027-02-01']);
    $this->actingAs($this->other)->post(route('attendance.garden.species'), ['species' => 'tho'])->assertSessionHasErrors('species');
    PetSettings::save(['enabled' => false]);
    $this->actingAs($this->cashier)->post(route('attendance.garden.species'), ['species' => 'tho'])->assertForbidden();
    expect(PetPick::count())->toBe(0);
});
