<?php

namespace App\Modules\Tasks\Support;

use App\Models\User;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Sales\Contracts\AssignsTasks;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Giao việc ngay lúc thanh toán ở màn Bán hàng. Mỗi hóa đơn một việc, gồm mọi mặt hàng của hóa đơn. */
class SaleTaskAssigner implements AssignsTasks
{
    /** Các ô màn Bán hàng gửi lên; tên, SĐT khách lấy theo hóa đơn. */
    private const FIELDS = ['title', 'staff', 'date', 'time', 'address', 'note'];

    public function __construct(
        private readonly TaskService $tasks,
        private readonly SaleService $sales,
    ) {}

    public function options(): array
    {
        return [
            'staff' => StaffDirectory::performers(StaffDirectory::idsCan('tasks.work')),
            'titles' => TaskService::TITLES,
            'max_staff' => TaskService::MAX_STAFF,
            'max_days' => TaskService::MAX_DAYS_AHEAD,
        ];
    }

    public function check(array $data): void
    {
        try {
            $data = Validator::validate(Arr::only($data, self::FIELDS), Arr::only(TaskRules::rules(), [...self::FIELDS, 'staff.*']), TaskRules::messages());
            $this->tasks->check($data['staff'], $data['date']);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(Arr::prependKeysWith($e->errors(), 'task.'));
        }
    }

    public function assign(int $saleId, array $data, User $actor): void
    {
        $sale = $this->sales->brief($saleId);
        $this->tasks->create(Arr::only($data, self::FIELDS) + [
            'sale_id' => $saleId,
            'customer_name' => $sale['customer_name'] ?? null,
            'customer_phone' => $sale['customer_phone'] ?? null,
            'idempotency_key' => self::key($saleId),
        ], $actor);
    }

    public function assigned(int $saleId): ?array
    {
        $task = Task::with('staff')->where('idempotency_key', self::key($saleId))->first();

        return $task ? ['id' => $task->id, 'code' => $task->code, 'staff' => $task->staff->pluck('user_name')->all()] : null;
    }

    private static function key(int $saleId): string
    {
        return 'sale-'.$saleId;
    }
}
