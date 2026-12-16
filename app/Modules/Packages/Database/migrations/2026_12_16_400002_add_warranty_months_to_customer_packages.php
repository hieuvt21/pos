<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bản chụp bảo hành theo tháng của mẫu gói lúc bán (warranty_months HOẶC warranty_days).
        // Ngày hết bảo hành thật là warranty_until, tính khi gói dùng hết buổi.
        Schema::table('customer_packages', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('warranty_days');
        });
    }

    public function down(): void
    {
        Schema::table('customer_packages', fn (Blueprint $table) => $table->dropColumn('warranty_months'));
    }
};
