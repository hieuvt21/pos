<?php

namespace App\Modules\Core\Support;

use Illuminate\Support\Facades\Schema;

/**
 * Các bảng của app, đọc từ chính file migration (database/migrations + app/Modules/*).
 * Dùng cho sao lưu và "Xóa tất cả": chỉ đụng tới bảng do app tạo, không đụng bảng lạ nằm chung cơ sở dữ liệu.
 * Migration phải viết `Schema::create('ten_bang'`; test `DataWipeTest` báo lỗi nếu có bảng không tìm ra.
 */
final class AppTables
{
    /** Bảng phục vụ chạy app, không phải dữ liệu cửa hàng: sao lưu chỉ giữ cấu trúc. */
    public const RUNTIME = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];

    /** @return list<string> bảng đang có, bảng con đứng trước bảng cha (xóa theo thứ tự này không vướng khóa ngoại) */
    public static function all(): array
    {
        $names = array_values((array) config('permission.table_names', []));
        $files = [
            ...(glob(database_path('migrations').'/*.php') ?: []),
            ...(glob(app_path('Modules').'/*/Database/migrations/*.php') ?: []),
        ];
        foreach ($files as $file) {
            preg_match_all("/Schema::create\(\s*'([a-z0-9_]+)'/", (string) file_get_contents($file), $m);
            array_push($names, ...$m[1]);
        }

        $names = array_unique($names);
        sort($names);

        return self::childrenFirst(array_values(array_filter($names, fn (string $t) => Schema::hasTable($t))));
    }

    /**
     * @param  list<string>  $tables
     * @return list<string>
     */
    private static function childrenFirst(array $tables): array
    {
        $parents = [];
        foreach ($tables as $table) {
            $parents[$table] = array_diff(array_column(Schema::getForeignKeys($table), 'foreign_table'), [$table]);
        }

        $order = [];
        while ($parents !== []) {
            // Bảng không còn bảng nào (chưa xếp) trỏ tới
            $free = array_values(array_diff(array_keys($parents), ...array_values($parents)));
            if ($free === []) {
                throw new \LogicException('Khóa ngoại vòng tròn giữa các bảng: '.implode(', ', array_keys($parents)));
            }
            array_push($order, ...$free);
            $parents = array_diff_key($parents, array_flip($free));
        }

        return $order;
    }
}
