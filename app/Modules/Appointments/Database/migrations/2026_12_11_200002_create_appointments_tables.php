<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lịch hẹn của khách: ngày (bắt buộc), giờ (tùy chọn), các dịch vụ khách sẽ làm.
 * Không có nhân viên, không có thời lượng. "Lỡ hẹn" tính khi đọc (ngày đã qua mà vẫn chờ đến), không lưu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->date('date');
            $table->time('time')->nullable();                       // null = chưa hẹn giờ
            $table->string('status', 20)->default('booked');        // booked | arrived | cancelled
            $table->string('source', 20)->default('staff');         // staff | package_use | portal
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('arrived_at')->nullable();
            $table->foreignId('arrived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['date', 'status']);
            $table->index(['customer_id', 'date']);
        });

        Schema::create('appointment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->string('service_name', 150);                    // chụp tên lúc đặt
            $table->foreignId('customer_package_id')->nullable()->constrained('customer_packages')->nullOnDelete();
            $table->string('package_name', 150)->nullable();        // dùng buổi của gói nào (chụp tên)
            $table->unsignedSmallInteger('position')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_items');
        Schema::dropIfExists('appointments');
    }
};
