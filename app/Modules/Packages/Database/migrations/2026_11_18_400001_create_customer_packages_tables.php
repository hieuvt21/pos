<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gói (combo / liệu trình) khách đã mua. Tên, giá, hạn, số lần, định mức hoa hồng đều là BẢN CHỤP lúc bán
        // nên sửa hoặc xóa mẫu gói sau này không làm lệch gói của khách.
        Schema::create('customer_packages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('service_package_id')->nullable()->constrained('service_packages')->nullOnDelete();
            $table->string('type', 10);                                  // combo | course
            $table->string('name', 150);
            $table->decimal('list_price', 15, 2);                        // giá gói niêm yết lúc bán
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('price', 15, 2);                             // giá bán thực = list_price - discount_amount
            $table->decimal('paid_amount', 15, 2)->default(0);           // đã thu lúc bán
            $table->decimal('debt_amount', 15, 2)->default(0);           // phần ghi vào công nợ lúc bán = price - paid_amount
            $table->string('payment_method', 20)->nullable();
            $table->unsignedSmallInteger('validity_days')->nullable();
            $table->unsignedSmallInteger('warranty_days')->nullable();
            $table->dateTime('purchased_at');
            $table->dateTime('expires_at')->nullable();                  // hết ngày thứ N kể từ ngày mua; null = không hạn
            $table->dateTime('completed_at')->nullable();                // lúc dùng hết buổi (mọi dịch vụ đều có số lần và đã dùng đủ)
            $table->dateTime('warranty_until')->nullable();              // hết hạn bảo hành, tính từ completed_at
            $table->string('sale_commission_type', 10)->default('amount');
            $table->decimal('sale_commission_value', 15, 2)->default(0);
            $table->decimal('sale_commission', 15, 2)->default(0);       // hoa hồng người bán (số tiền đã chốt, tính trên giá bán thực)
            $table->foreignId('sold_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique(); // chống bấm đúp khi bán
            $table->timestamps();

            $table->index(['customer_id', 'purchased_at']);
        });

        Schema::create('customer_package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_package_id')->constrained('customer_packages')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->string('service_name', 150);
            $table->decimal('service_price', 15, 2);                     // giá lẻ lúc bán, làm cơ sở tính hoa hồng khi dùng
            $table->unsignedInteger('total_qty')->nullable();            // null = không giới hạn số lần
            $table->unsignedInteger('used_qty')->default(0);             // bản lưu nhanh = tổng lượt dùng - tổng lượt hoàn
            $table->string('commission_type', 10)->default('amount');    // định mức hoa hồng khi dùng một lần
            $table->decimal('commission_value', 15, 2)->default(0);
            $table->timestamps();

            $table->unique(['customer_package_id', 'service_id']);
        });

        // Sổ dùng buổi: chỉ thêm. Sửa nhầm bằng dòng 'reverse' (hoàn), không xóa.
        Schema::create('customer_package_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_package_id')->constrained('customer_packages')->cascadeOnDelete();
            $table->foreignId('customer_package_item_id')->nullable()->constrained('customer_package_items')->nullOnDelete();
            $table->string('type', 10);                                  // use | reverse
            $table->unsignedInteger('quantity')->default(1);
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();       // nhân viên thực hiện
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();    // người bấm
            $table->dateTime('used_at');
            $table->decimal('commission', 15, 2)->default(0);            // hoa hồng nhân viên thực hiện (âm ở dòng hoàn)
            $table->unsignedBigInteger('reverses_id')->nullable()->unique(); // dòng hoàn trỏ về dòng dùng; mỗi dòng dùng chỉ hoàn một lần
            $table->string('note', 500)->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();     // chống bấm đúp khi dùng
            $table->timestamp('created_at')->nullable();

            $table->index(['customer_package_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_package_uses');
        Schema::dropIfExists('customer_package_items');
        Schema::dropIfExists('customer_packages');
    }
};
