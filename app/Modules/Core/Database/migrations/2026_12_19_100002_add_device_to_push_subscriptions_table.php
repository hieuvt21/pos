<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table) {
            // Mã máy (trình duyệt tự sinh): một máy cài cả app chính và app Chấm công thì mỗi tin chỉ báo một lần
            $table->string('device', 40)->nullable()->after('app');
        });
    }

    public function down(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table) {
            $table->dropColumn('device');
        });
    }
};
