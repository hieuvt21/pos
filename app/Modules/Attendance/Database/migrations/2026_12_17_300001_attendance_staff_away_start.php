<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chấm công đợt 9: quyền đi công tác riêng từng nhân viên (không có quyền thì chỉ chấm được tại cửa hàng)
 * và ngày bắt đầu làm (trước ngày này không tính vắng).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_staff', function (Blueprint $table) {
            $table->boolean('allow_away')->default(false)->after('half_after'); // được chấm công ngoài cửa hàng (công tác)
            $table->date('start_date')->nullable()->after('allow_away');         // ngày bắt đầu làm; trống = tính vắng từ ngày 1
        });
    }

    public function down(): void
    {
        Schema::table('attendance_staff', function (Blueprint $table) {
            $table->dropColumn(['allow_away', 'start_date']);
        });
    }
};
