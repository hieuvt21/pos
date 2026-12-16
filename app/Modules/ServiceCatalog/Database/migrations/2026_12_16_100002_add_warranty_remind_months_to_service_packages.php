<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bảo hành và nhắc lại theo THÁNG (Core\Support\Validity), giống hạn sử dụng: mỗi mục chỉ dùng một trong hai cột
        // (..._months hoặc ..._days); cả hai trống = không bảo hành / không gợi ý nhắc lại.
        Schema::table('service_packages', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('warranty_days');
            $table->unsignedSmallInteger('remind_after_months')->nullable()->after('remind_after_days');
        });
    }

    public function down(): void
    {
        Schema::table('service_packages', fn (Blueprint $table) => $table->dropColumn(['warranty_months', 'remind_after_months']));
    }
};
