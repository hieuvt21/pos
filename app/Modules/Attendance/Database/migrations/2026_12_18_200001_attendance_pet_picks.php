<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nhân viên tự chọn thú nuôi từng tháng (Cài đặt game > "Nhân viên tự chọn"): mỗi người một lần mỗi tháng, chọn rồi không đổi.
 * Không có dòng = nuôi linh vật của tháng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_pet_picks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('month', 7);  // 'YYYY-MM'
            $table->string('species', 20);
            $table->timestamps();
            $table->unique(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_pet_picks');
    }
};
