<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->decimal('refund_total', 14, 2);   // tổng giá trị hàng trả
            $table->decimal('debt_offset', 14, 2)->default(0); // phần trừ vào công nợ
            $table->decimal('cash_refund', 14, 2)->default(0); // phần hoàn lại cho khách
            $table->string('refund_method', 20)->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('returned_at');
            $table->timestamps();
        });

        Schema::create('sale_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
            $table->foreignId('sale_line_id')->constrained('sale_lines')->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('amount', 14, 2);
            $table->boolean('restocked')->default(false);
            $table->timestamps();
        });

        Schema::table('sale_lines', function (Blueprint $table) {
            $table->decimal('returned_amount', 14, 2)->default(0)->after('returned_qty');
        });
    }

    public function down(): void
    {
        Schema::table('sale_lines', fn (Blueprint $t) => $t->dropColumn('returned_amount'));
        Schema::dropIfExists('sale_return_lines');
        Schema::dropIfExists('sale_returns');
    }
};
