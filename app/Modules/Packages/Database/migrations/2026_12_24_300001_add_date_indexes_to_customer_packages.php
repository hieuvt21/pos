<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Trang Hóa đơn và Cửa hàng lọc gói theo ngày bán, lượt dùng theo ngày dùng: thêm chỉ mục để dữ liệu nhiều vẫn nhanh. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_packages', fn (Blueprint $table) => $table->index('purchased_at'));
        Schema::table('customer_package_uses', fn (Blueprint $table) => $table->index('used_at'));
    }

    public function down(): void
    {
        Schema::table('customer_package_uses', fn (Blueprint $table) => $table->dropIndex(['used_at']));
        Schema::table('customer_packages', fn (Blueprint $table) => $table->dropIndex(['purchased_at']));
    }
};
