<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Sản phẩm ghép: có giá bán riêng, không có tồn riêng, khi bán trừ kho các linh kiện trong công thức
            $table->boolean('is_assembled')->default(false)->after('track_stock');
        });

        // Nhóm lựa chọn khi bán (Loại cột, Loại van, Phụ kiện...)
        Schema::create('product_option_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('multiple')->default(false); // chọn nhiều (phụ kiện) hay chỉ chọn một
            $table->boolean('required')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('product_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained('product_option_groups')->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('price', 15, 2)->default(0); // tiền cộng thêm vào giá của sản phẩm
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // Linh kiện: thuộc cả sản phẩm (option_id trống = bộ nào cũng có) hoặc chỉ khi chọn một lựa chọn
        Schema::create('product_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('option_id')->nullable()->constrained('product_options')->cascadeOnDelete();
            $table->foreignId('component_id')->constrained('products')->restrictOnDelete();
            $table->decimal('qty', 15, 3);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_components');
        Schema::dropIfExists('product_options');
        Schema::dropIfExists('product_option_groups');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('is_assembled'));
    }
};
