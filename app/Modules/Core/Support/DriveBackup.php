<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Exceptions\DataException;
use App\Modules\Core\Models\Setting;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Gửi bản sao lưu lên Google Drive của cửa hàng qua một đoạn Google Apps Script do chủ cửa hàng tự dán và triển khai
 * (không cần Google Cloud, thẻ thanh toán hay thư viện). Đoạn mã chỉ biết tạo file trong thư mục FOLDER và chỉ nhận
 * yêu cầu có đúng khóa. Khóa sinh từ APP_KEY nên không phải lưu, "Xóa tất cả" xong chỉ cần dán lại đường dẫn.
 */
final class DriveBackup
{
    public const FOLDER = 'Sao lưu POS';

    /** Chỉ gọi đúng địa chỉ ứng dụng web của Apps Script (tài khoản thường và Google Workspace). */
    public const URL_PATTERN = '#^https://script\.google\.com/(?:a/macros/[a-z0-9.-]+|macros)/s/[A-Za-z0-9_-]{20,}/exec$#D';

    private const SETTING = 'backup_drive';

    /** @return array{url: ?string, folder: ?string, sent: array<string, string>} */
    public static function config(): array
    {
        return Setting::json(self::SETTING, ['url' => null, 'folder' => null, 'sent' => []]);
    }

    public static function connect(string $url): void
    {
        $reply = self::call($url, ['action' => 'ping']);
        Setting::putJson(self::SETTING, ['url' => $url, 'folder' => self::folderUrl($reply)] + self::config());
    }

    public static function disconnect(): void
    {
        Setting::putJson(self::SETTING, ['url' => null, 'folder' => null] + self::config());
    }

    /** Gửi một file. Gửi lại cùng tên + dung lượng thì đoạn mã bỏ qua, không tạo bản trùng. */
    public static function upload(string $name, string $path): void
    {
        $url = self::config()['url'] ?? throw new DataException('Chưa kết nối Google Drive.');
        $size = (int) filesize($path);

        $reply = self::call($url, [
            'action' => 'upload',
            'name' => $name,
            'size' => $size,
            'data' => base64_encode((string) file_get_contents($path)),
        ]);

        if ((int) ($reply['size'] ?? -1) !== $size) {
            throw new DataException('Google Drive nhận file không đủ, bấm gửi lại.');
        }
    }

    /** Đánh dấu bản sao lưu đã lên Drive; bỏ dấu của các bản không còn trên máy chủ. */
    public static function markSent(string $name): void
    {
        $config = self::config();
        $config['sent'][$name] = now()->toIso8601String();
        $config['sent'] = array_intersect_key($config['sent'], array_flip(array_column(Backup::all(), 'name')));
        Setting::putJson(self::SETTING, $config);
    }

    /** Đoạn mã để dán vào script.google.com. */
    public static function script(): string
    {
        $key = self::key();
        $folder = self::FOLDER;

        return <<<JS
        // Nhận bản sao lưu từ app POS và lưu vào thư mục "{$folder}" trên Google Drive của bạn.
        const KEY = '{$key}'; // giữ kín, không gửi cho người khác
        const FOLDER = '{$folder}';

        function doPost(e) {
          try {
            const d = JSON.parse(e.postData.contents);
            if (d.key !== KEY) return reply({ ok: false, message: 'Sai khóa. Chép lại đoạn mã mới nhất trong app.' });

            const found = DriveApp.getFoldersByName(FOLDER);
            const folder = found.hasNext() ? found.next() : DriveApp.createFolder(FOLDER);
            if (d.action !== 'upload') return reply({ ok: true, folder: folder.getUrl() });

            const same = folder.getFilesByName(d.name);
            while (same.hasNext()) {
              const old = same.next();
              if (old.getSize() === d.size) return reply({ ok: true, folder: folder.getUrl(), size: old.getSize() });
            }
            const blob = Utilities.newBlob(Utilities.base64Decode(d.data), 'application/zip', d.name);
            const file = folder.createFile(blob);
            return reply({ ok: true, folder: folder.getUrl(), size: file.getSize() });
          } catch (err) {
            return reply({ ok: false, message: String(err) });
          }
        }

        function reply(data) {
          return ContentService.createTextOutput(JSON.stringify(data)).setMimeType(ContentService.MimeType.JSON);
        }

        JS;
    }

    private static function key(): string
    {
        return hash_hmac('sha256', 'google-drive-backup', (string) config('app.key'));
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function call(string $url, array $data): array
    {
        if (preg_match(self::URL_PATTERN, $url) !== 1) {
            throw new DataException('Đường dẫn phải có dạng https://script.google.com/macros/s/…/exec');
        }

        try {
            // Apps Script trả lời bằng chuyển hướng 302 sang googleusercontent.com, đọc bằng GET (mặc định của Guzzle)
            $response = Http::timeout(120)->connectTimeout(10)
                ->withOptions(['allow_redirects' => ['max' => 5, 'protocols' => ['https']]])
                ->post($url, ['key' => self::key()] + $data);
            $reply = $response->successful() ? $response->json() : null;
        } catch (Throwable $e) {
            report($e);
            throw new DataException('Không kết nối được tới Google. Kiểm tra mạng rồi thử lại.');
        }

        if (! is_array($reply) || ! isset($reply['ok'])) {
            throw new DataException('Google không trả lời đúng. Kiểm tra lại bước Triển khai: ai có quyền truy cập phải chọn "Bất kỳ ai" (Anyone), và đã bấm cho phép truy cập Drive.');
        }
        if (! $reply['ok']) {
            throw new DataException('Google Drive báo lỗi: '.mb_substr((string) ($reply['message'] ?? 'không rõ'), 0, 200));
        }

        return $reply;
    }

    private static function folderUrl(array $reply): ?string
    {
        $url = (string) ($reply['folder'] ?? '');

        return str_starts_with($url, 'https://drive.google.com/') ? $url : null;
    }
}
