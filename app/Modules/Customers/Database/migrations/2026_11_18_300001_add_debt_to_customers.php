<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Công nợ khách: số dư hiện tại (bản lưu nhanh) + sổ chỉ thêm. Module khác ghi nợ / thu nợ qua CustomerService.
        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('debt_balance', 15, 2)->default(0)->after('total_spent');
        });

        Schema::create('customer_debt_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('type', 10);                       // charge (ghi nợ) | payment (thu nợ) | adjust (điều chỉnh)
            $table->decimal('amount', 15, 2);                 // có dấu: ghi nợ dương, thu nợ âm
            $table->decimal('balance_after', 15, 2);          // số dư sau khi ghi
            $table->string('ref_type', 40)->nullable();       // nguồn phát sinh, ví dụ customer_package
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->string('payment_method', 20)->nullable(); // khi thu nợ
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['customer_id', 'id']);
            $table->index(['ref_type', 'ref_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_debt_entries');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('debt_balance');
        });
    }
};
