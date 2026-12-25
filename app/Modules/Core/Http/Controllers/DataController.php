<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\DataException;
use App\Modules\Core\Support\Backup;
use App\Modules\Core\Support\DataWiper;
use App\Modules\Core\Support\DriveBackup;
use App\Modules\Core\Support\PasswordGate;
use App\Modules\Core\Support\UploadStores;
use App\Support\DemoData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Hệ thống → Dữ liệu: sao lưu, dọn ảnh cũ, dữ liệu mẫu, xóa dữ liệu. Chỉ quản trị viên (cổng `data.manage`, không phải quyền gán được).
 */
class DataController extends Controller
{
    /** Chữ phải gõ để xác nhận (không phân biệt hoa thường, có dấu hay không). */
    public const CONFIRM = 'XOA';

    public const CONFIRM_ALL = 'XOA TAT CA';

    /** Khóa mục "Tất cả". */
    public const ALL = 'all';

    public function __construct(private readonly DataWiper $wiper, private readonly UploadStores $stores) {}

    /** Mục không tính khi xét "web trống" để tạo dữ liệu mẫu. */
    private const NOT_DATA = ['notifications'];

    /** Trang Hệ thống → Dữ liệu (quyết định #126). */
    public function index(): Response
    {
        return Inertia::render('Data/Index', ['data' => self::props($this->wiper, $this->stores)]);
    }

    /** Dữ liệu cho phần Sao lưu, Ảnh cũ, Dữ liệu mẫu, Xóa dữ liệu. */
    public static function props(DataWiper $wiper, UploadStores $stores): array
    {
        $drive = DriveBackup::config();
        $sets = $wiper->overview();

        return [
            'sets' => $sets,
            'stores' => $stores->overview(),
            'demo' => [
                'accounts' => DemoData::accounts(),
                'blockers' => self::blockers($sets),
                'days' => DemoData::DAYS,
                'defaultDays' => DemoData::DEFAULT_DAYS,
            ],
            'history' => $wiper->history(),
            'backups' => array_map(fn (array $b) => $b + ['sent_at' => $drive['sent'][$b['name']] ?? null, 'stores' => Backup::stores($b['name'])], Backup::all()),
            'keep' => Backup::KEEP,
            'drive' => ['url' => $drive['url'], 'folder' => $drive['folder'], 'script' => DriveBackup::script()],
            'confirm' => ['some' => self::CONFIRM, 'all' => self::CONFIRM_ALL],
        ];
    }

    /** Tạo bản sao lưu. `stores` = các kho ảnh kèm theo (mặc định không kèm, quyết định #151). */
    public function backup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'stores' => ['nullable', 'array'],
            'stores.*' => ['string', Rule::in(array_keys($this->stores->all()))],
        ], ['stores*' => 'Lựa chọn không hợp lệ, tải lại trang rồi thử lại.']);

        return $this->exclusive(function () use ($data) {
            try {
                Backup::create(Backup::MANUAL, $data['stores'] ?? []);
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', $e instanceof DataException ? $e->getMessage() : 'Không tạo được bản sao lưu. Thử lại sau ít phút.');
            }

            return back()->with('success', 'Đã tạo bản sao lưu.');
        });
    }

    public function download(string $file): BinaryFileResponse
    {
        $path = Backup::path($file);
        abort_unless($path !== null, 404);

        return response()->download($path, $file, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private']);
    }

    public function destroyBackup(string $file): RedirectResponse
    {
        Backup::delete($file);

        return back()->with('success', 'Đã xóa bản sao lưu.');
    }

    /** Gửi một phần của bản sao lưu lên Drive; giao diện gọi lần lượt từng phần để không vướng giới hạn thời gian của hosting. */
    public function sendToDrive(Request $request, string $file): JsonResponse
    {
        $path = Backup::path($file);
        abort_unless($path !== null, 404);

        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        $tmp = null;
        try {
            $parts = Backup::parts($path);
            $total = count($parts);
            $index = min(max(0, $request->integer('part')), $total - 1);
            $name = $file;
            if ($total > 1) {
                $tmp = Backup::extractPart($path, $parts[$index]);
                $name = Str::replaceLast('.zip', '-phan-'.($index + 1).'-tren-'.$total.'.zip', $file);
            }
            DriveBackup::upload($name, $tmp ?? $path);

            $done = $index + 1 >= $total;
            if ($done) {
                DriveBackup::markSent($file);
            }

            return response()->json(['ok' => true, 'sent' => $index + 1, 'total' => $total, 'done' => $done]);
        } catch (DataException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        } finally {
            if ($tmp) {
                File::delete($tmp);
            }
        }
    }

    public function connectDrive(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:300', 'regex:'.DriveBackup::URL_PATTERN],
        ], [
            'url.required' => 'Dán đường dẫn ứng dụng web vào đây.',
            'url.regex' => 'Đường dẫn phải có dạng https://script.google.com/macros/s/…/exec',
            'url.max' => 'Đường dẫn quá dài.',
        ]);

        try {
            DriveBackup::connect($data['url']);
        } catch (DataException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        return back()->with('success', 'Đã kết nối Google Drive.');
    }

    public function disconnectDrive(): RedirectResponse
    {
        DriveBackup::disconnect();

        return back()->with('success', 'Đã ngắt kết nối Google Drive.');
    }

    /** Xóa ảnh cũ của một kho (quyết định #150): trước ngày `before`, không tính chính ngày đó. Không tự sao lưu, giao diện đã nói rõ. */
    public function cleanUploads(Request $request, string $store): RedirectResponse
    {
        abort_unless(isset($this->stores->all()[$store]), 404);
        $data = $request->validate(['before' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']], [
            'before.required' => 'Chọn ngày.',
            'before.date_format' => 'Ngày không hợp lệ.',
            'before.before_or_equal' => 'Chỉ chọn được ngày từ hôm nay trở về trước.',
        ]);

        return $this->exclusive(function () use ($request, $store, $data) {
            self::longTask();
            try {
                $done = $this->stores->clean($store, $data['before'], $request->user());
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'Chưa xóa được ảnh. Thử lại sau ít phút.');
            }

            if ($done['left'] > 0) {
                return back()->with('error', "Đã xóa {$done['count']} ảnh, còn {$done['left']} ảnh máy chủ chưa cho xóa. Thử lại sau ít phút.");
            }

            return back()->with('success', $done['count'] > 0
                ? "Đã xóa {$done['count']} ảnh, giải phóng ".UploadStores::sizeText($done['bytes']).'.'
                : 'Không có ảnh nào cũ hơn mốc này.');
        });
    }

    /** Xóa dữ liệu: kiểm tra chữ xác nhận + mật khẩu, tự sao lưu (lỗi thì dừng), rồi mới xóa. */
    public function wipe(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['string', 'distinct', Rule::in([self::ALL, ...$this->wiper->selectable()])],
            'confirm' => ['required', 'string', 'max:30'],
        ], [
            'items.required' => 'Chọn ít nhất một mục.',
            'items.*' => 'Mục không hợp lệ, tải lại trang rồi thử lại.',
            'confirm.required' => 'Gõ chữ xác nhận.',
        ]);

        $all = in_array(self::ALL, $data['items'], true);
        $this->checkWord($data['confirm'], $all ? self::CONFIRM_ALL : self::CONFIRM);
        PasswordGate::check($request, $request->input('password'));

        return $this->exclusive(function () use ($request, $data, $all) {
            $user = $request->user();

            try {
                $backup = $this->backupBefore($all ? array_keys($this->wiper->sets()) : $data['items']);
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'Chưa xóa gì cả: không tạo được bản sao lưu. '.($e instanceof DataException ? $e->getMessage() : ''));
            }

            try {
                if (! $all) {
                    $this->wiper->wipe($data['items'], $user, $backup);

                    return back()->with('success', 'Đã xóa dữ liệu. Bản sao lưu trước khi xóa nằm ở phần Sao lưu.');
                }
                $this->wiper->reset($user, $backup);
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'Chưa xóa gì cả: có lỗi xảy ra (có thể đang có người thao tác). Thử lại sau ít phút.');
            }

            // Tài khoản cũ không còn: thoát máy này, đăng nhập lại bằng tài khoản admin mới
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'App đã về trạng thái ban đầu. Đăng nhập bằng tên "admin" và mật khẩu bạn vừa dùng để xác nhận.');
        });
    }

    /**
     * Tạo dữ liệu mẫu (quyết định #125): chỉ khi web trống (không lẫn dữ liệu thật) và chưa có tài khoản mẫu.
     * Hỏi mật khẩu của người đang thao tác; đặt mật khẩu chung cho 5 tài khoản mẫu.
     */
    public function createDemo(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'days' => ['required', 'integer', Rule::in(DemoData::DAYS)],
            'demo_password' => ['required', 'string', 'min:6', 'max:100'],
            'attendance' => ['boolean'],
        ], [
            'days.*' => 'Chọn số ngày có hóa đơn.',
            'demo_password.required' => 'Đặt mật khẩu cho các tài khoản mẫu.',
            'demo_password.min' => 'Mật khẩu tối thiểu 6 ký tự.',
            'demo_password.max' => 'Mật khẩu tối đa 100 ký tự.',
        ]);
        PasswordGate::check($request, $request->input('password'));

        return $this->exclusive(function () use ($request, $data) {
            if (DemoData::exists()) {
                return back()->with('error', 'Đang có tài khoản mẫu. Bấm Xóa dữ liệu mẫu trước rồi tạo lại.');
            }
            if ($blockers = self::blockers($this->wiper->overview())) {
                return back()->with('error', 'Web đang có dữ liệu ('.implode(', ', $blockers).'). Chỉ tạo dữ liệu mẫu khi web trống.');
            }

            self::longTask();
            try {
                $done = DemoData::create($data['demo_password'], (int) $data['days'], (bool) ($data['attendance'] ?? true));
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'Chưa tạo được dữ liệu mẫu (đã hoàn tác, web vẫn trống). Thử lại sau ít phút.');
            } finally {
                rescue(fn () => Cache::flush()); // huy hiệu, báo cáo, quyền đang nhớ
            }
            $this->wiper->note("Tạo dữ liệu mẫu ({$data['days']} ngày, {$done['sales']} hóa đơn)", $request->user());

            return back()->with('success', "Đã tạo dữ liệu mẫu: {$done['sales']} hóa đơn trong {$data['days']} ngày. Đăng nhập thử bằng các tài khoản demo.");
        });
    }

    /** Xóa dữ liệu mẫu: chữ xác nhận + mật khẩu, tự sao lưu trước (lỗi thì dừng). Xem `DataWiper::clearDemo`. */
    public function wipeDemo(Request $request): RedirectResponse
    {
        $data = $request->validate(['confirm' => ['required', 'string', 'max:30']], ['confirm.required' => 'Gõ chữ xác nhận.']);
        $this->checkWord($data['confirm'], self::CONFIRM);
        PasswordGate::check($request, $request->input('password'));

        return $this->exclusive(function () use ($request) {
            if (! DemoData::exists()) {
                return back()->with('error', 'Không còn tài khoản mẫu nào. Muốn xóa dữ liệu thì dùng phần Xóa dữ liệu.');
            }
            self::longTask();
            try {
                $backup = $this->backupBefore($this->wiper->selectable());
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'Chưa xóa gì cả: không tạo được bản sao lưu. '.($e instanceof DataException ? $e->getMessage() : ''));
            }

            try {
                $this->wiper->clearDemo(array_keys(DemoData::ACCOUNTS), $request->user(), $backup);
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'Chưa xóa gì cả: có lỗi xảy ra (có thể đang có người thao tác). Thử lại sau ít phút.');
            }

            return back()->with('success', 'Đã xóa dữ liệu mẫu. Bản sao lưu trước khi xóa nằm ở phần Sao lưu.');
        });
    }

    /** Sao lưu trước khi xóa các mục này: ảnh nào sắp mất thì phải có trong bản sao lưu. @param list<string> $items */
    private function backupBefore(array $items): string
    {
        return Backup::create(Backup::BEFORE_WIPE, $this->stores->lostWith($this->wiper->expand($items)));
    }

    /**
     * Mục đang có dữ liệu (dạng "27 khách hàng"); rỗng = web trống, tạo được dữ liệu mẫu.
     *
     * @param  list<array{key: string, counts: list<array{label: string, value: int}>}>  $sets
     * @return list<string>
     */
    private static function blockers(array $sets): array
    {
        $out = [];
        foreach ($sets as $set) {
            if (in_array($set['key'], self::NOT_DATA, true)) {
                continue;
            }
            foreach ($set['counts'] as $c) {
                if ($c['value'] > 0) {
                    $out[] = number_format($c['value'], 0, ',', '.').' '.$c['label'];
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** Chữ xác nhận: không phân biệt hoa thường, có dấu hay không. */
    private function checkWord(string $typed, string $word): void
    {
        if (Str::upper(Str::squish(Str::ascii($typed))) !== $word) {
            throw ValidationException::withMessages(['confirm' => "Gõ đúng chữ {$word} để xác nhận."]);
        }
    }

    /** Việc lâu (tạo / xóa hàng trăm chứng từ): nới giới hạn thời gian, người dùng đóng trang vẫn chạy cho xong. */
    private static function longTask(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        ignore_user_abort(true);
    }

    /** Mỗi lúc chỉ một việc sao lưu / xóa / tạo mẫu (bấm đúp, hai máy cùng bấm). */
    private function exclusive(callable $work): RedirectResponse
    {
        $lock = Cache::lock('app-data', 600);
        if (! $lock->get()) {
            return back()->with('error', 'Đang sao lưu hoặc xóa dữ liệu ở nơi khác. Đợi ít phút rồi thử lại.');
        }

        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
