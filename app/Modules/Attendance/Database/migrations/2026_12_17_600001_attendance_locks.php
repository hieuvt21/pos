<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chốt công theo từng người, từng tháng (quyết định #95). Đã chốt khi `locked_at` khác null; Mở chốt thì `locked_at` về null
 * nhưng vẫn giữ dòng (app không tự chốt lại người đã được mở chốt). `history` ghi mọi lần chốt / mở chốt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('month', 7); // 'YYYY-MM'
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete(); // null + auto = app tự chốt
            $table->boolean('auto')->default(false);
            $table->json('history')->nullable(); // [{action: lock / unlock, by, by_name, at}]
            $table->timestamps();
            $table->unique(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_locks');
    }
};
