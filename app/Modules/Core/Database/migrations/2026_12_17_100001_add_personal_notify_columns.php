<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thông báo giai đoạn 2: mỗi nhân viên tự chọn kênh (App / Telegram riêng / Email riêng) cho từng loại thông báo,
 * nhật ký gửi biết gửi cho ai, và bảng đánh dấu tin theo giờ đã gửi (không gửi trùng khi "cron giả" chạy nhiều lần).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('telegram_chat_id', 32)->nullable()->after('avatar');
            $table->json('notify_prefs')->nullable()->after('telegram_chat_id');
        });

        Schema::table('notification_deliveries', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('channel')->constrained('users')->cascadeOnDelete();
        });

        Schema::create('notification_marks', function (Blueprint $table) {
            $table->string('key', 120)->primary();
            $table->dateTime('created_at');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_marks');
        Schema::table('notification_deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['telegram_chat_id', 'notify_prefs']);
        });
    }
};
