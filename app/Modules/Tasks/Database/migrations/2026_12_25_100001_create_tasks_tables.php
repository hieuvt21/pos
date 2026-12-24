<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giao việc cho nhân viên (lắp đặt tại nhà khách, bảo hành, thay lõi...).
 * `tasks`: một việc, khách và hàng cần làm là bản chụp nên xóa hóa đơn / khách thì việc vẫn đọc được.
 * `task_staff`: từng người được giao và trả lời của họ. `task_events`: lịch sử thao tác. `task_photos`: ảnh lúc làm xong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('idempotency_key', 64)->nullable()->unique();  // bấm đúp nút Giao việc
            $table->string('title', 150);
            $table->json('items')->nullable();                            // [{line_id, name, options, quantity, unit}] chụp từ hóa đơn
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->string('sale_code', 50)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 20)->nullable();
            $table->string('address')->nullable();
            $table->date('date');
            $table->time('time')->nullable();                             // null = chưa hẹn giờ
            $table->string('note', 1000)->nullable();
            $table->string('status', 20)->default('pending');             // pending | accepted | declined | done | cancelled
            $table->unsignedInteger('revision')->default(1);              // tăng mỗi lần sửa: form mở từ bản cũ thì không cho lưu đè
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('result_note', 1000)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'date']);
            $table->index('completed_at');
            $table->index('cancelled_at');
        });

        Schema::create('task_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name');                                  // chụp tên: xóa tài khoản thì nhật ký vẫn còn tên
            $table->string('status', 20)->default('pending');             // pending | accepted | declined
            $table->dateTime('assigned_at');
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('declined_at')->nullable();                  // có cả accepted_at = đã nhận rồi trả lại
            $table->string('reason', 500)->nullable();
            $table->boolean('worked')->nullable();                        // chọn lúc bấm Hoàn thành: ai thật sự đã làm

            $table->unique(['task_id', 'user_id']);
            $table->index(['user_id', 'status']);
            $table->index('assigned_at');
        });

        Schema::create('task_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('type', 20);                                   // created | accepted | declined | returned | updated | completed | cancelled | reopened
            $table->string('note', 1000)->nullable();                     // lý do, ghi chú kết quả
            $table->json('changes')->nullable();                          // [{label, from, to}]
            $table->dateTime('created_at');
        });

        Schema::create('task_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->string('path');                                       // 'private-uploads/tasks/xxx.jpg' (xem Core\Support\PrivateUpload)
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_photos');
        Schema::dropIfExists('task_events');
        Schema::dropIfExists('task_staff');
        Schema::dropIfExists('tasks');
    }
};
