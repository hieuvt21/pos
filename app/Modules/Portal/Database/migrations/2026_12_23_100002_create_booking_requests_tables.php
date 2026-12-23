<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Khách gửi yêu cầu đặt lịch từ trang khách hàng; duyệt xong thành một lịch hẹn (`appointment_id`). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->date('date');                                   // ngày khách mong muốn
            $table->time('time')->nullable();                       // null = giờ nào cũng được
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('pending');       // pending | approved | rejected | cancelled (khách rút lại)
            $table->string('reject_reason', 500)->nullable();       // khách đọc được
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'date']);
            $table->index(['customer_id', 'status']);
        });

        Schema::create('booking_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_request_id')->constrained('booking_requests')->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->string('service_name', 150);                    // chụp tên lúc gửi
            $table->foreignId('customer_package_id')->nullable()->constrained('customer_packages')->nullOnDelete();
            $table->string('package_name', 150)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_request_items');
        Schema::dropIfExists('booking_requests');
    }
};
