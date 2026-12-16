<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nhật ký gửi thông báo ra ngoài app (Telegram, email). Ghi trước khi gửi (trạng thái pending),
 * gửi xong đổi sang sent / failed; lỗi thì bấm "Gửi lại" ở Cài đặt > Thông báo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);
            $table->string('type', 40);
            $table->string('title', 150);
            $table->string('body', 300)->nullable();
            $table->string('url', 300)->nullable();
            $table->string('status', 10)->default('pending');
            $table->string('error', 300)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('created_at');

            $table->index('created_at');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
    }
};
