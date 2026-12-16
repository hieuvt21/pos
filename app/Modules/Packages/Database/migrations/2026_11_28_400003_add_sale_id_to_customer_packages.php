<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_packages', function (Blueprint $table) {
            // Gói bán qua hóa đơn POS: tiền, nợ và chi tiêu khách do hóa đơn ghi, không ghi lại ở đây
            $table->unsignedBigInteger('sale_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('customer_packages', fn (Blueprint $t) => $t->dropColumn('sale_id'));
    }
};
