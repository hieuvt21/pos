<?php

use App\Models\User;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Models\PushSubscription;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->user = User::factory()->create();
    $this->other = User::factory()->create();
});

/** Giả lập trình duyệt: cặp khóa P-256 + auth secret như PushManager.subscribe() trả về. */
function tbBrowserKeys(): array
{
    $key = WebPush::newKey();

    return ['key' => $key, 'p256dh' => WebPush::b64(WebPush::rawPublic($key)), 'auth' => WebPush::b64(random_bytes(16))];
}

/** Giải mã như trình duyệt (RFC 8291) để kiểm tra nội dung đã mã hóa đúng. */
function tbDecrypt(string $body, array $browser): string
{
    $salt = substr($body, 0, 16);
    $idLen = ord($body[20]);
    $serverPublic = substr($body, 21, $idLen);
    $cipher = substr($body, 21 + $idLen);
    $uaPublic = WebPush::b64d($browser['p256dh']);

    $shared = openssl_pkey_derive(WebPush::publicKeyFromRaw($serverPublic), $browser['key'], 32);
    $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$uaPublic.$serverPublic, WebPush::b64d($browser['auth']));
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($cipher, -16));

    return rtrim((string) $plain, "\x02\0");
}

it('chuông thông báo: mỗi người chỉ thấy của mình, đếm chưa đọc, đánh dấu đã đọc', function () {
    Notifier::send([$this->user->id], 'test', 'Xin chào', 'Nội dung', '/dashboard');
    Notifier::send([$this->other->id], 'test', 'Của người khác');

    $this->getJson(route('notifications.feed'))->assertUnauthorized();
    $this->actingAs($this->user)->getJson(route('notifications.feed'))
        ->assertOk()->assertJsonPath('unread', 1)->assertJsonCount(1, 'items')->assertJsonPath('items.0.title', 'Xin chào');

    $this->actingAs($this->user)->postJson(route('notifications.read'))->assertOk();
    expect(AppNotification::where('user_id', $this->user->id)->whereNull('read_at')->count())->toBe(0)
        ->and(AppNotification::where('user_id', $this->other->id)->whereNull('read_at')->count())->toBe(1);
});

it('mở trong app Chấm công: chuông chỉ có thông báo chấm công, đánh dấu đã đọc cũng chỉ các thông báo đó', function () {
    Notifier::send([$this->user->id], 'attendance', 'Lan đã chấm công');
    Notifier::send([$this->user->id], 'attendance.request', 'Lan xin sửa giờ');
    Notifier::send([$this->user->id], 'test', 'Tin khác');

    $this->actingAs($this->user)->getJson(route('notifications.feed', ['pwa' => 'attendance']))
        ->assertOk()->assertJsonPath('unread', 2)->assertJsonCount(2, 'items')
        ->assertJsonPath('items.0.title', 'Lan xin sửa giờ')->assertJsonPath('items.1.title', 'Lan đã chấm công');
    // app không có hoặc không khai loại thông báo: như bình thường
    $this->actingAs($this->user)->getJson(route('notifications.feed', ['pwa' => 'khong-co']))->assertJsonPath('unread', 3);

    $this->actingAs($this->user)->postJson(route('notifications.read'), ['app' => 'attendance'])->assertOk();
    expect(AppNotification::where('user_id', $this->user->id)->whereNull('read_at')->pluck('type')->all())->toBe(['test']);
});

it('đăng ký / hủy nhận thông báo đẩy theo máy; cùng máy đổi tài khoản thì chuyển sang người mới', function () {
    $sub = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'BPk', 'auth' => 'xyz']];

    $this->actingAs($this->user)->postJson(route('notifications.push.subscribe'), $sub)->assertOk();
    $this->actingAs($this->other)->postJson(route('notifications.push.subscribe'), $sub)->assertOk();
    expect(PushSubscription::sole()->user_id)->toBe($this->other->id);

    $this->actingAs($this->user)->postJson(route('notifications.push.subscribe'), ['endpoint' => 'http://x.test', 'keys' => []])
        ->assertStatus(422);

    $this->actingAs($this->other)->deleteJson(route('notifications.push.unsubscribe'), ['endpoint' => $sub['endpoint']])->assertOk();
    expect(PushSubscription::count())->toBe(0);
});

it('khóa VAPID tạo một lần và dùng lại', function () {
    $key = WebPush::publicKey();
    expect(strlen(WebPush::b64d($key)))->toBe(65)->and(WebPush::publicKey())->toBe($key);
    $this->actingAs($this->user)->getJson(route('notifications.feed', ['key' => 1]))->assertJsonPath('push_key', $key);
});

it('mã hóa nội dung đẩy đúng chuẩn: trình duyệt giải mã được', function () {
    $browser = tbBrowserKeys();
    $body = WebPush::encrypt('{"title":"Lan vào ca"}', WebPush::b64d($browser['p256dh']), WebPush::b64d($browser['auth']));

    expect(tbDecrypt($body, $browser))->toBe('{"title":"Lan vào ca"}');
});

it('gửi đẩy kèm VAPID; máy đã hủy (410) thì xóa đăng ký', function () {
    $browser = tbBrowserKeys();
    PushSubscription::create(['user_id' => $this->user->id, 'endpoint_hash' => hash('sha256', 'https://push.example.com/ok'), 'endpoint' => 'https://push.example.com/ok', 'p256dh' => $browser['p256dh'], 'auth' => $browser['auth']]);
    PushSubscription::create(['user_id' => $this->user->id, 'endpoint_hash' => hash('sha256', 'https://push.example.com/gone'), 'endpoint' => 'https://push.example.com/gone', 'p256dh' => $browser['p256dh'], 'auth' => $browser['auth']]);

    Http::fake([
        'push.example.com/ok' => Http::response('', 201),
        'push.example.com/gone' => Http::response('', 410),
    ]);

    Notifier::push([$this->user->id], ['title' => 'Lan vào ca', 'body' => '07:58 · Tại cửa hàng', 'url' => '/attendance/board']);

    Http::assertSent(function (HttpRequest $req) use ($browser) {
        if ($req->url() !== 'https://push.example.com/ok') {
            return false;
        }
        [$jwtHead, $jwtClaims] = explode('.', explode(',', substr($req->header('Authorization')[0], 8))[0]);
        $claims = json_decode(WebPush::b64d($jwtClaims), true);

        return $req->header('Content-Encoding')[0] === 'aes128gcm'
            && str_contains($req->header('Authorization')[0], 'k='.WebPush::publicKey())
            && $claims['aud'] === 'https://push.example.com'
            && json_decode(tbDecrypt($req->body(), $browser), true)['title'] === 'Lan vào ca';
    });
    expect(PushSubscription::pluck('endpoint')->all())->toBe(['https://push.example.com/ok'])
        ->and(PushSubscription::sole()->last_used_at)->not->toBeNull();
});

it('manifest cho "Thêm vào màn hình chính"', function () {
    $this->get('/manifest.webmanifest')->assertOk()->assertJsonPath('display', 'standalone')->assertJsonPath('start_url', '/');
});

it('tắt thông báo qua app: không đẩy về máy, chuông vẫn ghi; Gửi thử vẫn đẩy', function () {
    $this->withoutDefer();
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $browser = tbBrowserKeys();
    PushSubscription::create(['user_id' => $admin->id, 'endpoint_hash' => 'a', 'endpoint' => 'https://push.example.com/a', 'p256dh' => $browser['p256dh'], 'auth' => $browser['auth']]);
    Http::fake(['push.example.com/*' => Http::response('', 201)]);

    $this->actingAs($this->user)->put(route('notify-settings.app'), ['enabled' => false])->assertForbidden();
    $this->actingAs($this->user)->postJson(route('notify-settings.app.test'))->assertForbidden();
    $this->actingAs($admin)->put(route('notify-settings.app'), ['enabled' => false])->assertSessionHasNoErrors();
    $this->get(route('notify-settings.edit'))->assertInertia(fn ($p) => $p->where('push.enabled', false));

    Notifier::send([$admin->id], 'test', 'Tin khi đang tắt');
    Http::assertNothingSent();
    $this->getJson(route('notifications.feed'))->assertJsonPath('push_enabled', false)->assertJsonPath('items.0.title', 'Tin khi đang tắt');

    $this->postJson(route('notify-settings.app.test'))->assertOk()->assertJsonPath('ok', true);
    Http::assertSentCount(1);

    $this->put(route('notify-settings.app'), ['enabled' => true]);
    Notifier::send([$admin->id], 'test', 'Tin khi đã bật');
    Http::assertSentCount(2);

    PushSubscription::query()->delete();
    $this->postJson(route('notify-settings.app.test'))->assertOk()->assertJsonPath('ok', false);
});

it('thông báo đẩy kèm biểu tượng của app đã cài trên máy đó', function () {
    $browser = tbBrowserKeys();
    $keys = ['p256dh' => $browser['p256dh'], 'auth' => $browser['auth']];
    Http::fake(['push.example.com/*' => Http::response('', 201)]);

    foreach (['cc' => 'attendance', 'chinh' => null, 'la' => 'khong-co'] as $device => $app) {
        $this->actingAs($this->user)->postJson(route('notifications.push.subscribe'), ['endpoint' => "https://push.example.com/$device", 'keys' => $keys, 'app' => $app])->assertOk();
    }
    expect(PushSubscription::pluck('app', 'endpoint')->all())->toBe([
        'https://push.example.com/cc' => 'attendance', 'https://push.example.com/chinh' => null, 'https://push.example.com/la' => null,
    ]);

    expect(Notifier::push([$this->user->id], ['title' => 'Thử']))->toBe(3);
    $icons = [];
    Http::assertSent(function (HttpRequest $req) use ($browser, &$icons) {
        $icons[basename($req->url())] = json_decode(tbDecrypt($req->body(), $browser), true);

        return true;
    });
    expect($icons['cc']['icon'])->toStartWith('/apps/attendance/icon-any-192.png')
        ->and($icons['cc']['badge'])->toStartWith('/apps/attendance/icon-badge-192.png')
        ->and($icons['chinh']['icon'])->toStartWith('/apps/main/icon-any-192.png');
    $this->get($icons['chinh']['badge'])->assertOk()->assertHeader('Content-Type', 'image/png');
});

it('app riêng trên Android chuyển từ đăng ký chung sang đăng ký của nó, không lấy của app chính', function () {
    $keys = ['p256dh' => tbBrowserKeys()['p256dh'], 'auth' => 'YWJjZGVmZ2hpamtsbW5vcA'];
    $save = fn (string $name, ?string $app, array $more = []) => $this->actingAs($this->user)
        ->postJson(route('notifications.push.subscribe'), ['endpoint' => "https://push.example.com/$name", 'keys' => $keys, 'app' => $app, 'device' => 'may-1', ...$more])->assertOk();
    $names = fn () => PushSubscription::orderBy('id')->get()->map(fn ($s) => basename($s->endpoint).':'.$s->app)->all();

    // Đăng ký chung của app Chấm công, hoặc chưa rõ app: chuyển
    foreach (['attendance', null] as $app) {
        PushSubscription::query()->delete();
        $save('chung', $app);
        $save('rieng', 'attendance', ['replaces' => 'https://push.example.com/chung'])->assertJsonPath('ok', true);
        expect($names())->toBe(['rieng:attendance']);
    }

    // Của app chính, hoặc của người khác: giữ nguyên, không lưu đăng ký mới
    PushSubscription::query()->delete();
    $save('chung', 'main');
    $save('rieng', 'attendance', ['replaces' => 'https://push.example.com/chung'])->assertJsonPath('ok', false);
    expect($names())->toBe(['chung:main']);
    PushSubscription::query()->update(['user_id' => $this->other->id, 'app' => null]);
    $save('rieng', 'attendance', ['replaces' => 'https://push.example.com/chung'])->assertJsonPath('ok', false);
    expect(PushSubscription::sole()->user_id)->toBe($this->other->id);
});

it('một máy cài cả hai app: mỗi thông báo chỉ báo một lần, đúng app', function () {
    $browser = tbBrowserKeys();
    Http::fake(['push.example.com/*' => Http::response('', 201)]);
    foreach ([['chinh', 'main', 'may-1'], ['cc', 'attendance', 'may-1'], ['cc2', 'attendance', 'may-2'], ['cu', null, null]] as [$name, $app, $device]) {
        PushSubscription::create(['user_id' => $this->user->id, 'endpoint_hash' => $name, 'endpoint' => "https://push.example.com/$name", 'p256dh' => $browser['p256dh'], 'auth' => $browser['auth'], 'app' => $app, 'device' => $device]);
    }
    $sent = function (?string $type): array {
        $before = Http::recorded()->count();
        Notifier::push([$this->user->id], ['title' => 'Thử'], type: $type);

        return Http::recorded()->slice($before)->map(fn ($r) => basename($r[0]->url()))->sort()->values()->all();
    };

    expect($sent('attendance.in'))->toBe(['cc', 'cc2', 'cu'])
        ->and($sent('sale.created'))->toBe(['cc2', 'chinh', 'cu']) // máy chỉ có app Chấm công vẫn nhận đủ
        ->and($sent(null))->toHaveCount(4); // Gửi thử: mọi app
});
