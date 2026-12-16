<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hủy / hoàn tiền gói: số tiền hoàn do quản lý tự nhập
        Schema::table('customer_packages', function (Blueprint $table) {
            $table->dateTime('cancelled_at')->nullable()->after('warranty_until');
            $table->decimal('refund_amount', 15, 2)->default(0)->after('cancelled_at');
            $table->string('refund_method', 20)->nullable()->after('refund_amount');
            $table->string('cancel_reason', 500)->nullable()->after('refund_method');
            $table->foreignId('cancelled_by')->nullable()->after('cancel_reason')->constrained('users')->nullOnDelete();
        });

        // Sổ điều chỉnh gói (gia hạn, tặng buổi, hủy): chỉ thêm, luôn có lý do
        Schema::create('customer_package_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_package_id')->constrained('customer_packages')->cascadeOnDelete();
            $table->string('type', 10);                                       // extend | grant | cancel
            $table->foreignId('customer_package_item_id')->nullable()->constrained('customer_package_items')->nullOnDelete();
            $table->unsignedInteger('quantity')->default(0);                  // số ngày (extend) hoặc số buổi (grant)
            $table->decimal('amount', 15, 2)->default(0);                     // tiền hoàn (cancel)
            $table->string('reason', 500);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['customer_package_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_package_adjustments');
        Schema::table('customer_packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'refund_amount', 'refund_method', 'cancel_reason']);
        });
    }
};
