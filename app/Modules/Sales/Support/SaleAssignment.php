<?php

namespace App\Modules\Sales\Support;

use App\Models\User;
use App\Modules\Core\Support\Features;
use App\Modules\Sales\Contracts\AssignsTasks;
use Illuminate\Validation\ValidationException;

/**
 * "Chỉ định nhân viên thực hiện" khi bán hàng (Cài đặt bán hàng, quyết định #152): ai dùng được, và gọi sang module
 * Giao việc qua `AssignsTasks`. Tắt thì người bán là người thực hiện.
 */
final class SaleAssignment
{
    /** Bật được không: cửa hàng đang bật Giao việc. */
    public static function available(): bool
    {
        return app()->bound(AssignsTasks::class) && Features::on('tasks');
    }

    /** Cửa hàng đang dùng: màn Bán hàng có ô Nhân viên bán (kể cả khi tắt Hoa hồng) và ô Nhân viên thực hiện. */
    public static function on(): bool
    {
        return SalesSettings::get()['assign_staff'];
    }

    public static function allows(User $user): bool
    {
        return self::on() && $user->can('tasks.assign');
    }

    /** Dữ liệu cho ô Nhân viên thực hiện, null nếu người này không được chọn. @return array<string, mixed>|null */
    public static function options(User $user): ?array
    {
        return self::allows($user) ? app(AssignsTasks::class)->options() : null;
    }

    /**
     * Phần giao việc của đơn đang thanh toán; null khi không chọn ai.
     *
     * @param  array<string, mixed>  $data  dữ liệu thanh toán, khóa `task`
     * @return array<string, mixed>|null
     *
     * @throws ValidationException có chọn người mà không được giao việc, hoặc dữ liệu sai
     */
    public static function from(array $data, bool $allowed): ?array
    {
        $task = $data['task'] ?? null;
        if (! is_array($task) || empty($task['staff'])) {
            return null;
        }
        if (! $allowed || ! self::on()) {
            throw ValidationException::withMessages(['task.staff' => $allowed
                ? 'Cửa hàng vừa tắt Chỉ định nhân viên thực hiện. Hãy bỏ chọn nhân viên thực hiện rồi thanh toán lại.'
                : 'Bạn không có quyền giao việc. Hãy bỏ chọn nhân viên thực hiện rồi thanh toán lại.']);
        }
        app(AssignsTasks::class)->check($task);

        return $task;
    }

    /** @param array<string, mixed> $task kết quả của `from` */
    public static function save(int $saleId, array $task, int $actorId): void
    {
        app(AssignsTasks::class)->assign($saleId, $task, User::findOrFail($actorId));
    }

    /** Việc vừa giao kèm hóa đơn, để báo ở hộp "Đã lập hóa đơn". @return array{id: int, code: string, staff: list<string>}|null */
    public static function of(int $saleId): ?array
    {
        return self::available() ? app(AssignsTasks::class)->assigned($saleId) : null;
    }
}
