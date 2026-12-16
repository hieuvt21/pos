<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chấm công nhân viên bằng GPS: mỗi dòng `attendance_records` là một lượt (vào, có thể có ra).
 * Kiểu chấm (1 lần/ngày, theo ca, theo giờ) chụp vào từng lượt nên đổi kiểu không làm sai dữ liệu cũ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->time('start_time');
            $table->time('end_time');
            $table->decimal('workday', 4, 2)->default(1);   // số công của ca, vd 0.5
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Cài đặt riêng từng nhân viên (để trống = theo cài đặt chung)
        Schema::create('attendance_staff', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->string('mode', 10)->nullable();          // daily | shift | hours
            $table->time('start_time')->nullable();          // giờ vào chuẩn riêng
            $table->boolean('tracked')->default(true);       // false = không theo dõi chấm công
            $table->timestamps();
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 150);                // chụp tên, giữ lịch sử khi xóa tài khoản
            $table->date('work_date');
            $table->string('mode', 10);                      // daily | shift | hours
            $table->foreignId('shift_id')->nullable()->constrained('attendance_shifts')->nullOnDelete();
            $table->string('shift_name', 50)->nullable();
            $table->time('shift_start')->nullable();
            $table->time('shift_end')->nullable();
            $table->decimal('workday', 4, 2)->nullable();    // số công của lượt (daily = 1, ca = công của ca, theo giờ = null)
            $table->time('expected_start')->nullable();      // giờ vào chuẩn dùng để tính trễ

            $table->dateTime('check_in_at');
            $table->decimal('in_lat', 10, 7)->nullable();
            $table->decimal('in_lng', 10, 7)->nullable();
            $table->unsignedInteger('in_accuracy')->nullable(); // mét
            $table->unsignedInteger('in_distance')->nullable(); // mét tới cửa hàng
            $table->string('in_place', 10);                  // office | away | unknown
            $table->string('in_note', 255)->nullable();

            $table->dateTime('check_out_at')->nullable();
            $table->decimal('out_lat', 10, 7)->nullable();
            $table->decimal('out_lng', 10, 7)->nullable();
            $table->unsignedInteger('out_accuracy')->nullable();
            $table->unsignedInteger('out_distance')->nullable();
            $table->string('out_place', 10)->nullable();
            $table->string('out_note', 255)->nullable();

            $table->string('place', 10);                     // phân loại cuối cùng của lượt (quản lý sửa được)
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('early_minutes')->default(0);
            $table->unsignedInteger('worked_minutes')->nullable();

            $table->string('status', 10)->default('valid');  // valid | rejected
            $table->string('source', 10)->default('self');   // self | manual
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->json('history')->nullable();             // nhật ký sửa của quản lý
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['work_date', 'user_id']);
            $table->index(['user_id', 'work_date']);
            $table->index(['status', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_staff');
        Schema::dropIfExists('attendance_shifts');
    }
};
