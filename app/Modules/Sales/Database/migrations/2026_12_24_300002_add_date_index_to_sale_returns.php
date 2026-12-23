<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Báo cáo trang Cửa hàng lọc phiếu trả theo ngày trả: thêm chỉ mục để dữ liệu nhiều vẫn nhanh. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_returns', fn (Blueprint $table) => $table->index('returned_at'));
    }

    public function down(): void
    {
        Schema::table('sale_returns', fn (Blueprint $table) => $table->dropIndex(['returned_at']));
    }
};
