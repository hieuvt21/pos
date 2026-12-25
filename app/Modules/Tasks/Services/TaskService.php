<?php

namespace App\Modules\Tasks\Services;

use App\Models\User;
use App\Modules\Core\Support\DocumentNumber;
use App\Modules\Core\Support\PrivateUpload;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskPhoto;
use App\Modules\Tasks\Models\TaskStaff;
use App\Modules\Tasks\Support\TaskAccess;
use App\Modules\Tasks\Support\TaskNotices;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Mọi thao tác làm thay đổi một việc. Mỗi thao tác chạy trong transaction và khóa dòng `tasks`, nên hai người bấm cùng lúc
 * thì người sau nhận câu báo dễ hiểu, không ghi trùng. Thông báo gửi sau khi đã lưu xong.
 *
 * Một người đã nhận bấm Hoàn thành là xong cả nhóm, lúc bấm chọn lại ai thật sự đã làm (quyết định #145).
 */
class TaskService
{
    /** Gợi ý nội dung việc khi giao; việc từ hóa đơn điền sẵn mục đầu. */
    public const TITLES = ['Lắp đặt', 'Giao hàng', 'Bảo hành', 'Sửa chữa', 'Thay lõi lọc'];

    /** Hẹn trước tối đa bấy nhiêu ngày. */
    public const MAX_DAYS_AHEAD = 730;

    public const MAX_STAFF = 20;

    public const MAX_PHOTOS = 5;

    /** Mỗi ảnh tối đa (KB). Trên máy đã thu nhỏ còn dưới 250 KB (`utils/shrinkImage.js`), đây là chốt chặn ở máy chủ. */
    public const MAX_PHOTO_KB = 400;

    public const PHOTO_FOLDER = 'tasks';

    public function __construct(
        private readonly SaleService $sales,
        private readonly CustomerService $customers,
    ) {}

    /**
     * Kiểm tra trước người làm và ngày làm (không ghi gì), khi việc được tạo kèm một thao tác khác.
     *
     * @param  array<int, mixed>  $staff
     *
     * @throws ValidationException
     */
    public function check(array $staff, string $date): void
    {
        $this->checkStaff($staff);
        $this->checkDate($date);
    }

    /**
     * Giao việc mới. `$data`: title, staff (id nhân viên), date, time?, customer_id?, customer_name?, customer_phone?, address?, note?,
     * sale_id? + line_ids? (việc của hóa đơn: các dòng hàng cần làm), idempotency_key?.
     *
     * @throws ValidationException
     */
    public function create(array $data, User $actor): Task
    {
        $key = ($data['idempotency_key'] ?? null) ?: null;
        if ($key && ($existing = $this->byKey($key, $actor))) {
            return $existing; // bấm đúp hoặc gửi lại khi mạng chập chờn
        }

        $sale = $this->sale($data['sale_id'] ?? null);
        $names = $this->checkStaff($data['staff'] ?? []);
        $date = $this->checkDate((string) $data['date']);

        try {
            $task = DB::transaction(function () use ($data, $actor, $key, $sale, $names, $date) {
                $task = Task::create([
                    'code' => DocumentNumber::next('task'),
                    'idempotency_key' => $key,
                    'items' => $this->pickItems($sale['items'] ?? [], $data['line_ids'] ?? null),
                    'sale_id' => $sale['id'] ?? null,
                    'sale_code' => $sale['code'] ?? null,
                    'customer_id' => $sale ? $sale['customer_id'] : $this->customerId($data['customer_id'] ?? null),
                    'date' => $date,
                    'status' => Task::PENDING,
                    'created_by' => $actor->id,
                ] + $this->fields($data));
                $this->addStaff($task, $names, $actor);
                $this->settle($task);
                $this->log($task, 'created', $actor, $names);

                return $task;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($key && ($existing = $this->byKey($key, $actor))) {
                return $existing;
            }
            throw $e;
        }

        // Giao lúc bán hàng thì đang nằm trong transaction lập hóa đơn: lưu xong cả hai mới báo
        DB::afterCommit(fn () => TaskNotices::assigned($task, array_keys($names), $actor->id));

        return $task;
    }

    /**
     * Sửa việc chưa xong: người làm, ngày giờ, địa chỉ, nội dung. Người đã nhận vẫn giữ "đã nhận".
     * Người đã từ chối mà không chọn lại thì vẫn lưu trong việc; chọn lại thì được hỏi lại từ đầu.
     *
     * @throws ValidationException
     */
    public function update(int $id, array $data, User $actor): Task
    {
        $added = $removed = $changes = [];
        $moved = false;

        $task = DB::transaction(function () use ($id, $data, $actor, &$added, &$removed, &$changes, &$moved) {
            $task = $this->locked($id);
            $this->mustManage($task, $actor);
            $this->mustBeOpen($task, 'title');
            if ((int) ($data['revision'] ?? 0) !== $task->revision) {
                throw ValidationException::withMessages(['title' => 'Việc này vừa được người khác sửa. Hãy đóng lại, tải lại trang rồi sửa tiếp.']);
            }

            $before = $this->snapshot($task);
            $date = (string) $data['date'] === $task->date->toDateString() ? $task->date->toDateString() : $this->checkDate((string) $data['date']);

            // Hàng cần làm: chọn trong hàng của hóa đơn, và cả hàng đã chụp (hóa đơn có thể đã bị xóa hoặc trả hàng)
            $own = array_column($task->items ?? [], null, 'line_id');
            $available = $own + array_column($task->sale_id ? ($this->sales->brief($task->sale_id)['items'] ?? []) : [], null, 'line_id');
            ksort($available);

            $task->fill([
                'date' => $date,
                'items' => array_key_exists('line_ids', $data) && $data['line_ids'] !== null ? $this->pickItems(array_values($available), $data['line_ids']) : $task->items,
                'customer_id' => $task->sale_id || ! array_key_exists('customer_id', $data) ? $task->customer_id : $this->customerId($data['customer_id'], $task->customer_id),
            ] + $this->fields($data));

            // Người làm: thêm, bỏ, hỏi lại người đã từ chối
            $wanted = array_values(array_unique(array_map('intval', $data['staff'] ?? [])));
            $current = $task->staff->toBase()->whereNotNull('user_id')->keyBy('user_id');
            $kept = $current->where('status', '!=', TaskStaff::DECLINED)->keys()->all();
            $names = $this->checkStaff($wanted, $kept);
            $removedRows = $current->only(array_diff($kept, $wanted));
            $added = array_diff_key($names, array_flip($kept));

            if ($removedRows->isNotEmpty()) {
                TaskStaff::whereKey($removedRows->pluck('id')->all())->delete();
            }
            $this->addStaff($task->unsetRelation('staff'), $added, $actor);

            $removed = $removedRows->keys()->map(fn ($v) => (int) $v)->all();
            $changes = $this->diff($before, $this->snapshot($task));
            if ($added !== []) {
                $changes[] = ['label' => 'Thêm người', 'from' => null, 'to' => implode(', ', $added)];
            }
            if ($removed !== []) {
                $changes[] = ['label' => 'Bỏ người', 'from' => $removedRows->pluck('user_name')->implode(', '), 'to' => null];
            }
            if ($changes === []) {
                return $task;
            }

            $moved = $before['when'] !== $this->snapshot($task)['when'];
            $task->revision++;
            $this->settle($task);
            $this->log($task, 'updated', $actor, changes: $changes);

            return $task;
        });

        if ($changes !== []) {
            $content = array_values(array_filter($changes, fn (array $c) => ! in_array($c['label'], ['Thêm người', 'Bỏ người'], true)));
            TaskNotices::assigned($task, array_keys($added), $actor->id);
            TaskNotices::removed($task, $removed, $actor->id);
            if ($content !== []) {
                $stay = $task->staff->where('status', '!=', TaskStaff::DECLINED)->whereNotIn('user_id', array_keys($added))->pluck('user_id')->filter()->values()->all();
                TaskNotices::updated($task, $stay, $content, $moved, $actor->id);
            }
        }

        return $task;
    }

    /** Nhận việc (kể cả người đã từ chối đổi ý, khi việc còn mở). Bấm lại lần nữa thì không ghi thêm. */
    public function accept(int $id, User $actor): Task
    {
        $new = false;
        $task = DB::transaction(function () use ($id, $actor, &$new) {
            $task = $this->locked($id);
            $row = $this->mustBeStaff($task, $actor);
            $this->mustBeOpen($task);
            if ($row->status === TaskStaff::ACCEPTED) {
                return $task;
            }
            $new = true;
            $row->update(['status' => TaskStaff::ACCEPTED, 'accepted_at' => now(), 'declined_at' => null, 'reason' => null]);
            $this->settle($task);
            $this->log($task, 'accepted', $actor);

            return $task;
        });

        if ($new) {
            TaskNotices::accepted($task, $task->staffRow($actor->id));
        }

        return $task;
    }

    /** Từ chối (chưa nhận) hoặc trả lại việc (đã nhận), bắt buộc có lý do. */
    public function decline(int $id, string $reason, User $actor): Task
    {
        $reason = $this->reason($reason, 'Vui lòng nhập lý do.');
        $task = DB::transaction(function () use ($id, $reason, $actor) {
            $task = $this->locked($id);
            $row = $this->mustBeStaff($task, $actor);
            $this->mustBeOpen($task, 'reason');
            if ($row->status === TaskStaff::DECLINED) {
                throw ValidationException::withMessages(['reason' => 'Bạn đã từ chối việc này rồi.']);
            }
            $returned = $row->status === TaskStaff::ACCEPTED;
            $row->update(['status' => TaskStaff::DECLINED, 'declined_at' => now(), 'reason' => $reason] + ($returned ? [] : ['accepted_at' => null]));
            $this->settle($task);
            $this->log($task, $returned ? 'returned' : 'declined', $actor, note: $reason);

            return $task;
        });
        TaskNotices::declined($task, $task->staffRow($actor->id));

        return $task;
    }

    /**
     * Hoàn thành cho cả nhóm: một người đã nhận việc, hoặc người giao, bấm là xong.
     *
     * @param  list<int>  $worked  những người thật sự đã làm (ít nhất 1, trong số người được giao)
     * @param  list<UploadedFile>  $photos  ảnh mới
     * @param  list<int>|null  $keepPhotos  ảnh của lần làm xong trước (việc mở lại) muốn giữ; null = giữ hết
     */
    public function complete(int $id, array $worked, ?string $note, array $photos, ?array $keepPhotos, User $actor): Task
    {
        $stored = [];
        $dropped = [];
        try {
            $task = DB::transaction(function () use ($id, $worked, $note, $photos, $keepPhotos, $actor, &$stored, &$dropped) {
                $task = $this->locked($id);
                if (! TaskAccess::manages($actor, $task)) {
                    $row = $this->mustBeStaff($task, $actor);
                    if ($task->isOpen() && $row->status !== TaskStaff::ACCEPTED) {
                        throw ValidationException::withMessages(['worked' => 'Hãy bấm Nhận việc trước khi bấm Hoàn thành.']);
                    }
                }
                $this->mustBeOpen($task, 'worked');

                $worked = array_values(array_unique(array_map('intval', $worked)));
                $known = $task->staff->pluck('user_id')->filter()->all();
                if ($worked === []) {
                    throw ValidationException::withMessages(['worked' => 'Chọn ít nhất một người đã làm.']);
                }
                if (array_diff($worked, $known) !== []) {
                    throw ValidationException::withMessages(['worked' => 'Có người không còn trong việc này. Hãy đóng lại, tải lại trang rồi chọn lại.']);
                }

                $old = $task->photos()->get();
                $drop = $keepPhotos === null ? $old->take(0) : $old->whereNotIn('id', $keepPhotos);
                if ($old->count() - $drop->count() + count($photos) > self::MAX_PHOTOS) {
                    throw ValidationException::withMessages(['photos' => 'Tối đa '.self::MAX_PHOTOS.' ảnh cho một việc.']);
                }
                $dropped = $drop->pluck('path')->all();
                TaskPhoto::whereKey($drop->modelKeys())->delete();
                foreach ($photos as $photo) {
                    $stored[] = $path = PrivateUpload::store($photo, self::PHOTO_FOLDER);
                    $task->photos()->create(['path' => $path, 'uploaded_by' => $actor->id, 'created_at' => now()]);
                }

                foreach ($task->staff as $row) {
                    $row->update(['worked' => in_array($row->user_id, $worked, true)]);
                }
                $task->update([
                    'status' => Task::DONE,
                    'completed_at' => now(),
                    'completed_by' => $actor->id,
                    'result_note' => $this->clean($note, 1000),
                ]);
                $names = $task->staff->where('worked', true)->pluck('user_name')->implode(', ');
                $this->log($task, 'completed', $actor, note: $task->result_note, changes: array_values(array_filter([
                    ['label' => 'Người làm', 'from' => null, 'to' => $names],
                    $photos !== [] ? ['label' => 'Ảnh', 'from' => null, 'to' => count($photos).' ảnh'] : null,
                ])));

                return $task;
            });
        } catch (Throwable $e) {
            PrivateUpload::delete($stored); // không lưu được thì không để lại ảnh mồ côi
            throw $e;
        }
        PrivateUpload::delete($dropped);
        TaskNotices::completed($task, $actor->id);

        return $task;
    }

    /** Hủy việc chưa xong, bắt buộc có lý do. */
    public function cancel(int $id, string $reason, User $actor): Task
    {
        $reason = $this->reason($reason, 'Vui lòng nhập lý do hủy.');
        $task = DB::transaction(function () use ($id, $reason, $actor) {
            $task = $this->locked($id);
            $this->mustManage($task, $actor);
            $this->mustBeOpen($task, 'reason');
            $task->update(['status' => Task::CANCELLED, 'cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason]);
            $this->log($task, 'cancelled', $actor, note: $reason);

            return $task;
        });
        TaskNotices::cancelled($task, $actor->id);

        return $task;
    }

    /** Mở lại việc đã xong / đã hủy. Người đã nhận vẫn giữ "đã nhận"; ghi chú và ảnh lần trước còn để xem. */
    public function reopen(int $id, User $actor): Task
    {
        $task = DB::transaction(function () use ($id, $actor) {
            $task = $this->locked($id);
            $this->mustManage($task, $actor);
            if ($task->isOpen()) {
                throw ValidationException::withMessages(['status' => 'Việc này đang mở.']);
            }
            foreach ($task->staff as $row) {
                $row->update(['worked' => null]);
            }
            $task->fill([
                'completed_at' => null, 'completed_by' => null,
                'cancelled_at' => null, 'cancelled_by' => null, 'cancel_reason' => null,
            ]);
            $this->settle($task);
            $this->log($task, 'reopened', $actor);

            return $task;
        });
        TaskNotices::reopened($task, $actor->id);

        return $task;
    }

    /* ------------------------------------------------------------------ */

    /** Khóa việc để các thao tác cùng một việc chạy lần lượt; kèm danh sách người mới nhất. */
    private function locked(int $id): Task
    {
        return Task::whereKey($id)->lockForUpdate()->firstOrFail()->load('staff');
    }

    /** Tính lại trạng thái theo trả lời của mọi người rồi lưu. */
    private function settle(Task $task): void
    {
        $task->load('staff');
        $task->status = $task->openStatus();
        $task->save();
    }

    private function mustManage(Task $task, User $actor): void
    {
        if (! TaskAccess::manages($actor, $task)) {
            throw new AuthorizationException('Bạn không có quyền sửa việc này.');
        }
    }

    private function mustBeStaff(Task $task, User $actor): TaskStaff
    {
        return TaskAccess::workerRow($actor, $task) ?? throw new AuthorizationException('Việc này không còn giao cho bạn.');
    }

    /** Trang để lâu: việc đã xong / đã hủy bởi người khác thì báo rõ, không ghi đè. */
    private function mustBeOpen(Task $task, string $field = 'status'): void
    {
        if (! $task->isOpen()) {
            throw ValidationException::withMessages([$field => $task->status === Task::DONE
                ? 'Việc này đã được bấm hoàn thành rồi.'
                : 'Việc này đã bị hủy.']);
        }
    }

    /** @param array<int, string> $names [id => tên] */
    private function addStaff(Task $task, array $names, User $actor): void
    {
        foreach ($names as $userId => $name) {
            // Tự giao cho mình thì coi như đã nhận, không phải bấm thêm lần nữa
            $self = $userId === $actor->id;
            TaskStaff::updateOrCreate(['task_id' => $task->id, 'user_id' => $userId], [
                'user_name' => $name,
                'status' => $self ? TaskStaff::ACCEPTED : TaskStaff::PENDING,
                'assigned_at' => now(),
                'accepted_at' => $self ? now() : null,
                'declined_at' => null,
                'reason' => null,
                'worked' => null,
            ]);
        }
    }

    /**
     * Người được giao phải có quyền làm việc; người đang làm sẵn (`$keep`) thì không xét lại.
     *
     * @param  array<int, mixed>  $ids
     * @param  list<int>  $keep
     * @return array<int, string> [id => tên]
     */
    private function checkStaff(array $ids, array $keep = []): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            throw ValidationException::withMessages(['staff' => 'Chọn ít nhất một nhân viên.']);
        }
        $names = StaffDirectory::names($ids);
        if (array_diff($ids, [...$keep, ...StaffDirectory::idsCan('tasks.work')]) !== [] || count($names) !== count($ids)) {
            throw ValidationException::withMessages(['staff' => 'Có người chưa được cấp quyền nhận việc. Hãy chọn lại.']);
        }

        return $names;
    }

    /** @return array{id: int, code: string, customer_id: ?int, items: list<array<string, mixed>>}|null */
    private function sale(mixed $id): ?array
    {
        if (! $id) {
            return null;
        }

        return $this->sales->brief((int) $id) ?? throw ValidationException::withMessages(['sale_id' => 'Hóa đơn không còn. Hãy tải lại trang.']);
    }

    /** Khách đã xóa thì bỏ liên kết (tên, SĐT vẫn lưu trong việc); `$current` là khách đang gắn sẵn, giữ được dù đã xóa. */
    private function customerId(mixed $id, ?int $current = null): ?int
    {
        $id = (int) $id;

        return $id > 0 && ($id === $current || $this->customers->find($id)) ? $id : null;
    }

    /**
     * @param  list<array<string, mixed>>  $available
     * @param  array<int, mixed>|null  $lineIds  null = lấy hết
     * @return list<array<string, mixed>>
     */
    private function pickItems(array $available, ?array $lineIds): array
    {
        $ids = $lineIds === null ? null : array_map('intval', $lineIds);

        return array_values(array_filter($available, fn (array $i) => $ids === null || in_array($i['line_id'], $ids, true)));
    }

    /** Các ô chữ của form. @return array<string, mixed> */
    private function fields(array $data): array
    {
        return [
            'title' => $this->clean($data['title'] ?? null, 150),
            'time' => $this->normalizeTime($data['time'] ?? null),
            'customer_name' => $this->clean($data['customer_name'] ?? null, 255),
            'customer_phone' => preg_replace('/\D+/', '', (string) ($data['customer_phone'] ?? '')) ?: null,
            'address' => $this->clean($data['address'] ?? null, 255),
            'note' => $this->clean($data['note'] ?? null, 1000),
        ];
    }

    /** Bản chữ của các ô để so sánh và ghi lịch sử. @return array<string, ?string> */
    private function snapshot(Task $task): array
    {
        return [
            'title' => $task->title,
            'when' => ($task->timeLabel() ? $task->timeLabel().' ' : '').CarbonImmutable::parse($task->date)->format('d/m/Y'),
            'items' => implode(', ', array_column($task->items ?? [], 'name')) ?: null,
            'customer_name' => $task->customer_name,
            'customer_phone' => $task->customer_phone,
            'address' => $task->address,
            'note' => $task->note,
        ];
    }

    /** @return list<array{label: string, from: ?string, to: ?string}> */
    private function diff(array $before, array $after): array
    {
        $labels = [
            'title' => 'Nội dung', 'when' => 'Ngày giờ', 'items' => 'Hàng cần làm', 'customer_name' => 'Khách',
            'customer_phone' => 'Điện thoại', 'address' => 'Địa chỉ', 'note' => 'Ghi chú',
        ];
        $out = [];
        foreach ($labels as $key => $label) {
            if ($before[$key] !== $after[$key]) {
                $out[] = ['label' => $label, 'from' => $before[$key], 'to' => $after[$key]];
            }
        }

        return $out;
    }

    /** @param array<int, string> $names @param list<array{label: string, from: ?string, to: ?string}> $changes */
    private function log(Task $task, string $type, User $actor, array $names = [], ?string $note = null, array $changes = []): void
    {
        if ($names !== []) {
            $changes[] = ['label' => 'Giao cho', 'from' => null, 'to' => implode(', ', $names)];
        }
        $task->events()->create([
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'type' => $type,
            'note' => $note,
            'changes' => $changes ?: null,
            'created_at' => now(),
        ]);
    }

    private function byKey(string $key, User $actor): ?Task
    {
        return Task::with('staff')->where('idempotency_key', $key)->where('created_by', $actor->id)->first();
    }

    /** Từ hôm nay đến tối đa MAX_DAYS_AHEAD ngày tới. */
    private function checkDate(string $value): string
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        if (! $date || $date->toDateString() !== $value) {
            throw ValidationException::withMessages(['date' => 'Ngày làm không hợp lệ.']);
        }
        $today = CarbonImmutable::today();
        if ($date->lt($today)) {
            throw ValidationException::withMessages(['date' => 'Ngày làm không được ở quá khứ.']);
        }
        if ($date->gt($today->addDays(self::MAX_DAYS_AHEAD))) {
            throw ValidationException::withMessages(['date' => 'Chỉ hẹn trước tối đa '.self::MAX_DAYS_AHEAD.' ngày.']);
        }

        return $date->toDateString();
    }

    private function normalizeTime(mixed $time): ?string
    {
        $time = trim((string) $time);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time.':00' : null;
    }

    private function reason(string $reason, string $message): string
    {
        return $this->clean($reason, 500) ?? throw ValidationException::withMessages(['reason' => $message]);
    }

    private function clean(mixed $text, int $max): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
