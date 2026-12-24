<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Sản phẩm ghép tách thành menu riêng: có nhóm quyền riêng và công tắc riêng ở Loại cửa hàng. Bản cài mới thì không có gì để chuyển. */
return new class extends Migration
{
    public function up(): void
    {
        $this->copyPermissions();
        $this->keepFeatureOn();
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', ['assembled_products.view', 'assembled_products.create', 'assembled_products.update', 'assembled_products.delete'])->delete();
    }

    /** Ai đang có quyền nào của Sản phẩm (qua vai trò hoặc cấp riêng) thì có luôn quyền đó của Sản phẩm ghép. */
    private function copyPermissions(): void
    {
        foreach (['view', 'create', 'update', 'delete'] as $action) {
            $old = DB::table('permissions')->where('name', "products.$action")->where('guard_name', 'web')->value('id');
            if (! $old) {
                continue; // chưa chạy pos:sync lần nào: lệnh đó sẽ tạo và gán theo vai trò mặc định
            }
            $name = ['name' => "assembled_products.$action", 'guard_name' => 'web'];
            DB::table('permissions')->insertOrIgnore($name + ['created_at' => now(), 'updated_at' => now()]);
            $new = DB::table('permissions')->where($name)->value('id');

            foreach (['role_has_permissions', 'model_has_permissions'] as $table) {
                $rows = DB::table($table)->where('permission_id', $old)->get()
                    ->map(fn (object $row) => ['permission_id' => $new] + (array) $row)->all();
                DB::table($table)->insertOrIgnore($rows);
            }
        }
    }

    /** Mẫu Spa tắt sản phẩm ghép. Cửa hàng Spa đã có sản phẩm ghép thì chuyển sang Tùy chỉnh để tính năng vẫn bật. */
    private function keepFeatureOn(): void
    {
        $saved = json_decode((string) DB::table('settings')->where('key', 'features')->value('value'), true);
        $saved = is_array($saved) ? $saved : [];
        if (isset($saved['assembled']) || ($saved['store_type'] ?? 'spa') !== 'spa'
            || ! DB::table('products')->where('is_assembled', true)->whereNull('deleted_at')->exists()) {
            return;
        }

        DB::table('settings')->updateOrInsert(['key' => 'features'], [
            'value' => json_encode(['store_type' => 'custom', 'assembled' => true] + $saved), 'updated_at' => now(),
        ]);
        Cache::forget('settings');
    }
};
