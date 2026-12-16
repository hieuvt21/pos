<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bản chụp hạn theo tháng của mẫu gói lúc bán (chỉ để hiển thị; hạn thật là expires_at).
        Schema::table('customer_packages', function (Blueprint $table) {
            $table->unsignedSmallInteger('validity_months')->nullable()->after('validity_days');
        });

        // Gia hạn theo tháng hoặc ngày: đơn vị của `quantity` (null = ngày, dữ liệu cũ).
        Schema::table('customer_package_adjustments', function (Blueprint $table) {
            $table->string('unit', 5)->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('customer_package_adjustments', fn (Blueprint $table) => $table->dropColumn('unit'));
        Schema::table('customer_packages', fn (Blueprint $table) => $table->dropColumn('validity_months'));
    }
};
