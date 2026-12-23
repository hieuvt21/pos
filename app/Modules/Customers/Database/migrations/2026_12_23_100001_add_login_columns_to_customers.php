<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Khách đăng nhập (guard `customer`): password, can_login, must_change_password, last_login_at đã có từ bảng gốc
        Schema::table('customers', function (Blueprint $table) {
            $table->dateTime('temp_password_expires_at')->nullable()->after('must_change_password');
            $table->string('login_stamp', 20)->nullable()->after('temp_password_expires_at');
            $table->rememberToken()->after('login_stamp');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['temp_password_expires_at', 'login_stamp', 'remember_token']);
        });
    }
};
