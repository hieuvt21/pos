<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hóa đơn bán hàng. Không xóa, không sửa sau khi lập: sai thì trả hàng (phiếu trả làm ở bước sau).
        // Tên khách, tên hạng, tên/giá/giá vốn/hoa hồng của từng dòng đều là BẢN CHỤP lúc bán.
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('idempotency_key', 64)->nullable()->unique();   // chống bấm đúp / mạng chập chờn
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('customer_name', 150)->nullable();
            $table->string('customer_phone', 20)->nullable();

            $table->decimal('gross_total', 15, 2)->default(0);             // tổng giá × số lượng, chưa giảm
            $table->decimal('line_discount_total', 15, 2)->default(0);     // tổng giảm giá theo dòng
            $table->decimal('subtotal', 15, 2)->default(0);                // gross_total - line_discount_total
            $table->string('tier_name', 50)->nullable();
            $table->decimal('tier_percent', 5, 2)->default(0);
            $table->decimal('tier_discount', 15, 2)->default(0);           // giảm theo hạng thành viên
            $table->string('discount_type', 10)->default('amount');        // giảm giá toàn hóa đơn: amount | percent
            $table->decimal('discount_value', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('rounding_amount', 15, 2)->default(0);         // làm tròn tổng tiền (có thể âm)
            $table->decimal('total', 15, 2)->default(0);                   // số khách phải trả
            $table->decimal('paid_total', 15, 2)->default(0);              // đã thu (không gồm tiền thừa trả lại)
            $table->decimal('change_amount', 15, 2)->default(0);           // tiền thừa trả khách
            $table->decimal('debt_amount', 15, 2)->default(0);             // phần ghi vào công nợ
            $table->decimal('returned_total', 15, 2)->default(0);          // tổng đã trả hàng (dùng ở bước trả hàng)

            $table->string('status', 15)->default('completed');
            $table->text('note')->nullable();
            $table->foreignId('sold_by')->nullable()->constrained('users')->nullOnDelete();     // nhân viên bán mặc định
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();  // người bấm thanh toán
            $table->dateTime('sold_at');
            $table->timestamps();

            $table->index('sold_at');
            $table->index(['customer_id', 'sold_at']);
        });

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->string('type', 10);                                    // product | service
            $table->unsignedBigInteger('item_id');                         // không khóa ngoại: sản phẩm/dịch vụ có thể xóa mềm
            $table->string('item_code', 50)->nullable();
            $table->string('item_name', 150);
            $table->string('unit_name', 50)->nullable();
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('gross', 15, 2);                               // unit_price × quantity
            $table->string('discount_type', 10)->default('amount');        // giảm giá theo dòng
            $table->decimal('discount_value', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('invoice_discount', 15, 2)->default(0);        // phần giảm theo hạng + giảm cả hóa đơn chia cho dòng này
            $table->decimal('line_total', 15, 2);                          // gross - discount_amount - invoice_discount
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('cost_price', 15, 2)->default(0);              // giá vốn một đơn vị lúc bán (dịch vụ = 0)
            $table->unsignedBigInteger('price_list_id')->nullable();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();    // nhân viên hưởng hoa hồng / thực hiện
            $table->string('commission_type', 10)->default('amount');
            $table->decimal('commission_value', 15, 2)->default(0);
            $table->decimal('commission_amount', 15, 2)->default(0);       // đã chốt cho cả dòng
            $table->decimal('returned_qty', 15, 3)->default(0);            // đã trả (dùng ở bước trả hàng)
            $table->timestamps();

            $table->index('sale_id');
            $table->index(['type', 'item_id']);
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->string('method', 20);
            $table->decimal('amount', 15, 2);                              // đã trừ tiền thừa (tiền mặt)
            $table->timestamps();

            $table->index('sale_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_lines');
        Schema::dropIfExists('sales');
    }
};
