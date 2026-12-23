<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Mật khẩu tạm (Đặt lại mật khẩu) dùng được tới lúc nào; null = mật khẩu không có hạn
            $table->dateTime('temp_password_expires_at')->nullable()->after('must_change_password');
            // Đổi giá trị này là mọi máy đang đăng nhập bị thoát (Core\Support\LoginStamp)
            $table->string('login_stamp', 20)->nullable()->after('temp_password_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['temp_password_expires_at', 'login_stamp']);
        });
    }
};
