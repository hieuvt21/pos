<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Throwable;

/**
 * Xóa dữ liệu theo mục, hoặc đưa cả app về trạng thái mới cài (Hệ thống → Dữ liệu → Xóa dữ liệu).
 *
 * Mỗi module khai các mục của mình ở khóa `wipe` trong module.php:
 *   'wipe' => ['khoa_muc' => [
 *       'label' => 'Khách hàng', 'icon' => 'pi pi-users', 'order' => 10,
 *       'deletes' => 'Xóa những gì', 'keeps' => 'Giữ lại gì',
 *       'with' => ['customers'],          // mục này bị xóa kèm khi xóa một trong các mục kia
 *       'hidden' => true,                 // không có thẻ riêng, chỉ bị xóa kèm
 *       'handler' => CustomerWipe::class, // cài đặt Contracts\WipesData
 *   ]]
 * Module phụ thuộc khai `with` (vd. Gói của khách xóa kèm Khách hàng), nên module gốc không cần biết module kia.
 */
class DataWiper
{
    /** Tên nhật ký (bảng activity_log). */
    public const LOG = 'data';

    public function __construct(private readonly ModuleRegistry $registry) {}

    /**
     * Mọi mục theo thứ tự xóa: module phụ thuộc xóa trước module nó dùng, trong module theo thứ tự khai báo.
     *
     * @return array<string, array<string, mixed>>
     */
    public function sets(): array
    {
        $sets = [];
        foreach ($this->dependentsFirst() as $module) {
            foreach ($module['wipe'] ?? [] as $key => $def) {
                $sets[$key] = $def + ['icon' => 'pi pi-database', 'order' => 50, 'with' => [], 'hidden' => false, 'deletes' => null, 'keeps' => null];
            }
        }

        return $sets;
    }

    /**
     * Dữ liệu cho giao diện: mọi mục (kể cả mục ẩn) kèm số lượng riêng và các mục bị xóa kèm (`pulls`).
     *
     * @return list<array{key: string, label: string, icon: string, hidden: bool, deletes: ?string, keeps: ?string, pulls: list<string>, counts: list<array{label: string, value: int}>}>
     */
    public function overview(): array
    {
        $sets = $this->sets();
        $out = [];
        foreach ($sets as $key => $def) {
            $counts = [];
            foreach ($this->handler($def)->counts($key) as $label => $value) {
                $counts[] = ['label' => $label, 'value' => $value];
            }
            $out[] = [
                'key' => $key,
                'label' => $def['label'],
                'icon' => $def['icon'],
                'order' => $def['order'],
                'hidden' => $def['hidden'],
                'deletes' => $def['deletes'],
                'keeps' => $def['keeps'],
                'pulls' => array_values(array_diff($this->expand([$key]), [$key])),
                'counts' => $counts,
            ];
        }
        usort($out, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return $out;
    }

    /** Các mục người dùng chọn được. @return list<string> */
    public function selectable(): array
    {
        return array_keys(array_filter($this->sets(), fn (array $d) => ! $d['hidden']));
    }

    /**
     * Mục đã chọn + mọi mục xóa kèm, theo thứ tự xóa.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function expand(array $keys): array
    {
        $sets = $this->sets();
        $chosen = array_flip($keys);
        do {
            $before = count($chosen);
            foreach ($sets as $key => $def) {
                if (! isset($chosen[$key]) && array_intersect_key(array_flip($def['with']), $chosen) !== []) {
                    $chosen[$key] = true;
                }
            }
        } while (count($chosen) > $before);

        return array_values(array_filter(array_keys($sets), fn (string $key) => isset($chosen[$key])));
    }

    /** Xóa các mục đã chọn (một transaction: lỗi thì không mất gì). @param list<string> $keys */
    public function wipe(array $keys, User $user, string $backup): void
    {
        $sets = $this->sets();

        $images = DB::transaction(function () use ($keys, $sets, $user, $backup) {
            $images = [];
            foreach ($this->expand($keys) as $key) {
                array_push($images, ...$this->handler($sets[$key])->wipe($key));
            }
            $labels = array_map(fn (string $key) => $sets[$key]['label'], $keys);
            $this->log('Xóa dữ liệu: '.implode(', ', $labels), $user, $backup);

            return $images;
        });

        self::cleanUp($images);
    }

    /**
     * Xóa dữ liệu mẫu (quyết định #125): mọi mục dữ liệu (kể cả phần nhập thêm khi thử), các tài khoản mẫu và số thứ tự
     * chứng từ (hóa đơn thật lại bắt đầu từ số 1). Giữ cài đặt, vai trò và các tài khoản khác. Một transaction.
     *
     * @param  list<string>  $usernames  tài khoản mẫu
     */
    public function clearDemo(array $usernames, User $user, string $backup): void
    {
        $sets = $this->sets();

        $images = DB::transaction(function () use ($usernames, $sets, $user, $backup) {
            $images = [];
            foreach ($this->expand($this->selectable()) as $key) {
                array_push($images, ...$this->handler($sets[$key])->wipe($key));
            }
            foreach (User::whereIn('username', $usernames)->whereKeyNot($user->getKey())->get() as $demo) {
                $images[] = $demo->getRawOriginal('avatar');
                $demo->delete(); // khóa ngoại tới users đều cascade / null nên không vướng
            }
            DB::table('document_sequences')->delete();
            $this->log('Xóa dữ liệu mẫu', $user, $backup);

            return $images;
        });

        self::cleanUp($images);
    }

    /** Ghi một dòng vào lịch sử ở phần Xóa dữ liệu (vd. tạo dữ liệu mẫu). */
    public function note(string $text, User $user, ?string $backup = null): void
    {
        $this->log($text, $user, $backup);
    }

    /**
     * Xóa tất cả, đưa app về như mới cài: mọi bảng của app, mọi ảnh tải lên, cài đặt, vai trò đã chỉnh, tài khoản.
     * Còn đúng một tài khoản `admin`, giữ mật khẩu của người vừa xóa (không quay về admin/admin vì app nằm trên mạng).
     */
    public function reset(User $user, string $backup): void
    {
        $password = (string) $user->getAuthPassword();
        $images = Backup::uploads();

        try {
            DB::transaction(function () use ($user, $backup, $password) {
                foreach (AppTables::all() as $table) {
                    DB::table($table)->delete(); // không TRUNCATE: MySQL sẽ tự commit, lỗi giữa chừng không quay lại được
                }

                foreach ($this->registry->modules() as $module) {
                    if (isset($module['reset_defaults'])) {
                        ($module['reset_defaults'])();
                    }
                }

                // Tạo lại quyền, vai trò mặc định, tài khoản admin như lúc cài
                Artisan::call('pos:sync', ['--admin-password' => Str::random(40)]);
                DB::table('users')->where('username', 'admin')->update(['password' => $password, 'must_change_password' => false]);

                $this->log('Xóa tất cả (đưa app về ban đầu)', $user, $backup);
            });
        } catch (Throwable $e) {
            rescue(fn () => Cache::flush()); // quyền vừa tạo lại đã bị hoàn tác, đừng nhớ bản sai
            throw $e;
        }

        self::cleanUp($images);
    }

    /** Các lần xóa gần đây, mới nhất trước. @return list<array{id: int, text: string, by: ?string, at: ?string}> */
    public function history(int $limit = 5): array
    {
        return Activity::query()->where('log_name', self::LOG)->latest('id')->limit($limit)->get()
            ->map(fn (Activity $a) => [
                'id' => $a->id,
                'text' => $a->description,
                'by' => $a->getProperty('by'),
                'at' => $a->created_at?->toIso8601String(),
            ])->all();
    }

    private function log(string $text, User $user, ?string $backup): void
    {
        // Tên người xóa chụp lại ở properties: "Xóa tất cả" xóa luôn tài khoản đó
        Activity::create([
            'log_name' => self::LOG,
            'description' => $text,
            'properties' => ['by' => $user->name, 'username' => $user->getAttribute('username'), 'backup' => $backup],
        ]);
    }

    private function handler(array $def): WipesData
    {
        return app($def['handler']);
    }

    /**
     * Sau khi đã xóa xong trong cơ sở dữ liệu (lỗi ở đây chỉ ghi nhật ký, không báo là xóa hỏng):
     * bỏ ảnh và số liệu đang nhớ (huy hiệu, báo cáo, cài đặt). Chỉ xóa file nằm đúng trong public/uploads/<thư mục>/
     * hoặc storage/app/private/private-uploads/<thư mục>/ (`PrivateUpload`).
     *
     * @param  list<?string>  $paths
     */
    private static function cleanUp(array $paths): void
    {
        rescue(fn () => Cache::flush());

        PrivateUpload::delete($paths);
        foreach (array_unique(array_filter($paths)) as $path) {
            if (preg_match('#^uploads/(?:[a-z0-9_-]+/)+[a-z0-9_-][a-z0-9._-]*$#iD', $path) && is_file(public_path($path))) {
                @unlink(public_path($path));
            }
        }
    }

    /** Module phụ thuộc (depends_on) đứng trước module nó dùng. @return list<array<string, mixed>> */
    private function dependentsFirst(): array
    {
        $modules = $this->registry->modules();
        $seen = [];
        $order = []; // module được dùng đứng trước
        $visit = function (string $name) use (&$visit, &$seen, &$order, $modules) {
            if (isset($seen[$name]) || ! isset($modules[$name])) {
                return;
            }
            $seen[$name] = true;
            foreach ($modules[$name]['depends_on'] ?? [] as $parent) {
                $visit($parent);
            }
            $order[] = $modules[$name];
        };
        foreach (array_keys($modules) as $name) {
            $visit($name);
        }

        return array_reverse($order);
    }
}
