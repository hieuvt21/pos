<?php

use App\Models\User;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Models\NotificationDelivery;
use App\Modules\Core\Support\MailSender;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\NotifyChannels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const NS_TOKEN = '123456789:AAHabcdefghijklmnopqrstuvwxyz0123456';

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->cashier = User::factory()->create();
    $this->cashier->assignRole('cashier');
    $this->withoutDefer();
    $this->mails = [];
    MailSender::$fake = function (array $cfg, array $to, string $subject, string $html) {
        $this->mails[] = compact('cfg', 'to', 'subject', 'html');
    };
});

afterEach(function () {
    MailSender::$fake = null;
});

function nsTelegramOn(): void
{
    test()->actingAs(test()->admin)->put(route('notify-settings.telegram'), [
        'enabled' => true, 'token' => NS_TOKEN, 'chat_id' => '-1001234567890', 'chat_title' => 'Nhóm cửa hàng',
    ])->assertSessionHasNoErrors();
}

function nsEmailOn(array $extra = []): void
{
    test()->actingAs(test()->admin)->put(route('notify-settings.email'), [
        'enabled' => true, 'host' => 'smtp.gmail.com', 'port' => 587, 'username' => 'CuaHang@gmail.com',
        'password' => 'abcd efgh ijkl mnop', 'from_name' => 'Cửa hàng', 'to' => 'chu@gmail.com, quanly@gmail.com',
    ] + $extra)->assertSessionHasNoErrors();
}

it('chỉ người có quyền cài đặt mới vào được trang; trang không trả mã bí mật', function () {
    $this->actingAs($this->cashier)->get(route('notify-settings.edit'))->assertForbidden();

    nsTelegramOn();
    nsEmailOn();

    $page = $this->actingAs($this->admin)->get(route('notify-settings.edit'))->assertOk();
    $page->assertInertia(fn ($p) => $p->component('NotifySettings/Edit', false)
        ->where('telegram.has_token', true)
        ->where('telegram.chat_id', '-1001234567890')
        ->where('email.has_password', true)
        ->where('email.username', 'cuahang@gmail.com')
        ->where('email.to', 'chu@gmail.com, quanly@gmail.com')
        ->where('ready.telegram', true)
        ->missing('telegram.token')
        ->missing('email.password')
        ->where('types', fn ($types) => collect($types)->firstWhere('key', 'attendance')['route'] === ['app' => true, 'telegram' => false, 'email' => false]
            // loại có mặc định riêng: đơn hàng mới không ghi chuông, gửi nhóm Telegram
            && collect($types)->firstWhere('key', 'sale.created')['route'] === ['app' => false, 'telegram' => true, 'email' => false])
        ->where('options.appointment_digest', '07:00')
        ->where('cron.url', fn ($url) => str_contains($url, '/cron/notify/')));

    expect($page->getContent())->not->toContain(NS_TOKEN)->not->toContain('abcdefghijklmnop');
    // Mã lưu dạng mã hóa; mật khẩu ứng dụng Gmail bỏ khoảng trắng
    $config = NotifyChannels::config();
    expect($config['telegram']['token'])->not->toBe(NS_TOKEN)
        ->and(NotifyChannels::decrypt($config['telegram']['token']))->toBe(NS_TOKEN)
        ->and(NotifyChannels::decrypt($config['email']['password']))->toBe('abcdefghijklmnop');
});

it('lưu lại để trống mã bot / mật khẩu thì giữ mã cũ; bật mà chưa từng nhập thì báo lỗi', function () {
    $this->actingAs($this->admin)->put(route('notify-settings.telegram'), ['enabled' => true, 'chat_id' => '-100123'])
        ->assertSessionHasErrors('token');
    $this->actingAs($this->admin)->put(route('notify-settings.telegram'), ['enabled' => true, 'token' => 'sai', 'chat_id' => 'abc'])
        ->assertSessionHasErrors(['token', 'chat_id']);

    nsTelegramOn();
    $this->actingAs($this->admin)->put(route('notify-settings.telegram'), ['enabled' => true, 'token' => '', 'chat_id' => '-100999'])
        ->assertSessionHasNoErrors();
    $config = NotifyChannels::config();
    expect(NotifyChannels::decrypt($config['telegram']['token']))->toBe(NS_TOKEN)->and($config['telegram']['chat_id'])->toBe('-100999');

    $this->actingAs($this->admin)->put(route('notify-settings.email'), [
        'enabled' => true, 'host' => 'smtp.gmail.com', 'port' => 587, 'username' => 'a@gmail.com', 'to' => 'khong-phai-email',
    ])->assertSessionHasErrors('to');
    $this->actingAs($this->admin)->put(route('notify-settings.email'), [
        'enabled' => true, 'host' => 'smtp.gmail.com', 'port' => 587, 'username' => 'a@gmail.com',
    ])->assertSessionHasErrors('password');
    // Tắt kênh thì lưu được dù chưa có mật khẩu
    $this->actingAs($this->admin)->put(route('notify-settings.email'), [
        'enabled' => false, 'host' => 'smtp.gmail.com', 'port' => 587, 'username' => '',
    ])->assertSessionHasNoErrors();
});

it('loại thông báo chọn kênh: gửi Telegram + email một lần cho cửa hàng, App theo từng người', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
    nsTelegramOn();
    nsEmailOn();

    $this->actingAs($this->admin)->put(route('notify-settings.types'), [
        'types' => ['attendance' => ['app' => true, 'telegram' => true, 'email' => true], 'la' => ['app' => false]],
    ])->assertSessionHasNoErrors();
    // chỉ lưu loại có gửi lên và có khai báo
    expect(NotifyChannels::config()['types'])->toBe(['attendance' => ['app' => true, 'telegram' => true, 'email' => true]]);

    Notifier::send([$this->admin->id, $this->cashier->id], 'attendance', 'Lan vào ca', '08:00 · Tại <cửa hàng>', '/attendance/board');

    expect(AppNotification::count())->toBe(2)
        ->and(NotificationDelivery::where('status', 'sent')->pluck('channel')->sort()->values()->all())->toBe(['email', 'telegram']);

    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/bot'.NS_TOKEN.'/sendMessage')
        && $r['chat_id'] === '-1001234567890'
        && str_contains($r['text'], '<b>Lan vào ca</b>')
        && str_contains($r['text'], 'Tại &lt;cửa hàng&gt;')
        && str_contains($r['text'], url('/attendance/board')));
    expect($this->mails)->toHaveCount(1)
        ->and($this->mails[0]['to'])->toBe(['chu@gmail.com', 'quanly@gmail.com'])
        ->and($this->mails[0]['subject'])->toContain('Lan vào ca');

    // Loại chưa chỉnh: chỉ App; tắt App thì không ghi chuông
    Notifier::send([$this->admin->id], 'khac', 'Loại khác');
    expect(NotificationDelivery::count())->toBe(2);
    $this->actingAs($this->admin)->put(route('notify-settings.types'), [
        'types' => ['attendance' => ['app' => false, 'telegram' => true, 'email' => false]],
    ]);
    $before = AppNotification::count();
    Notifier::send([], 'attendance', 'Không ai nhận trong app');
    Notifier::send([$this->admin->id], 'attendance', 'Tắt App');
    expect(AppNotification::count())->toBe($before)
        ->and(NotificationDelivery::where('channel', 'telegram')->count())->toBe(3);
});

it('kênh tắt hoặc thiếu thông tin thì không gửi; lỗi gửi ghi nhật ký và Gửi lại được', function () {
    nsTelegramOn();
    $this->actingAs($this->admin)->put(route('notify-settings.types'), ['types' => ['attendance' => ['app' => true, 'telegram' => true, 'email' => true]]]);

    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)
        ->push(['ok' => true, 'result' => []])]);

    Notifier::send([$this->admin->id], 'attendance', 'Lan vào ca');
    $d = NotificationDelivery::sole(); // email chưa bật nên chỉ có Telegram
    expect($d->channel)->toBe('telegram')->and($d->status)->toBe('failed')
        ->and($d->error)->toContain('Không tìm thấy nhóm');
    expect(AppNotification::count())->toBe(1);

    $this->actingAs($this->cashier)->post(route('notify-settings.retry', $d))->assertForbidden();
    $this->actingAs($this->admin)->post(route('notify-settings.retry', $d))->assertSessionHas('success');
    expect($d->fresh()->status)->toBe('sent')->and($d->fresh()->attempts)->toBe(2);
    $this->actingAs($this->admin)->post(route('notify-settings.retry', $d))->assertSessionHas('error');
});

it('nhóm Telegram nâng lên siêu nhóm: gửi lại vào mã mới và lưu mã mới', function () {
    nsTelegramOn();
    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(['ok' => false, 'description' => 'group chat was upgraded to a supergroup chat', 'parameters' => ['migrate_to_chat_id' => -1009998887776]], 400)
        ->push(['ok' => true, 'result' => []])]);

    NotifyChannels::sendTo('telegram', 'Xin chào', null, null);
    expect(NotifyChannels::config()['telegram']['chat_id'])->toBe('-1009998887776');
});

it('gửi thử dùng thông tin trên form (chưa lưu) và báo lỗi tiếng Việt', function () {
    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(['ok' => true, 'result' => []])
        ->push(['ok' => false, 'description' => 'Unauthorized'], 401)]);

    $this->actingAs($this->admin)->postJson(route('notify-settings.test', 'telegram'), ['token' => NS_TOKEN, 'chat_id' => '-100123'])
        ->assertOk()->assertJsonPath('ok', true);
    $this->actingAs($this->admin)->postJson(route('notify-settings.test', 'telegram'), ['token' => NS_TOKEN, 'chat_id' => '-100123'])
        ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('message', 'Mã bot (token) không đúng.');
    $this->actingAs($this->admin)->postJson(route('notify-settings.test', 'telegram'), ['chat_id' => '-100123'])
        ->assertStatus(422)->assertJsonValidationErrors('token');
    expect(NotifyChannels::config()['telegram']['token'])->toBeNull();

    $this->actingAs($this->admin)->postJson(route('notify-settings.test', 'email'), [
        'host' => 'smtp.gmail.com', 'port' => 587, 'username' => 'a@gmail.com', 'password' => 'x', 'to' => '',
    ])->assertOk()->assertJsonPath('ok', true);
    expect($this->mails[0]['to'])->toBe(['a@gmail.com']);

    MailSender::$fake = fn () => throw new RuntimeException('Sai email hoặc mật khẩu.');
    $this->actingAs($this->admin)->postJson(route('notify-settings.test', 'email'), [
        'host' => 'smtp.gmail.com', 'port' => 587, 'username' => 'a@gmail.com', 'password' => 'x',
    ])->assertJsonPath('ok', false)->assertJsonPath('message', 'Sai email hoặc mật khẩu.');
});

it('tìm nhóm Telegram từ tin bot vừa nhận', function () {
    Http::fake([
        'api.telegram.org/*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'cuahang_bot']]),
        'api.telegram.org/*/getUpdates' => Http::response(['ok' => true, 'result' => [
            ['update_id' => 1, 'my_chat_member' => ['chat' => ['id' => -1001, 'title' => 'Nhóm cửa hàng', 'type' => 'supergroup']]],
            ['update_id' => 2, 'message' => ['chat' => ['id' => 55, 'first_name' => 'Hà', 'type' => 'private']]],
            ['update_id' => 3, 'message' => ['chat' => ['id' => -1001, 'title' => 'Nhóm cửa hàng', 'type' => 'supergroup']]],
        ]]),
    ]);

    $this->actingAs($this->admin)->postJson(route('notify-settings.telegram.chats'), ['token' => NS_TOKEN])
        ->assertOk()
        ->assertJsonPath('bot', 'cuahang_bot')
        ->assertJsonCount(2, 'chats')
        ->assertJsonPath('chats.0', ['id' => '-1001', 'title' => 'Nhóm cửa hàng', 'type' => 'Nhóm'])
        ->assertJsonPath('chats.1.type', 'Chat riêng');
});

it('module khai báo loại thông báo ở module.php', function () {
    expect(collect(app(ModuleRegistry::class)->notificationTypes())->pluck('key'))->toContain('attendance');
});
