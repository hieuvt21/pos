<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\Holiday;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Services\AttendanceReport;
use App\Modules\Attendance\Services\AttendanceService;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\Geocoder;
use App\Modules\Attendance\Support\VietnamHolidays;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/*
 * Nâng cấp chấm công (12/2026): giờ trừ nửa công, ngày vắng / ngày nghỉ, yêu cầu sửa giờ, địa chỉ (OpenStreetMap / Google Maps).
 * Cửa hàng ở (10.7769, 106.7009); 0.009 độ vĩ ~ 1 km. Hôm nay: thứ Ba 15/12/2026.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->manager = cuUser('manager', 'Quản lý Hà');
    $this->cashier = cuUser('cashier', 'Thu ngân Lan');
    $this->other = cuUser('cashier', 'Thu ngân Mai');
    // Tra địa chỉ chỉ bật trong các test "địa chỉ"; Lan, Mai được đi công tác để thử chấm ở xa
    AttendanceSettings::save(['lat' => 10.7769, 'lng' => 106.7009, 'radius' => 100, 'start_time' => '08:00', 'grace_minutes' => 10, 'address_source' => 'off']);
    StaffSetting::create(['user_id' => $this->cashier->id, 'allow_away' => true]);
    StaffSetting::create(['user_id' => $this->other->id, 'allow_away' => true]);
    Http::preventStrayRequests(); // không bao giờ gọi mạng thật trong test
    Sleep::fake();                // Nominatim: chờ 1 giây giữa hai lượt tra
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(8, 15));
});

function cuUser(?string $role, string $name): User
{
    $u = User::factory()->create(['name' => $name, 'created_at' => '2026-11-01 08:00:00']);
    if ($role) {
        $u->assignRole($role);
    }

    return $u;
}

function cuPunch(User $u, float $offsetLat = 0, int $accuracy = 15)
{
    return test()->actingAs($u)->post(route('attendance.punch'), ['action' => 'in', 'lat' => 10.7769 + $offsetLat, 'lng' => 106.7009, 'accuracy' => $accuracy]);
}

function cuRow(string $name, ?string $ym = '2026-12'): array
{
    return collect(app(AttendanceReport::class)->month($ym)['rows'])->firstWhere('name', $name);
}

it('ngày lễ Việt Nam: đổi âm lịch đúng, Tết 5 ngày, ngày lễ mới từ 2026 / 2027', function () {
    $tet = fn (int $y) => VietnamHolidays::lunarToSolar(1, 1, $y)->toDateString();
    $hung = fn (int $y) => VietnamHolidays::lunarToSolar(10, 3, $y)->toDateString();
    expect($tet(2024))->toBe('2024-02-10')->and($tet(2025))->toBe('2025-01-29')->and($tet(2026))->toBe('2026-02-17')->and($tet(2027))->toBe('2027-02-06')
        ->and($hung(2023))->toBe('2023-04-29')->and($hung(2025))->toBe('2025-04-07')->and($hung(2026))->toBe('2026-04-26')->and($hung(2027))->toBe('2027-04-16');

    $list = collect(VietnamHolidays::for(2027))->keyBy('name');
    expect($list)->toHaveCount(8)
        ->and($list['Tết Nguyên đán'])->toMatchArray(['start' => '2027-02-05', 'end' => '2027-02-09'])
        ->and($list->has('Ngày Thương binh Liệt sĩ'))->toBeTrue()
        ->and($list['Ngày Văn hóa Việt Nam']['start'])->toBe('2027-11-24');
    expect(collect(VietnamHolidays::for(2026))->pluck('name'))->not->toContain('Ngày Thương binh Liệt sĩ')->toContain('Ngày Văn hóa Việt Nam');
});

it('giờ trừ công: chấm 1 lần/ngày sau giờ này chỉ tính nửa công; sửa giờ thì tính lại', function () {
    AttendanceSettings::save(['half_after' => '12:00']);
    $this->travelTo(now()->setTime(12, 0));
    cuPunch($this->cashier)->assertSessionHas('success');
    expect((float) AttendanceRecord::sole()->workday)->toBe(1.0); // đúng 12:00 vẫn đủ công

    $this->travelTo(now()->setTime(12, 5));
    cuPunch($this->other);
    $r = AttendanceRecord::where('user_id', $this->other->id)->sole();
    expect((float) $r->workday)->toBe(0.5)
        ->and(app(AttendanceService::class)->present($r)['half'])->toBeTrue();

    // Quản lý sửa giờ về buổi sáng thì được đủ công, lịch sử ghi đổi công
    $this->actingAs($this->manager)->put(route('attendance.records.update', $r), ['check_in' => '09:00', 'reason' => 'Quên chấm']);
    $r->refresh();
    expect((float) $r->workday)->toBe(1.0)->and($r->history[0]['changes']['workday'])->toEqual([0.5, 1]); // JSON lưu 1.0 thành 1

    // Giờ riêng của nhân viên; giờ trừ công phải sau giờ vào
    $this->actingAs($this->manager)->put(route('attendance.settings.staff.update', $this->cashier), ['half_after' => '07:00', 'tracked' => true])
        ->assertSessionHasErrors('half_after');
    $this->actingAs($this->manager)->put(route('attendance.settings.staff.update', $this->cashier), ['half_after' => '10:00', 'tracked' => true])
        ->assertSessionHas('success');
    expect(app(AttendanceService::class)->profile($this->cashier->id)['half_after'])->toBe('10:00');

    $this->actingAs($this->manager)->put(route('attendance.settings.update'), [
        'radius' => 100, 'mode' => 'daily', 'start_time' => '08:00', 'grace_minutes' => 10, 'half_after' => '08:00',
    ])->assertSessionHasErrors('half_after');
});

it('vắng: tính từ ngày 1 của tháng; không tính ngày đóng cửa, ngày lễ, hôm nay, trước ngày bắt đầu làm và trước tháng bắt đầu chấm công', function () {
    // Cửa hàng bắt đầu chấm công 01/12 (Mai chấm); Lan chỉ chấm hôm nay 15/12. Nghỉ lễ 10–11/12, đóng cửa Chủ nhật (6, 13/12)
    AttendanceRecord::create(['user_id' => $this->other->id, 'user_name' => 'Thu ngân Mai', 'work_date' => '2026-12-01', 'mode' => 'daily', 'workday' => 1,
        'check_in_at' => '2026-12-01 08:00:00', 'in_place' => 'office', 'place' => 'office', 'status' => 'valid', 'source' => 'self']);
    Holiday::create(['name' => 'Nghỉ bù', 'start_date' => '2026-12-10', 'end_date' => '2026-12-11']);
    StaffSetting::create(['user_id' => $this->manager->id, 'tracked' => false]);
    cuPunch($this->cashier);

    $data = app(AttendanceReport::class)->month('2026-12');
    expect($data['days'][5])->toMatchArray(['closed' => true, 'holiday' => null])
        ->and($data['days'][9])->toMatchArray(['closed' => true, 'holiday' => 'Nghỉ bù'])
        ->and($data['days'][14]['closed'])->toBeFalse();

    $lan = cuRow('Thu ngân Lan');
    $mai = cuRow('Thu ngân Mai');
    expect($lan['summary']['absent'])->toBe(10)          // 1..14 trừ 6, 13 (CN) và 10, 11 (lễ)
        ->and($lan['absent'])->not->toContain(15)
        ->and($mai['summary']['absent'])->toBe(9)        // 2..14 trừ 4 ngày nghỉ; hôm nay chưa tính
        ->and($lan['cells'][14]['in'])->toBe('08:15')
        ->and($lan['cells'][14]['recs'][0]['id'])->toBe(AttendanceRecord::where('user_id', $this->cashier->id)->value('id'));

    // Mở cửa cả Chủ nhật thì Chủ nhật cũng tính vắng
    $this->actingAs($this->manager)->put(route('attendance.settings.closed'), ['closed_weekdays' => []])->assertSessionHas('success');
    expect(cuRow('Thu ngân Lan')['summary']['absent'])->toBe(12);

    // Vắng tính từ ngày 1 của tháng, không theo ngày tạo tài khoản
    $this->other->forceFill(['created_at' => '2026-12-12 09:00:00'])->save();
    expect(cuRow('Thu ngân Mai')['summary']['absent'])->toBe(11);  // 2..14 trừ 10, 11 (lễ)

    // Có "Ngày bắt đầu làm" (Cài đặt chấm công) thì chỉ tính vắng từ ngày đó
    $this->actingAs($this->manager)->put(route('attendance.settings.staff.update', $this->other), ['start_date' => '2026-12-12', 'tracked' => true])
        ->assertSessionHas('success');
    expect(cuRow('Thu ngân Mai')['summary']['absent'])->toBe(3);   // 12, 13, 14
    $this->actingAs($this->manager)->put(route('attendance.settings.staff.update', $this->other), ['start_date' => '12/12/2026', 'tracked' => true])
        ->assertSessionHasErrors('start_date');

    // Tháng trước khi cửa hàng bắt đầu dùng chấm công (11/2026) không tính vắng
    expect(cuRow('Thu ngân Lan', '2026-11')['summary']['absent'])->toBe(0);

    // Trang Chấm công của nhân viên và file Excel có số ngày vắng
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('month.summary.absent', 12));
    $rows = app(AttendanceReport::class)->exportRows('2026-12')['rows'];
    expect($rows[0])->toContain('Vắng (ngày)');
});

it('ngày nghỉ: điền ngày lễ Việt Nam không trùng, thêm / sửa / xóa tay', function () {
    $this->actingAs($this->cashier)->post(route('attendance.settings.holidays.fill'), ['year' => 2027])->assertForbidden();

    $this->actingAs($this->manager)->post(route('attendance.settings.holidays.fill'), ['year' => 2027])->assertSessionHas('success');
    expect(Holiday::count())->toBe(8)
        ->and(Holiday::where('name', 'Tết Nguyên đán')->sole()->toOption())->toMatchArray(['start' => '2027-02-05', 'end' => '2027-02-09', 'days' => 5]);
    $this->actingAs($this->manager)->post(route('attendance.settings.holidays.fill'), ['year' => 2027]);
    expect(Holiday::count())->toBe(8);

    $this->actingAs($this->manager)->post(route('attendance.settings.holidays.store'), ['name' => '', 'start_date' => '2027-03-02', 'end_date' => '2027-03-01'])
        ->assertSessionHasErrors(['name', 'end_date']);
    $this->actingAs($this->manager)->post(route('attendance.settings.holidays.store'), ['name' => 'Du lịch', 'start_date' => '2027-03-02'])
        ->assertSessionHas('success');
    $h = Holiday::where('name', 'Du lịch')->sole();
    expect($h->end_date->toDateString())->toBe('2027-03-02');

    $this->actingAs($this->manager)->put(route('attendance.settings.holidays.update', $h), ['name' => 'Du lịch công ty', 'start_date' => '2027-03-02', 'end_date' => '2027-03-04']);
    expect($h->refresh()->toOption()['days'])->toBe(3);
    $this->actingAs($this->manager)->delete(route('attendance.settings.holidays.destroy', $h));
    expect(Holiday::count())->toBe(8);

    $this->actingAs($this->manager)->get(route('attendance.settings'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('holidays', 8)->where('settings.closed_weekdays', [7]));
});

it('yêu cầu sửa giờ: nhân viên gửi, gửi lại thay yêu cầu cũ, quản lý duyệt thì áp dụng và có chấm vàng', function () {
    cuPunch($this->cashier); // 08:15, trễ 15 phút
    $rec = AttendanceRecord::sole();

    $send = fn (array $data) => $this->actingAs($this->cashier)->post(route('attendance.requests.store'), $data + ['date' => '2026-12-15', 'reason' => 'Quên điện thoại']);
    $send(['check_in' => '08:15'])->assertSessionHasErrors('check_in');           // giống giờ đã chấm
    $send(['check_in' => '09:00', 'date' => '2026-12-16'])->assertSessionHasErrors('date');
    $send(['check_in' => '09:00', 'date' => '2026-11-01'])->assertSessionHasErrors('date');
    $send(['check_in' => '07:50'])->assertSessionHas('success');
    $send(['check_in' => '07:55'])->assertSessionHas('success');

    $reqs = CorrectionRequest::orderBy('id')->get();
    expect($reqs)->toHaveCount(2)
        ->and($reqs[0]->status)->toBe('cancelled')
        ->and($reqs[1]->status)->toBe('pending')->and($reqs[1]->record_id)->toBe($rec->id);

    // Báo quản lý (không báo người gửi); ô trên bảng công có vòng chờ duyệt
    $n = AppNotification::where('user_id', $this->manager->id)->where('type', 'attendance.request')->latest('id')->first();
    expect($n->title)->toBe('Thu ngân Lan xin sửa giờ ngày 15/12')->and($n->body)->toBe('Vào 07:55 · Lý do: Quên điện thoại')
        ->and(AppNotification::where('user_id', $this->cashier->id)->where('type', 'attendance.request')->count())->toBe(0);
    expect(cuRow('Thu ngân Lan')['cells'][14]['pending']['check_in'])->toBe('07:55');

    // Nhân viên không tự duyệt được; quản lý thấy ở trang Theo ngày
    $this->actingAs($this->cashier)->post(route('attendance.requests.approve', $reqs[1]))->assertForbidden();
    $this->actingAs($this->manager)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload->has('board.requests', 1)->where('board.requests.0.old.in', '08:15')));

    $this->actingAs($this->manager)->post(route('attendance.requests.approve', $reqs[1]))->assertSessionHas('success');
    $rec->refresh();
    expect($rec->check_in_at->format('H:i'))->toBe('07:55')
        ->and($rec->late_minutes)->toBe(0)
        ->and(collect($rec->history)->last())->toMatchArray(['action' => 'request', 'by' => 'Quản lý Hà', 'note' => 'Quên điện thoại', 'requested_by' => 'Thu ngân Lan'])
        ->and($reqs[1]->refresh()->status)->toBe('approved')
        ->and($reqs[1]->reviewer_name)->toBe('Quản lý Hà');

    $cell = cuRow('Thu ngân Lan')['cells'][14];
    expect($cell['pending'])->toBeNull()->and($cell['edits'][0])->toMatchArray(['action' => 'request', 'note' => 'Quên điện thoại', 'requested_by' => 'Thu ngân Lan']);
    expect(AppNotification::where('user_id', $this->cashier->id)->where('type', 'attendance.request_result')->sole()->title)
        ->toBe('Đã duyệt yêu cầu sửa công ngày 15/12');

    // Duyệt lần hai báo lỗi
    $this->actingAs($this->manager)->post(route('attendance.requests.approve', $reqs[1]))->assertSessionHasErrors('request');
});

it('yêu cầu thêm công khi quên chấm: duyệt thì tạo lượt mới; từ chối phải có lý do; hủy yêu cầu của mình', function () {
    AttendanceSettings::save(['half_after' => '12:00']);
    $send = fn (User $u, string $date, string $in) => $this->actingAs($u)->post(route('attendance.requests.store'), ['date' => $date, 'check_in' => $in, 'reason' => 'Quên chấm công']);

    $send($this->other, '2026-12-14', '13:00')->assertSessionHas('success');
    $q = CorrectionRequest::sole();
    expect($q->record_id)->toBeNull();
    $this->actingAs($this->manager)->post(route('attendance.requests.approve', $q));
    $r = AttendanceRecord::sole();
    expect($r->source)->toBe('request')->and($r->work_date->toDateString())->toBe('2026-12-14')
        ->and((float) $r->workday)->toBe(0.5)       // chấm sau giờ trừ công
        ->and($r->late_minutes)->toBe(300)
        ->and($q->refresh()->record_id)->toBe($r->id);

    $send($this->other, '2026-12-12', '08:00');
    $q2 = CorrectionRequest::latest('id')->first();
    $this->actingAs($this->manager)->post(route('attendance.requests.reject', $q2))->assertSessionHasErrors('note');
    $this->actingAs($this->manager)->post(route('attendance.requests.reject', $q2), ['note' => 'Hôm đó nghỉ'])->assertSessionHas('success');
    expect($q2->refresh()->status)->toBe('rejected')->and(AttendanceRecord::count())->toBe(1)
        ->and(AppNotification::where('user_id', $this->other->id)->where('type', 'attendance.request_result')->latest('id')->first()->body)->toBe('Lý do: Hôm đó nghỉ');

    $send($this->other, '2026-12-11', '08:00');
    $q3 = CorrectionRequest::latest('id')->first();
    $this->actingAs($this->cashier)->delete(route('attendance.requests.cancel', $q3))->assertForbidden();
    $this->actingAs($this->other)->delete(route('attendance.requests.cancel', $q3))->assertSessionHas('success');
    expect($q3->refresh()->status)->toBe('cancelled');

    // Trang Chấm công hiện yêu cầu gần đây của mình
    $this->actingAs($this->other)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->has('requests', 3)->where('requests.0.status', 'approved')->where('requests.2.status', 'cancelled'));
});

it('quản lý tự sửa hoặc thêm công cũng có chấm vàng kèm lý do', function () {
    cuPunch($this->cashier);
    $r = AttendanceRecord::sole();
    $this->actingAs($this->manager)->put(route('attendance.records.update', $r), ['check_in' => '08:00', 'reason' => 'Camera ghi 8 giờ']);
    $this->actingAs($this->manager)->post(route('attendance.records.store'), [
        'user_id' => $this->other->id, 'date' => '2026-12-14', 'check_in' => '08:05', 'place' => 'office', 'reason' => 'Quên mang điện thoại',
    ]);

    expect(cuRow('Thu ngân Lan')['cells'][14]['edits'][0])->toMatchArray(['action' => 'edit', 'by' => 'Quản lý Hà', 'note' => 'Camera ghi 8 giờ'])
        ->and(cuRow('Thu ngân Mai')['cells'][13]['edits'][0])->toMatchArray(['action' => 'manual', 'note' => 'Quên mang điện thoại']);
});

it('địa chỉ: tra Google Maps (mã lưu mã hóa), cả khi chấm tại cửa hàng', function () {
    AttendanceSettings::save(['address_source' => Geocoder::GOOGLE]);
    Http::fake(['maps.googleapis.com/*' => Http::response(['status' => 'OK', 'results' => [
        ['types' => ['plus_code'], 'formatted_address' => 'QQ3M+2X Quận 1'],
        ['types' => ['street_address'], 'formatted_address' => '12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh 700000, Việt Nam'],
    ]])]);
    Setting::putJson('store_info', ['address' => '45 Nguyễn Huệ, Quận 1']);

    // Chưa có mã: không gọi Google
    cuPunch($this->other, 0.009);
    expect(AttendanceRecord::sole()->in_address)->toBeNull();
    Http::assertNothingSent();

    $this->actingAs($this->cashier)->put(route('attendance.settings.geocode'), ['key' => 'AIzaTEST'])->assertForbidden();
    $this->actingAs($this->manager)->put(route('attendance.settings.geocode'), ['key' => 'AIzaTEST'])->assertSessionHas('success');
    expect(Setting::read('attendance_geocode'))->not->toContain('AIzaTEST')->and(Geocoder::apiKey())->toBe('AIzaTEST');
    $this->actingAs($this->manager)->get(route('attendance.settings'))
        ->assertInertia(fn ($page) => $page->where('geocode.source', 'google')->where('geocode.has_key', true));

    cuPunch($this->cashier, 0.009, 20);
    $r = AttendanceRecord::where('user_id', $this->cashier->id)->sole();
    expect($r->in_address)->toBe('12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh')
        ->and(app(AttendanceService::class)->present($r)['in']['address'])->toBe('12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh');
    expect(AppNotification::where('user_id', $this->manager->id)->latest('id')->first()->body)->toContain('· 12 Lê Lợi');
    Http::assertSent(fn ($req) => str_contains($req->url(), 'latlng=') && str_contains($req->url(), 'language=vi'));

    // Tại cửa hàng cũng tra địa chỉ (hiện giống công tác)
    $this->travelTo(now()->addDay()->setTime(8, 0));
    $sent = count(Http::recorded());
    cuPunch($this->cashier);
    $office = AttendanceRecord::where('user_id', $this->cashier->id)->latest('id')->first();
    expect($office->place)->toBe('office')
        ->and($office->in_address)->toBe('12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh')
        ->and(count(Http::recorded()))->toBe($sent + 1);

    // Trang Chấm công tra địa chỉ đang đứng (nhớ theo chỗ, không tra lại)
    $sent = count(Http::recorded());
    $this->actingAs($this->other)->getJson(route('attendance.geocode', ['lat' => 10.7859, 'lng' => 106.7009]))
        ->assertOk()->assertJson(['address' => '12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh']);
    expect(count(Http::recorded()))->toBe($sent);

    $this->actingAs($this->manager)->postJson(route('attendance.settings.geocode.test'), ['lat' => 10.7769, 'lng' => 106.7009])
        ->assertOk()->assertJson(['ok' => true]);
    $this->actingAs($this->manager)->delete(route('attendance.settings.geocode.destroy'));
    expect(Geocoder::hasKey())->toBeFalse();
});

it('địa chỉ: Google báo lỗi thì vẫn chấm công bình thường, nút thử báo lý do', function () {
    Http::fake(['maps.googleapis.com/*' => Http::response(['status' => 'REQUEST_DENIED', 'error_message' => 'API key invalid'])]);
    AttendanceSettings::save(['address_source' => Geocoder::GOOGLE]);
    Geocoder::saveKey('AIzaBAD');

    cuPunch($this->cashier, 0.009, 20)->assertSessionHas('success');
    expect(AttendanceRecord::sole()->in_address)->toBeNull();

    // Tại cửa hàng mà tra không được thì hiện địa chỉ cửa hàng
    Setting::putJson('store_info', ['address' => '45 Nguyễn Huệ, Quận 1']);
    cuPunch($this->other)->assertSessionHas('success');
    $office = AttendanceRecord::where('user_id', $this->other->id)->sole();
    expect($office->in_address)->toBeNull()
        ->and(app(AttendanceService::class)->present($office)['in']['address'])->toBe('45 Nguyễn Huệ, Quận 1');

    $this->actingAs($this->manager)->postJson(route('attendance.settings.geocode.test'), ['lat' => 10.7769, 'lng' => 106.7009])
        ->assertOk()->assertJson(['ok' => false])->assertJsonPath('message', fn ($m) => str_contains($m, 'Google từ chối mã'));
});

it('địa chỉ: mặc định OpenStreetMap (không cần mã), tra sau khi chấm; Nominatim không được thì dùng Photon; ghi nguồn', function () {
    Http::fake([
        'nominatim.openstreetmap.org/*' => Http::sequence()
            ->push(['display_name' => 'Chợ Bến Thành, 2, Công trường Quách Thị Trang, Khu phố 1, Phường Bến Thành, Thành phố Hồ Chí Minh, 71009, Việt Nam'])
            ->push([], 503),
        'photon.komoot.io/*' => Http::response(['type' => 'FeatureCollection', 'features' => [['properties' => [
            'name' => 'Nhà sách', 'housenumber' => '17', 'street' => 'Trần Nguyên Hãn', 'district' => 'Hoàn Kiếm', 'city' => 'Hà Nội', 'country' => 'Việt Nam',
        ]]]]),
    ]);
    expect(AttendanceSettings::DEFAULTS['address_source'])->toBe('osm');
    AttendanceSettings::save(['address_source' => 'osm']);
    expect(Geocoder::source())->toBe('osm')->and(Geocoder::enabled())->toBeTrue()->and(Geocoder::credit())->toBe('OpenStreetMap');

    cuPunch($this->cashier, 0.009, 20)->assertSessionHas('success');
    expect(AttendanceRecord::sole()->in_address)->toBe('Chợ Bến Thành, 2 Công trường Quách Thị Trang, Khu phố 1, Phường Bến Thành, Thành phố Hồ Chí Minh')
        ->and(AppNotification::where('user_id', $this->manager->id)->latest('id')->first()->body)->toContain('Phường Bến Thành');
    Http::assertSent(fn ($req) => str_contains($req->url(), 'nominatim.openstreetmap.org/reverse')
        && str_contains($req->url(), 'accept-language=vi')
        && str_starts_with($req->header('User-Agent')[0] ?? '', 'POS-ChamCong/'));

    // Cùng chỗ: trang Chấm công lấy lại địa chỉ đã tra, không gọi thêm
    $sent = count(Http::recorded());
    $this->actingAs($this->other)->getJson(route('attendance.geocode', ['lat' => 10.7859, 'lng' => 106.7009]))
        ->assertOk()->assertJsonPath('address', fn ($a) => str_contains($a, 'Phường Bến Thành'));
    expect(count(Http::recorded()))->toBe($sent);

    // Chỗ khác, Nominatim lỗi -> Photon
    cuPunch($this->other, 0.02, 20);
    expect(AttendanceRecord::where('user_id', $this->other->id)->sole()->in_address)->toBe('Nhà sách, 17 Trần Nguyên Hãn, Hoàn Kiếm, Hà Nội');

    // Tên nguồn chỉ ghi nhỏ ở Cài đặt chấm công, không hiện ở các trang khác
    $this->actingAs($this->manager)->get(route('attendance.index'))->assertInertia(fn ($page) => $page->missing('geoCredit'));
    $this->actingAs($this->manager)->get(route('attendance.timesheet'))->assertInertia(fn ($page) => $page->missing('geoCredit'));
    $this->actingAs($this->cashier)->get(route('attendance.index'))
        ->assertInertia(fn ($page) => $page->where('shop.geocode', true)->missing('shop.geo_credit'));
});

it('địa chỉ: đổi nguồn ở Cài đặt, Tắt thì không tra; Thử tra báo nguồn nào trả lời', function () {
    Http::fake([
        'nominatim.openstreetmap.org/*' => Http::response(['error' => 'Unable to geocode']),
        'photon.komoot.io/*' => Http::response(['features' => [['properties' => [
            'name' => 'Chợ Bến Thành', 'street' => 'Lê Lợi', 'district' => 'Bến Thành', 'city' => 'Thành phố Hồ Chí Minh',
        ]]]]),
    ]);
    $this->actingAs($this->cashier)->put(route('attendance.settings.geocode.source'), ['source' => 'off'])->assertForbidden();
    $this->actingAs($this->manager)->put(route('attendance.settings.geocode.source'), ['source' => 'off'])->assertSessionHas('success');
    expect(Geocoder::source())->toBe('off')->and(Geocoder::credit())->toBeNull();

    cuPunch($this->cashier, 0.009, 20)->assertSessionHas('success');
    expect(AttendanceRecord::sole()->in_address)->toBeNull();
    $this->actingAs($this->cashier)->getJson(route('attendance.geocode', ['lat' => 10.7859, 'lng' => 106.7009]))->assertJson(['address' => null]);
    Http::assertNothingSent();

    $this->actingAs($this->manager)->put(route('attendance.settings.geocode.source'), ['source' => 'abc'])->assertSessionHasErrors('source');
    $this->actingAs($this->manager)->put(route('attendance.settings.geocode.source'), ['source' => 'osm']);
    $this->actingAs($this->manager)->get(route('attendance.settings'))
        ->assertInertia(fn ($page) => $page->where('geocode.source', 'osm')->has('geocode.sources', 3));

    $this->actingAs($this->manager)->postJson(route('attendance.settings.geocode.test'), ['lat' => 10.7725, 'lng' => 106.698])
        ->assertOk()->assertJson(['ok' => true])
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'Nominatim: Không tìm thấy')
            && str_contains($m, 'Photon tra được')
            && str_contains($m, 'Chợ Bến Thành, Lê Lợi, Bến Thành, Thành phố Hồ Chí Minh'));
    $this->actingAs($this->manager)->postJson(route('attendance.settings.geocode.test'), ['lat' => 10.7725, 'lng' => 106.698, 'source' => 'google'])
        ->assertOk()->assertJson(['ok' => false, 'message' => 'Chưa nhập mã Google Maps.']);
});
