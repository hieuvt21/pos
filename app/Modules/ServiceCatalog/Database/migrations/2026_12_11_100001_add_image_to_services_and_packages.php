<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ảnh cho dịch vụ và combo / liệu trình (hiện trên thẻ ở màn bán hàng). Lưu ở public/uploads/{services,packages}. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->string('image')->nullable()->after('note');
        });
        Schema::table('service_packages', function (Blueprint $table) {
            $table->string('image')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('image'));
        Schema::table('service_packages', fn (Blueprint $table) => $table->dropColumn('image'));
    }
};
