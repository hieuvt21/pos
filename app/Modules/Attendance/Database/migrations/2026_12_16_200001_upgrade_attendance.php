<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nâng cấp chấm công: địa chỉ nơi bấm (tra Google Maps), giờ trừ công riêng từng nhân viên,
 * yêu cầu sửa giờ của nhân viên (quản lý duyệt), ngày nghỉ lễ của cửa hàng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->string('in_address', 255)->nullable()->after('in_note');   // địa chỉ khi bấm ngoài cửa hàng
            $table->string('out_address', 255)->nullable()->after('out_note');
        });

        Schema::table('attendance_staff', function (Blueprint $table) {
            $table->time('half_after')->nullable()->after('start_time');    // chấm sau giờ này chỉ tính nửa công (riêng)
        });

        Schema::create('attendance_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 150);
            $table->foreignId('record_id')->nullable()->constrained('attendance_records')->nullOnDelete(); // null = xin thêm công
            $table->date('work_date');
            $table->time('check_in');
            $table->time('check_out')->nullable();
            $table->foreignId('shift_id')->nullable()->constrained('attendance_shifts')->nullOnDelete();
            $table->string('reason', 255);
            $table->string('status', 10)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reviewer_name', 150)->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'work_date']);
            $table->index(['user_id', 'work_date']);
        });

        Schema::create('attendance_holidays', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();

            $table->index('start_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_holidays');
        Schema::dropIfExists('attendance_requests');
        Schema::table('attendance_staff', fn (Blueprint $table) => $table->dropColumn('half_after'));
        Schema::table('attendance_records', fn (Blueprint $table) => $table->dropColumn(['in_address', 'out_address']));
    }
};
