<?php

namespace App\Modules\Tasks\Services;

use App\Models\User;
use App\Modules\Core\Support\PrivateUpload;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskEvent;
use App\Modules\Tasks\Models\TaskPhoto;
use App\Modules\Tasks\Models\TaskStaff;
use App\Modules\Tasks\Support\TaskAccess;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Đọc việc cho giao diện: danh sách, chi tiết, việc của một hóa đơn. Luôn lọc theo người xem (`TaskAccess`). */
class TaskQuery
{
    /** Nhóm trạng thái trên trang Công việc. */
    public const STATES = [
        'open' => Task::OPEN,
        'waiting' => [Task::PENDING, Task::DECLINED],
        'done' => [Task::DONE],
        'cancelled' => [Task::CANCELLED],
    ];

    /** all = mọi việc được thấy, mine = giao cho tôi, assigned = tôi giao. */
    public const SCOPES = ['all', 'mine', 'assigned'];

    /**
     * Chuẩn hóa bộ lọc trên địa chỉ trang; giá trị sai hoặc không đủ quyền thì bỏ qua.
     *
     * @param  array<string, mixed>  $input
     * @return array{state: string, scope: string, staff: ?int, q: string}
     */
    public static function normalize(array $input, User $user): array
    {
        $text = fn (string $k) => is_string($input[$k] ?? null) || is_int($input[$k] ?? null) ? trim((string) $input[$k]) : '';
        $scope = in_array($text('scope'), self::SCOPES, true) ? $text('scope') : 'all';
        if (($scope === 'mine' && ! $user->can('tasks.work')) || ($scope === 'assigned' && ! $user->can('tasks.assign'))) {
            $scope = 'all';
        }

        return [
            'state' => isset(self::STATES[$text('state')]) ? $text('state') : 'open',
            'scope' => $scope,
            'staff' => ctype_digit($text('staff')) && (int) $text('staff') > 0 && self::picksStaff($user) ? (int) $text('staff') : null,
            'q' => mb_substr($text('q'), 0, 100),
        ];
    }

    /** Có ô lọc theo nhân viên không (người chỉ làm việc thì chỉ thấy việc của mình). */
    public static function picksStaff(User $user): bool
    {
        return $user->can('tasks.view') || $user->can('tasks.assign');
    }

    /** @param array{state: string, scope: string, staff: ?int, q: string} $f */
    public function paginate(array $f, User $user, int $perPage): LengthAwarePaginator
    {
        $query = $this->filtered($f, $user)->whereIn('status', self::STATES[$f['state']])->with(['staff', 'photos']);

        match ($f['state']) {
            'done' => $query->orderByDesc('completed_at')->orderByDesc('id'),
            'cancelled' => $query->orderByDesc('cancelled_at')->orderByDesc('id'),
            default => $query->orderBy('date')->orderByRaw('time is null')->orderBy('time')->orderBy('id'),
        };

        $page = $query->paginate($perPage)->withQueryString();
        $staff = $this->people($page->getCollection());

        return $page->through(fn (Task $t) => $this->toArray($t, $user, $staff));
    }

    /** Số việc của từng nhóm trạng thái theo cùng bộ lọc. @return array<string, int> */
    public function counts(array $f, User $user): array
    {
        $byStatus = $this->filtered($f, $user)->toBase()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')->all();

        return array_map(fn (array $list) => array_sum(array_intersect_key($byStatus, array_flip($list))), self::STATES);
    }

    /** Chi tiết một việc kèm lịch sử, null nếu không có hoặc không được xem. */
    public function detail(int $id, User $user): ?array
    {
        $task = Task::with(['staff', 'photos', 'events'])->find($id);
        if (! $task || ! TaskAccess::sees($user, $task)) {
            return null;
        }

        return $this->toArray($task, $user, $this->people(collect([$task]))) + [
            'photos_deleted_at' => $this->photosDeletedAt($task),
            'events' => $task->events->reverse()->map(fn (TaskEvent $e) => [
                'id' => $e->id,
                'type' => $e->type,
                'label' => TaskEvent::LABELS[$e->type] ?? $e->type,
                'by' => $e->user_name,
                'at' => $e->created_at?->toIso8601String(),
                'note' => $e->note,
                'changes' => $e->changes ?? [],
            ])->values()->all(),
        ];
    }

    /** Ảnh của lần làm xong gần nhất đã bị dọn lúc nào; null nếu chưa dọn, hoặc sau đó việc được làm xong lại. */
    private function photosDeletedAt(Task $task): ?string
    {
        $last = $task->events->whereIn('type', [TaskEvent::PHOTOS_DELETED, 'completed'])->last();

        return $last?->type === TaskEvent::PHOTOS_DELETED ? $last->created_at?->toIso8601String() : null;
    }

    /**
     * Việc của một hóa đơn: chỉ trả các việc người này được xem; `others` = số việc còn lại, để không giao trùng.
     *
     * @return array{tasks: list<array>, others: int}
     */
    public function forSale(int $saleId, User $user): array
    {
        $all = Task::with(['staff', 'photos'])->where('sale_id', $saleId)->orderByDesc('id')->get();
        $seen = $all->filter(fn (Task $t) => TaskAccess::sees($user, $t))->values();
        $people = $this->people($seen);

        return [
            'tasks' => $seen->map(fn (Task $t) => $this->toArray($t, $user, $people))->all(),
            'others' => $all->where('status', '!=', Task::CANCELLED)->count() - $seen->where('status', '!=', Task::CANCELLED)->count(),
        ];
    }

    /** Hóa đơn này đã giao bao nhiêu việc (không tính việc đã hủy), để nhắc người sắp giao thêm. */
    public function countForSale(int $saleId): int
    {
        return Task::where('sale_id', $saleId)->where('status', '!=', Task::CANCELLED)->count();
    }

    /**
     * Một việc dạng mảng thuần kèm những gì người này bấm được. Quan hệ `staff`, `photos` cần nạp sẵn.
     *
     * @param  array<int, array{id: int, name: string, avatar_url: ?string}>  $people
     */
    public function toArray(Task $t, User $user, array $people = []): array
    {
        $open = $t->isOpen();
        $manages = TaskAccess::manages($user, $t);
        $mine = TaskAccess::workerRow($user, $t);
        // Khôi phục từ bản sao lưu không kèm ảnh thì còn dòng ghi mà mất file: không gửi ảnh hỏng, chỉ báo thiếu mấy ảnh
        $photos = $t->photos->filter(fn (TaskPhoto $p) => PrivateUpload::path($p->path) !== null);

        return [
            'id' => $t->id,
            'code' => $t->code,
            'title' => $t->title,
            'items' => $t->items ?? [],
            'sale_id' => $t->sale_id && $user->can('sales.view') ? $t->sale_id : null, // chỉ để mở hóa đơn
            'sale_code' => $t->sale_code,
            'customer_id' => $manages ? $t->customer_id : null,
            'customer_name' => $t->customer_name,
            'customer_phone' => $t->customer_phone,
            'address' => $t->address,
            'date' => $t->date->toDateString(),
            'time' => $t->timeLabel(),
            'note' => $t->note,
            'status' => $t->status,
            'status_label' => Task::STATUS_LABELS[$t->status],
            'late' => $t->isLate(),
            'revision' => $t->revision,
            'created_by_name' => $people[$t->created_by]['name'] ?? null,
            'created_at' => $t->created_at?->toIso8601String(),
            'completed_at' => $t->completed_at?->toIso8601String(),
            'completed_by_name' => $people[$t->completed_by]['name'] ?? null,
            'result_note' => $t->result_note,
            'cancelled_at' => $t->cancelled_at?->toIso8601String(),
            'cancelled_by_name' => $people[$t->cancelled_by]['name'] ?? null,
            'cancel_reason' => $t->cancel_reason,
            'staff' => $t->staff->map(fn (TaskStaff $s) => [
                'user_id' => $s->user_id,
                'name' => $people[$s->user_id]['name'] ?? $s->user_name,
                'avatar_url' => $people[$s->user_id]['avatar_url'] ?? null,
                'status' => $s->status,
                'label' => $s->label(),
                'reason' => $s->reason,
                'worked' => $s->worked,
            ])->values()->all(),
            'photos' => $photos->map(fn (TaskPhoto $p) => ['id' => $p->id, 'url' => route('tasks.photo', [$t->id, $p->id], false)])->values()->all(),
            'photos_missing' => $t->photos->count() - $photos->count(),
            'my_status' => $mine?->status,
            'can' => [
                'accept' => $open && $mine !== null && $mine->status !== TaskStaff::ACCEPTED,
                'decline' => $open && $mine?->status === TaskStaff::PENDING,
                'give_back' => $open && $mine?->status === TaskStaff::ACCEPTED,
                'complete' => $open && ($manages || $mine?->status === TaskStaff::ACCEPTED),
                'edit' => $open && $manages,
                'cancel' => $open && $manages,
                'reopen' => ! $open && $manages,
            ],
        ];
    }

    /** @param array{scope: string, staff: ?int, q: string} $f @return Builder<Task> */
    private function filtered(array $f, User $user): Builder
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $f['q']).'%';
        $digits = preg_replace('/\D+/', '', $f['q']);

        return TaskAccess::scope(Task::query(), $user)
            // Người chỉ thấy việc của mình: việc đã từ chối / trả lại không nằm trong danh sách nữa (vẫn mở được từ thông báo, nhật ký)
            ->unless($user->can('tasks.view'), fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('created_by', $user->id)->orWhereHas('staff', $this->does($user->id))))
            ->when($f['scope'] === 'assigned', fn (Builder $q) => $q->where('created_by', $user->id))
            ->when($f['scope'] === 'mine', fn (Builder $q) => $q->whereHas('staff', $this->does($user->id)))
            ->when($f['staff'], fn (Builder $q, int $id) => $q->whereHas('staff', $this->does($id)))
            ->when($f['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('code', 'like', $like)
                ->orWhere('title', 'like', $like)
                ->orWhere('sale_code', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhere('address', 'like', $like)
                ->when(strlen((string) $digits) >= 3, fn (Builder $p) => $p->orWhere('customer_phone', 'like', '%'.$digits.'%'))));
    }

    /** Việc của người này: chưa xong thì chưa từ chối, đã xong thì phải thật sự đã làm. */
    private function does(int $userId): Closure
    {
        return fn (Builder $s) => $s->where('user_id', $userId)
            ->where(fn (Builder $w) => $w->where('worked', true)->orWhere(fn (Builder $o) => $o->whereNull('worked')->where('status', '!=', TaskStaff::DECLINED)));
    }

    /** Tên, ảnh của mọi người có mặt trong các việc này. @param Collection<int, Task> $tasks @return array<int, array{id: int, name: string, avatar_url: ?string}> */
    private function people(Collection $tasks): array
    {
        $ids = $tasks->flatMap(fn (Task $t) => [$t->created_by, $t->completed_by, $t->cancelled_by, ...$t->staff->pluck('user_id')->all()]);

        return array_column(StaffDirectory::profiles($ids->filter()->all()), null, 'id');
    }
}
