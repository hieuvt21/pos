<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\DataException;
use App\Modules\Core\Support\Backup;
use App\Modules\Core\Support\DataWiper;
use App\Modules\Core\Support\DriveBackup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Hệ thống → Cài đặt app: sao lưu và xóa dữ liệu. Chỉ quản trị viên (cổng `data.manage`, không phải quyền gán được).
 */
class DataController extends Controller
{
    /** Chữ phải gõ để xác nhận (không phân biệt hoa thường, có dấu hay không). */
    public const CONFIRM = 'XOA';

    public const CONFIRM_ALL = 'XOA TAT CA';

    /** Khóa mục "Tất cả". */
    public const ALL = 'all';

    public function __construct(private readonly DataWiper $wiper) {}

    /** Dữ liệu cho phần Sao lưu & Xóa dữ liệu ở trang Cài đặt app. */
    public static function props(DataWiper $wiper): array
    {
        $drive = DriveBackup::config();

        return [
            'sets' => $wiper->overview(),
            'history' => $wiper->history(),
            'backups' => array_map(fn (array $b) => $b + ['sent_at' => $drive['sent'][$b['name']] ?? null], Backup::all()),
            'keep' => Backup::KEEP,
            'drive' => ['url' => $drive['url'], 'folder' => $drive['folder'], 'script' => DriveBackup::script()],
            'confirm' => ['some' => self::CONFIRM, 'all' => self::CONFIRM_ALL],
        ];
    }

    public function backup(): RedirectResponse
    {
        return $this->exclusive(function () {
            try {
                Backup::create();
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

    /** Xóa dữ liệu: kiểm tra chữ xác nhận + mật khẩu, tự sao lưu (lỗi thì dừng), rồi mới xóa. */
    public function wipe(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['string', 'distinct', Rule::in([self::ALL, ...$this->wiper->selectable()])],
            'confirm' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'current_password'],
        ], [
            'items.required' => 'Chọn ít nhất một mục.',
            'items.*' => 'Mục không hợp lệ, tải lại trang rồi thử lại.',
            'confirm.required' => 'Gõ chữ xác nhận.',
            'password.required' => 'Nhập mật khẩu của bạn.',
            'password.current_password' => 'Mật khẩu không đúng.',
        ]);

        $all = in_array(self::ALL, $data['items'], true);
        $word = $all ? self::CONFIRM_ALL : self::CONFIRM;
        if (Str::upper(Str::squish(Str::ascii($data['confirm']))) !== $word) {
            throw ValidationException::withMessages(['confirm' => "Gõ đúng chữ {$word} để xác nhận."]);
        }

        return $this->exclusive(function () use ($request, $data, $all) {
            $user = $request->user();

            try {
                $backup = Backup::create(Backup::BEFORE_WIPE);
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

    /** Mỗi lúc chỉ một việc sao lưu / xóa (bấm đúp, hai máy cùng bấm). */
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
