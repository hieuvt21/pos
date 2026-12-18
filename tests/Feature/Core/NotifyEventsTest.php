<?php

use App\Models\User;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Models\NotificationDelivery;
use App\Modules\Core\Support\MailSender;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\NotifyChannels;
use App\Modules\Core\Support\NotifyScheduler;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleReturnService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\ServiceCatalog\Models\Service;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServicePackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const NE_TOKEN = '123456789:AAHabcdefghijklmnopqrstuvwxyz0123456';

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->travelTo(now()->setDate(2026, 12, 17)->setTime(10, 0));
    User::query()->delete(); // bỏ tài khoản admin do pos:sync tạo, chỉ giữ người của test
    $this->admin = neUser('admin', 'Chủ');
    $this->manager = neUser('manager', 'Quản lý Hà');
    $this->cashier = neUser('cashier', 'Thu ngân Lan');
    $this->warehouse = neUser('warehouse', 'Kho');
    $this->withoutDefer();
    MailSender::$fake = fn () => null;

    $this->customer = Customer::create(['code' => 'KH-N1', 'name' => 'Chị Lan', 'phone' => '0901234567']);
    $this->category = Category::create(['name' => 'Tạp hóa', 'is_active' => true]);
    $this->unit = Unit::where('is_default', true)->first();
    $this->retail = PriceList::where('is_default', true)->first();
    $svcCat = ServiceCategory::create(['name' => 'Spa', 'is_active' => true]);
    $this->svc = Service::create(['code' => 'DV-N1', 'name' => 'Gội đầu', 'price' => 50000, 'commission_type' => 'amount', 'commission_value' => 0, 'is_active' => true, 'service_category_id' => $svcCat->id]);
});

afterEach(function () {
    MailSender::$fake = null;
    Notifier::$muted = false;
});

function neUser(string $role, string $name): User
{
    $u = User::factory()->create(['name' => $name]);
    $u->assignRole($role);

    return $u;
}

/** Bật nhóm Telegram của cửa hàng. */
function neGroupOn(bool $fakeTelegram = true): void
{
    if ($fakeTelegram) {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
    }
    $c = NotifyChannels::config();
    $c['telegram'] = ['enabled' => true, 'token' => NotifyChannels::encrypt(NE_TOKEN), 'bot' => 'cuahang_bot', 'chat_id' => '-100555', 'chat_title' => 'Nhóm'];
    NotifyChannels::save($c);
}

function neProduct(float $price, ?float $stock = null, float $min = 0): Product
{
    static $n = 0;
    $n++;
    $t = test();
    $p = Product::create(['code' => 'NE'.$n, 'name' => 'Nước suối '.$n, 'category_id' => $t->category->id, 'unit_id' => $t->unit->id, 'track_stock' => $stock !== null, 'cost_price' => 1000, 'min_stock' => $min]);
    ProductPrice::create(['product_id' => $p->id, 'price_list_id' => $t->retail->id, 'price' => $price, 'min_qty' => null]);
    if ($stock !== null) {
        app(StockService::class)->receive($p->id, $stock, null, 'opening');
    }

    return $p;
}

function neSell(array $lines, float $paid = 10000000, ?int $customerId = null): Sale
{
    return app(SaleService::class)->checkout([
        'sold_by' => test()->cashier->id, 'customer_id' => $customerId, 'lines' => $lines,
        'payments' => $paid > 0 ? [['method' => 'cash', 'amount' => $paid]] : [],
    ], test()->cashier->id, ['allow_debt' => true]);
}

function neBells(string $type): array
{
    return AppNotification::where('type', $type)->orderBy('user_id')->pluck('user_id')->all();
}

function neTemplate(): ServicePackage
{
    $pkg = ServicePackage::create(['code' => 'GOI-N'.random_int(100, 99999), 'type' => 'combo', 'name' => 'Combo gội 10 lần', 'price' => 500000, 'validity_months' => 1, 'sale_commission_type' => 'amount', 'sale_commission_value' => 0, 'is_active' => true]);
    $pkg->items()->create(['service_id' => test()->svc->id, 'quantity' => 10]);

    return $pkg;
}

it('đơn hàng mới: mặc định không ghi chuông, gửi nhóm Telegram; ngưỡng số tiền; bán nợ báo quản lý, không báo người bán', function () {
    neGroupOn();
    $p = neProduct(20000);

    neSell([['type' => 'product', 'id' => $p->id, 'qty' => 3]]);
    expect(neBells('sale.created'))->toBe([])
        ->and(NotificationDelivery::where('type', 'sale.created')->sole()->title)->toContain('60.000');

    $c = NotifyChannels::config();
    $c['options']['sale_min_total'] = 100000;
    NotifyChannels::save($c);
    neSell([['type' => 'product', 'id' => $p->id, 'qty' => 1]]);
    expect(NotificationDelivery::where('type', 'sale.created')->count())->toBe(1);

    $sale = neSell([['type' => 'product', 'id' => $p->id, 'qty' => 10]], 50000, $this->customer->id);
    expect(neBells('sale.debt'))->toBe([$this->admin->id, $this->manager->id])
        ->and(AppNotification::where('type', 'sale.debt')->first()->title)->toBe("Chị Lan nợ 150.000\u{00A0}₫")
        ->and(AppNotification::where('type', 'sale.debt')->first()->body)->toContain('tổng nợ hiện tại 150.000')
        ->and(NotificationDelivery::where('type', 'sale.created')->count())->toBe(2);

    app(SaleReturnService::class)->create($sale, [['line_id' => $sale->lines->first()->id, 'quantity' => 2]], 'cash', null, $this->manager->id);
    expect(neBells('sale.return'))->toBe([$this->admin->id, $this->cashier->id])
        ->and(AppNotification::where('type', 'sale.return')->first()->title)->toStartWith('Trả hàng');
});

it('gói: mua, dùng buổi (mặc định không ghi chuông), hủy gói', function () {
    $tpl = neTemplate();
    $svc = app(PackageService::class);
    $pkg = $svc->issue(['customer_id' => $this->customer->id, 'service_package_id' => $tpl->id, 'sold_by' => $this->cashier->id, 'created_by' => $this->cashier->id, 'payment_method' => 'cash']);

    expect(neBells('package.sold'))->toBe([$this->admin->id, $this->manager->id])
        ->and(AppNotification::where('type', 'package.sold')->first()->title)->toBe('Chị Lan mua combo Combo gội 10 lần')
        ->and(AppNotification::where('type', 'package.sold')->first()->body)->toContain('hạn 17/01/2027');

    neGroupOn();
    $svc->consume($pkg->id, $pkg->items->first()->id, $this->cashier->id, 1, $this->cashier->id);
    expect(neBells('package.used'))->toBe([])
        ->and(NotificationDelivery::where('type', 'package.used')->sole()->body)->toContain('còn 9/10');

    $svc->cancel($pkg->id, 100000, 'cash', 'Khách đổi ý', $this->manager->id);
    expect(neBells('package.cancelled'))->toBe([$this->admin->id, $this->cashier->id])
        ->and(AppNotification::where('type', 'package.cancelled')->first()->body)->toContain('hoàn 100.000');
});

it('lịch hẹn mới / đổi / hủy báo nhân viên xem lịch, trừ người thao tác', function () {
    $svc = app(AppointmentService::class);
    $a = $svc->create(['customer_id' => $this->customer->id, 'date' => '2026-12-18', 'time' => '15:00', 'items' => [['service_id' => $this->svc->id]]], $this->cashier->id);

    expect(neBells('appointment'))->toBe([$this->admin->id, $this->manager->id])
        ->and(AppNotification::where('type', 'appointment')->first()->title)->toBe('Lịch hẹn mới: Chị Lan 15:00 18/12')
        ->and(AppNotification::where('type', 'appointment')->first()->body)->toBe('Gội đầu · 0901234567');

    AppNotification::query()->delete();
    $svc->update($a->id, ['customer_id' => $this->customer->id, 'date' => '2026-12-18', 'time' => '16:00', 'items' => [['service_id' => $this->svc->id]]], $this->manager->id);
    // người tạo lịch (thu ngân) vẫn nhận khi người khác sửa
    expect(neBells('appointment'))->toBe([$this->admin->id, $this->cashier->id])
        ->and(AppNotification::where('type', 'appointment')->first()->title)->toStartWith('Đổi lịch hẹn: Chị Lan 16:00');

    AppNotification::query()->delete();
    $svc->cancel($a->id, 'Khách bận', $this->manager->id);
    expect(AppNotification::where('type', 'appointment')->first()->body)->toContain('lý do: Khách bận');
});

it('hàng sắp hết / hết hàng: báo một lần khi tồn vượt xuống mức tối thiểu', function () {
    $p = neProduct(10000, 10, 5);

    neSell([['type' => 'product', 'id' => $p->id, 'qty' => 4]]);
    expect(neBells('stock.low'))->toBe([]);

    neSell([['type' => 'product', 'id' => $p->id, 'qty' => 2]]);
    expect(AppNotification::where('type', 'stock.low')->count())->toBe(4) // admin, quản lý, thu ngân, kho (đều xem kho)
        ->and(AppNotification::where('type', 'stock.low')->first()->title)->toBe('Sắp hết hàng: '.$p->name)
        ->and(AppNotification::where('type', 'stock.low')->first()->body)->toBe('Còn 4 '.$this->unit->name.' · tối thiểu 5');

    neSell([['type' => 'product', 'id' => $p->id, 'qty' => 1]]);
    expect(AppNotification::where('type', 'stock.low')->count())->toBe(4);

    neSell([['type' => 'product', 'id' => $p->id, 'qty' => 3]]);
    expect(AppNotification::where('type', 'stock.low')->latest('id')->first()->title)->toBe('Hết hàng: '.$p->name);
});

it('nhắc lịch hẹn theo giờ: danh sách buổi sáng + nhắc trước giờ hẹn, không gửi trùng', function () {
    $make = fn (string $time) => Appointment::create(['code' => 'LH'.$time, 'customer_id' => $this->customer->id, 'date' => '2026-12-17', 'time' => $time.':00', 'status' => 'booked', 'source' => 'staff', 'created_by' => $this->cashier->id]);
    $make('09:00')->items()->create(['service_name' => 'Gội đầu', 'position' => 0]);
    $make('15:00')->items()->create(['service_name' => 'Matxa', 'position' => 0]);

    NotifyScheduler::run(now()->setTime(6, 50));
    expect(neBells('appointment.reminder'))->toBe([]);

    NotifyScheduler::run(now()->setTime(7, 5));
    NotifyScheduler::run(now()->setTime(7, 10));
    $digest = AppNotification::where('type', 'appointment.reminder')->where('user_id', $this->manager->id)->get();
    expect($digest)->toHaveCount(1)
        ->and($digest[0]->title)->toBe('Hôm nay có 2 lịch hẹn')
        ->and($digest[0]->body)->toBe("09:00 Chị Lan (Gội đầu)\n15:00 Chị Lan (Matxa)");

    NotifyScheduler::run(now()->setTime(13, 50)); // còn 70 phút: chưa nhắc
    NotifyScheduler::run(now()->setTime(14, 5));
    NotifyScheduler::run(now()->setTime(14, 30));
    $before = AppNotification::where('type', 'appointment.reminder')->where('title', 'like', 'Sắp đến giờ hẹn%')->get();
    expect($before->pluck('user_id')->sort()->values()->all())->toBe([$this->admin->id, $this->manager->id, $this->cashier->id])
        ->and($before[0]->title)->toBe('Sắp đến giờ hẹn: Chị Lan lúc 15:00');
});

it('gói sắp hết hạn và tổng kết cuối ngày gửi mỗi ngày một lần', function () {
    $tpl = neTemplate();
    $tpl->update(['validity_months' => null, 'validity_days' => 3]);
    app(PackageService::class)->issue(['customer_id' => $this->customer->id, 'service_package_id' => $tpl->id, 'sold_by' => $this->cashier->id, 'payment_method' => 'cash']);
    neSell([['type' => 'product', 'id' => neProduct(30000)->id, 'qty' => 2]]);

    NotifyScheduler::run(now()->setTime(8, 1));
    NotifyScheduler::run(now()->setTime(8, 30));
    $exp = AppNotification::where('type', 'package.expiring')->where('user_id', $this->manager->id)->get();
    expect($exp)->toHaveCount(1)
        ->and($exp[0]->title)->toBe('1 gói sắp hết hạn trong 7 ngày')
        ->and($exp[0]->body)->toBe('Chị Lan – Combo gội 10 lần (hết 20/12)');

    NotifyScheduler::run(now()->setTime(21, 0));
    NotifyScheduler::run(now()->setTime(21, 30));
    $sum = AppNotification::where('type', 'daily.summary')->get();
    expect($sum->pluck('user_id')->sort()->values()->all())->toBe([$this->admin->id, $this->manager->id])
        ->and($sum[0]->title)->toBe("Tổng kết 17/12: 560.000\u{00A0}₫")
        ->and($sum[0]->body)->toContain("1 đơn: 60.000\u{00A0}₫")->toContain("Gói bán riêng: 1 gói, 500.000\u{00A0}₫")->toContain('Ngày mai: chưa có lịch hẹn');
});

it('đường dẫn cron cần đúng khóa; lệnh pos:notify chạy được; cron giả tối đa 5 phút một lần', function () {
    $this->get('/cron/notify/'.str_repeat('a', 32))->assertNotFound();
    $this->get(route('notify.cron', NotifyChannels::cronKey()))->assertOk()->assertJsonPath('ok', true);
    $this->artisan('pos:notify')->assertSuccessful();
    expect(NotifyScheduler::lastRun())->not->toBeNull();

    NotifyScheduler::$auto = true;
    Cache::forget('notify:tick');
    Cache::forget('notify:last_run');
    $this->actingAs($this->manager)->get(route('profile.edit'))->assertOk();
    expect(NotifyScheduler::lastRun())->not->toBeNull();
    Cache::forget('notify:last_run');
    $this->actingAs($this->manager)->get(route('profile.edit'))->assertOk();
    expect(NotifyScheduler::lastRun())->toBeNull();
    NotifyScheduler::$auto = null;
});

it('Hồ sơ: tắt App cho một loại thì không ghi chuông; bật Telegram riêng thì nhắn riêng', function () {
    neGroupOn();
    $this->manager->forceFill(['telegram_chat_id' => '777'])->save();

    $this->actingAs($this->manager)->get(route('profile.edit'))->assertInertia(fn ($p) => $p
        ->where('notify.telegram.connected', true)
        ->where('notify.types', fn ($types) => collect($types)->pluck('key')->contains('sale.debt') && ! collect($types)->pluck('key')->contains('attendance.none')));
    // thu ngân không có quyền báo cáo nên không thấy loại Tổng kết cuối ngày
    $this->actingAs($this->cashier)->get(route('profile.edit'))->assertInertia(fn ($p) => $p
        ->where('notify.types', fn ($types) => ! collect($types)->pluck('key')->contains('daily.summary')));

    $this->actingAs($this->manager)->put(route('profile.notify'), [
        'prefs' => ['sale.debt' => ['app' => false, 'telegram' => true, 'email' => false], 'daily.summary' => ['app' => true]],
    ])->assertSessionHasNoErrors();

    neSell([['type' => 'product', 'id' => neProduct(50000)->id, 'qty' => 1]], 0, $this->customer->id);
    expect(neBells('sale.debt'))->toBe([$this->admin->id]);
    $mine = NotificationDelivery::where('type', 'sale.debt')->whereNotNull('user_id')->sole();
    expect($mine->user_id)->toBe($this->manager->id)->and($mine->status)->toBe('sent');
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '777');

    $this->actingAs($this->manager)->delete(route('profile.telegram.disconnect'));
    expect($this->manager->fresh()->telegram_chat_id)->toBeNull();
});

it('kết nối Telegram riêng: tạo link, bấm Start, app tìm ra mã chat', function () {
    neGroupOn(false);
    $r = $this->actingAs($this->cashier)->postJson(route('profile.telegram.link'))->assertOk()->assertJsonPath('ok', true);
    $code = substr($r->json('url'), strlen('https://t.me/cuahang_bot?start='));
    expect($code)->toHaveLength(16);

    Http::fake([
        'api.telegram.org/*/getUpdates' => Http::sequence()
            ->push(['ok' => true, 'result' => []])
            ->push(['ok' => true, 'result' => [
                ['update_id' => 1, 'message' => ['chat' => ['id' => 4242, 'type' => 'private'], 'text' => '/start sai-ma']],
                ['update_id' => 2, 'message' => ['chat' => ['id' => 9001, 'type' => 'private'], 'text' => '/start '.$code]],
            ]]),
        'api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]),
    ]);
    $this->actingAs($this->cashier)->postJson(route('profile.telegram.check'))->assertJsonPath('ok', false);
    $this->actingAs($this->cashier)->postJson(route('profile.telegram.check'))->assertJsonPath('ok', true);
    expect($this->cashier->fresh()->telegram_chat_id)->toBe('9001');

    $this->actingAs($this->cashier)->postJson(route('profile.notify.test'))->assertJsonPath('ok', true);
});

it('cài giờ gửi: kiểm tra dữ liệu; tắt thông báo khi tạo dữ liệu mẫu', function () {
    $this->actingAs($this->admin)->put(route('notify-settings.options'), [
        'appointment_digest' => '7h', 'appointment_before' => 30, 'package_expiring_time' => '08:00',
        'package_expiring_days' => 0, 'daily_summary' => '21:00', 'sale_min_total' => 0,
    ])->assertSessionHasErrors(['appointment_digest', 'package_expiring_days']);
    $this->actingAs($this->cashier)->put(route('notify-settings.options'), [])->assertForbidden();

    Notifier::$muted = true;
    neSell([['type' => 'product', 'id' => neProduct(50000)->id, 'qty' => 1]], 0, $this->customer->id);
    expect(AppNotification::count())->toBe(0)->and(NotificationDelivery::count())->toBe(0);
});

it('pos:demo không gửi thông báo, chạy xong thì thông báo bật lại', function () {
    neGroupOn();
    $this->artisan('pos:demo', ['--password' => 'demo-123', '--days' => 1])->assertSuccessful();
    expect(AppNotification::count())->toBe(0)->and(NotificationDelivery::count())->toBe(0)
        ->and(Notifier::$muted)->toBeFalse();

    neSell([['type' => 'product', 'id' => neProduct(20000)->id, 'qty' => 1]]);
    expect(NotificationDelivery::where('type', 'sale.created')->count())->toBe(1);
});
