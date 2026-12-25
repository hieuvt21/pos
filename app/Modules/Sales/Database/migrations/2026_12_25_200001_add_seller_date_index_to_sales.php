<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Nhật ký công việc đọc hóa đơn của từng người bán theo ngày (SellerJournal). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->index(['sold_by', 'sold_at']);
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            // MySQL dùng chỉ mục này cho khóa ngoại sold_by nên phải có chỉ mục khác trước khi bỏ
            $table->index('sold_by');
            $table->dropIndex(['sold_by', 'sold_at']);
        });
    }
};
