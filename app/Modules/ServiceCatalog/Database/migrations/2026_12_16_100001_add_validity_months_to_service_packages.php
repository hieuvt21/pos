<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hạn sử dụng theo THÁNG (Core\Support\Validity). Một gói chỉ dùng một trong hai cột:
        // validity_months (theo tháng) hoặc validity_days (theo ngày); cả hai trống = không hạn.
        Schema::table('service_packages', function (Blueprint $table) {
            $table->unsignedSmallInteger('validity_months')->nullable()->after('validity_days');
        });
    }

    public function down(): void
    {
        Schema::table('service_packages', fn (Blueprint $table) => $table->dropColumn('validity_months'));
    }
};
