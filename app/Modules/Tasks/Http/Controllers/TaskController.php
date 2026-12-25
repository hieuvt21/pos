<?php

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\PrivateUpload;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Core\Support\UniqueName;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Services\TaskQuery;
use App\Modules\Tasks\Services\TaskService;
use App\Modules\Tasks\Support\TaskAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Trang "Công việc": danh sách, chi tiết, giao việc và các nút của người làm. Luật nằm ở TaskService / TaskAccess. */
class TaskController extends Controller
{
    /** Gợi ý nội dung việc khi giao. */
    private const TITLES = ['Lắp đặt', 'Giao hàng', 'Bảo hành', 'Sửa chữa', 'Thay lõi lọc'];

    public function __construct(
        private readonly TaskService $tasks,
        private readonly TaskQuery $query,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = TaskQuery::normalize($request->query(), $user);

        return Inertia::render('Tasks/Index', [
            'tasks' => $this->query->paginate($filters, $user, UniqueName::perPage($request->query('per_page'))),
            'counts' => $this->query->counts($filters, $user),
            'filters' => $filters,
            'staffOptions' => TaskQuery::picksStaff($user) ? StaffDirectory::profiles(StaffDirectory::idsCan('tasks.work')) : [],
            'today' => now()->toDateString(),
        ]);
    }

    /** Dữ liệu cho hộp Giao việc: nhân viên chọn được; `?sale=` thì điền sẵn khách và hàng của hóa đơn, `?task=` là việc đang sửa. */
    public function form(Request $request, SaleService $sales, CustomerService $customers): JsonResponse
    {
        $user = $request->user();
        $task = $request->integer('task') ? Task::with('staff')->find($request->integer('task')) : null;
        abort_if($request->integer('task') && (! $task || ! TaskAccess::manages($user, $task)), 403);

        $saleId = $task ? $task->sale_id : ($request->integer('sale') ?: null);
        $sale = null;
        if ($saleId && ($task || $this->canUseSale($request))) {
            $sale = $sales->brief($saleId);
        }
        abort_if(! $task && $saleId && ! $sale, $this->canUseSale($request) ? 404 : 403);

        return response()->json([
            'staff' => StaffDirectory::profiles([
                ...StaffDirectory::idsCan('tasks.work'),
                ...($task ? $task->staff->pluck('user_id')->filter()->all() : []), // người đang làm mà đã mất quyền vẫn hiện để bỏ được
            ]),
            'titles' => self::TITLES,
            'today' => now()->toDateString(),
            'max_date' => now()->addDays(TaskService::MAX_DAYS_AHEAD)->toDateString(),
            'max_staff' => TaskService::MAX_STAFF,
            'sale' => $sale ? $sale + [
                'address' => $sale['customer_id'] ? $customers->find($sale['customer_id'])?->address : null,
                'existing' => $task ? 0 : $this->query->countForSale($sale['id']),
            ] : null,
        ]);
    }

    /** Tìm khách để điền sẵn tên, số điện thoại, địa chỉ (việc không từ hóa đơn). */
    public function customers(Request $request, CustomerService $customers): JsonResponse
    {
        $term = is_string($request->query('q')) ? trim($request->query('q')) : '';

        return response()->json($term === '' ? [] : $customers->search($term, 10)->map(fn (Customer $c) => [
            'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'phone' => $c->phone, 'address' => $c->address, 'avatar_url' => $c->avatar_url,
        ])->values());
    }

    /** Các việc của một hóa đơn (trang chi tiết và xem nhanh hóa đơn). */
    public function forSale(Request $request, int $sale): JsonResponse
    {
        abort_unless($this->canUseSale($request), 403);

        return response()->json($this->query->forSale($sale, $request->user()));
    }

    public function show(Request $request, int $task): Response|RedirectResponse
    {
        $detail = $this->query->detail($task, $request->user());
        if ($detail === null) {
            // Thường gặp khi mở lại thông báo cũ: việc đã chuyển cho người khác
            return redirect()->route('tasks.index')->with('error', 'Không mở được việc này: việc không còn hoặc không giao cho bạn.');
        }

        return Inertia::render('Tasks/Show', ['task' => $detail, 'today' => now()->toDateString()]);
    }

    /** Ảnh lúc làm xong: chỉ người được xem việc mới mở được. */
    public function photo(Request $request, int $task, int $photo): BinaryFileResponse
    {
        $row = Task::with('staff')->findOrFail($task);
        abort_unless(TaskAccess::sees($request->user(), $row), 403);
        $path = PrivateUpload::path($row->photos()->findOrFail($photo)->path);
        abort_if($path === null, 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Giao việc (gọi bằng JSON từ hộp thoại dùng chung ở POS, hóa đơn và trang Công việc). */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request) + $request->validate([
            'sale_id' => ['nullable', 'integer'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);
        abort_if(! empty($data['sale_id']) && ! $this->canUseSale($request), 403);
        $task = $this->tasks->create($data, $request->user());

        return response()->json(['ok' => true, 'id' => $task->id, 'code' => $task->code, 'message' => "Đã giao việc {$task->code}."], 201);
    }

    public function update(Request $request, int $task): JsonResponse
    {
        $data = $this->validated($request) + $request->validate(['revision' => ['required', 'integer']]);
        $updated = $this->tasks->update($task, $data, $request->user());

        return response()->json(['ok' => true, 'id' => $updated->id, 'code' => $updated->code, 'message' => "Đã lưu việc {$updated->code}."]);
    }

    public function accept(Request $request, int $task): RedirectResponse
    {
        return $this->act(fn () => $this->tasks->accept($task, $request->user()), 'Đã nhận việc.');
    }

    public function decline(Request $request, int $task): RedirectResponse
    {
        $data = $this->reason($request, 'Vui lòng nhập lý do.');

        return $this->act(fn () => $this->tasks->decline($task, $data['reason'], $request->user()), 'Đã báo cho người giao.', true);
    }

    public function complete(Request $request, int $task): RedirectResponse
    {
        $data = $request->validate([
            'worked' => ['required', 'array', 'min:1', 'max:'.TaskService::MAX_STAFF],
            'worked.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:'.TaskService::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.TaskService::MAX_PHOTO_KB],
            'keep_photos' => ['nullable', 'array'],
            'keep_photos.*' => ['integer'],
            'keep_all' => ['nullable', 'boolean'],
        ], [
            'worked.required' => 'Chọn ít nhất một người đã làm.',
            'worked.*' => 'Danh sách người làm không hợp lệ.',
            'note.max' => 'Ghi chú tối đa 1000 ký tự.',
            'photos.max' => 'Tối đa '.TaskService::MAX_PHOTOS.' ảnh cho một việc.',
            // App tự thu nhỏ còn dưới 250 KB trước khi gửi: vượt mức này thường là trang mở từ trước khi cập nhật
            'photos.*.max' => 'Ảnh quá nặng (tối đa '.TaskService::MAX_PHOTO_KB.' KB). Hãy tải lại trang rồi chọn lại ảnh.',
            'photos.*.uploaded' => 'Không tải được ảnh lên. Hãy chọn lại ảnh nhỏ hơn.',
            'photos.*' => 'Ảnh chỉ nhận định dạng JPG, PNG hoặc WebP.',
        ]);
        // Form gửi kèm file không gửi được mảng rỗng: `keep_all` = 0 mà không có `keep_photos` nghĩa là bỏ hết ảnh cũ
        $keep = ($data['keep_all'] ?? true) ? null : array_map('intval', $data['keep_photos'] ?? []);

        return $this->act(fn () => $this->tasks->complete($task, $data['worked'], $data['note'] ?? null, $data['photos'] ?? [], $keep, $request->user()), 'Đã hoàn thành việc.', true);
    }

    public function cancel(Request $request, int $task): RedirectResponse
    {
        $data = $this->reason($request, 'Vui lòng nhập lý do hủy.');

        return $this->act(fn () => $this->tasks->cancel($task, $data['reason'], $request->user()), 'Đã hủy việc.', true);
    }

    public function reopen(Request $request, int $task): RedirectResponse
    {
        return $this->act(fn () => $this->tasks->reopen($task, $request->user()), 'Đã mở lại việc.');
    }

    /** Chạy một thao tác rồi quay lại trang. Không còn quyền hoặc việc vừa đổi trạng thái thì báo câu dễ hiểu, trang tự hiện dữ liệu mới. */
    private function act(callable $do, string $done, bool $dialog = false): RedirectResponse
    {
        try {
            $do();
        } catch (AuthorizationException $e) {
            return redirect()->route('tasks.index')->with('error', $e->getMessage());
        } catch (ValidationException $e) {
            if ($dialog) {
                throw $e; // hộp thoại đang mở hiện lỗi ngay ở ô đó
            }

            return back()->with('error', (string) collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $done);
    }

    /** Người bán hàng hoặc xem hóa đơn mới giao việc từ hóa đơn được. */
    private function canUseSale(Request $request): bool
    {
        return $request->user()->can('sales.view') || $request->user()->can('sales.pos');
    }

    /** @return array{reason: string} */
    private function reason(Request $request, string $required): array
    {
        return $request->validate(['reason' => ['required', 'string', 'max:500']], [
            'reason.required' => $required,
            'reason.max' => 'Lý do tối đa 500 ký tự.',
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'staff' => ['required', 'array', 'min:1', 'max:'.TaskService::MAX_STAFF],
            'staff.*' => ['integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'regex:/^\d{8,11}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'line_ids' => ['nullable', 'array', 'max:500'],
            'line_ids.*' => ['integer'],
        ], [
            'title.required' => 'Vui lòng nhập việc cần làm.',
            'title.max' => 'Việc cần làm tối đa 150 ký tự.',
            'staff.required' => 'Chọn ít nhất một nhân viên.',
            'staff.max' => 'Tối đa '.TaskService::MAX_STAFF.' nhân viên cho một việc.',
            'staff.*' => 'Danh sách nhân viên không hợp lệ.',
            'date.required' => 'Vui lòng chọn ngày làm.',
            'date.date_format' => 'Ngày làm không hợp lệ.',
            'time.date_format' => 'Giờ làm không hợp lệ (dạng 09:30).',
            'customer_name.max' => 'Tên khách tối đa 255 ký tự.',
            'customer_phone.regex' => 'Số điện thoại chưa đúng, cần đủ 10 số.',
            'address.max' => 'Địa chỉ tối đa 255 ký tự.',
            'note.max' => 'Ghi chú tối đa 1000 ký tự.',
        ]);
    }
}
