<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_lines', function (Blueprint $table) {
            // Sản phẩm ghép: các lựa chọn của khách lúc bán [{group, name, price}]; trống = sản phẩm thường
            $table->json('options')->nullable()->after('item_name');
        });

        // Linh kiện đã dùng cho một dòng sản phẩm ghép (bản chụp lúc bán), để trả hàng nhập lại đúng linh kiện, đúng giá vốn
        Schema::create('sale_line_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_line_id')->constrained('sale_lines')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id'); // không khóa ngoại: hóa đơn giữ lại khi xóa dữ liệu sản phẩm
            $table->string('name');
            $table->string('unit_name', 50)->nullable();
            $table->decimal('quantity', 15, 3); // cho MỘT bộ
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_line_components');
        Schema::table('sale_lines', fn (Blueprint $table) => $table->dropColumn('options'));
    }
};
