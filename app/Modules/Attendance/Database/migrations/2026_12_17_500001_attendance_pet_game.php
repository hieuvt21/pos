<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Game nuôi thú chấm công: loài của từng tháng (chốt khi tháng bắt đầu), cây Tết mỗi người chọn theo năm,
 * mốc đã báo của thú (để chỉ báo một lần khi nở, lớn, ốm, chết). Điểm thú tính khi đọc từ lượt chấm công, không lưu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_pet_months', function (Blueprint $table) {
            $table->char('month', 7)->primary();  // 'YYYY-MM'
            $table->string('species', 20);
            $table->timestamps();
        });

        Schema::create('attendance_pet_trees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('tree', 20);
            $table->timestamps();
            $table->unique(['user_id', 'year']);
        });

        Schema::create('attendance_pet_marks', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('month', 7);
            $table->unsignedTinyInteger('stage')->default(0);
            $table->string('mood', 10)->default('khoe');
            $table->unsignedSmallInteger('deaths')->default(0);
            $table->timestamps();
            $table->primary(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_pet_marks');
        Schema::dropIfExists('attendance_pet_trees');
        Schema::dropIfExists('attendance_pet_months');
    }
};
