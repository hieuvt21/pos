<?php

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\Period;
use App\Modules\Tasks\Services\TaskJournal;
use App\Modules\Tasks\Support\JournalAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Nhật ký công việc: danh sách nhân viên, trang riêng của từng người. Ai xem được của ai: JournalAccess. */
class TaskJournalController extends Controller
{
    public function __construct(private readonly TaskJournal $journal) {}

    /** Danh sách nhân viên. Người chỉ được xem của mình thì vào thẳng trang của mình. */
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! JournalAccess::all($user)) {
            return redirect()->route('task_journal.show', ['person' => $user->id] + $request->query());
        }
        $period = $this->period($request);

        return Inertia::render('Tasks/Journal', [
            'people' => $this->journal->people($period),
            'canShare' => JournalAccess::canShare($user),
            'shared' => JournalAccess::shared(),
        ] + $this->shared($period));
    }

    /** `$person`: khóa của TaskJournal (id tài khoản, hoặc 'x...' cho tài khoản đã xóa). */
    public function show(Request $request, string $person): Response
    {
        $user = $request->user();
        abort_unless(JournalAccess::sees($user, $person), 403);
        $period = $this->period($request);
        $journal = $this->journal->person($period, $person, $user, max(1, (int) $this->text($request, 'page')));
        abort_if($journal === null, 404);

        return Inertia::render('Tasks/JournalPerson', [
            'journal' => $journal,
            'mine' => $person === (string) $user->id,
            'canList' => JournalAccess::all($user),
            'canViewSales' => $user->can('sales.view'),
        ] + $this->shared($period));
    }

    /** Hóa đơn người này bán trong một ngày, tải khi bấm mở nhóm (ngày có nhiều hóa đơn). */
    public function sales(Request $request, string $person): JsonResponse
    {
        abort_unless(JournalAccess::sees($request->user(), $person), 403);
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];

        return response()->json($this->journal->sold($person, $date));
    }

    /** Bật / tắt "Cho nhân viên xem nhật ký của nhau" (route đã chặn: chỉ người có `tasks.view`). */
    public function share(Request $request): RedirectResponse
    {
        $on = (bool) $request->validate(['shared' => ['required', 'boolean']])['shared'];
        JournalAccess::share($on);

        return back()->with('success', $on ? 'Nhân viên xem được nhật ký của nhau.' : 'Mỗi nhân viên chỉ xem được nhật ký của mình.');
    }

    private function period(Request $request): Period
    {
        return Period::make($this->text($request, 'period') ?? 'today', $this->text($request, 'from'), $this->text($request, 'to'));
    }

    /** @return array<string, mixed> */
    private function shared(Period $period): array
    {
        return ['period' => $period->toArray(), 'today' => now()->toDateString(), 'maxDays' => Period::MAX_DAYS];
    }

    private function text(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }
}
