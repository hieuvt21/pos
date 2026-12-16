<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Combo / liệu trình: số ngày gợi ý để hẹn khách quay lại sau mỗi lần dùng
 * (điền sẵn trong hộp thoại "Đặt lịch nhắc" ở trang Gói của khách). Null = không gợi ý.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_packages', function (Blueprint $table) {
            $table->unsignedSmallInteger('remind_after_days')->nullable()->after('warranty_days');
        });
    }

    public function down(): void
    {
        Schema::table('service_packages', function (Blueprint $table) {
            $table->dropColumn('remind_after_days');
        });
    }
};
