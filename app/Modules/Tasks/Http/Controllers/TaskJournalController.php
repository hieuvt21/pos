<?php

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Tasks\Services\TaskJournal;
use App\Modules\Tasks\Services\TaskQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Trang "Nhật ký công việc": mỗi ngày nhân viên nào làm gì. */
class TaskJournalController extends Controller
{
    public function index(Request $request, TaskJournal $journal): Response
    {
        $user = $request->user();
        $text = fn (string $k) => is_string($request->query($k)) ? $request->query($k) : null;
        $period = Period::make($text('period') ?? 'today', $text('from'), $text('to'));
        $picks = TaskQuery::picksStaff($user);
        $staff = $picks && ctype_digit((string) $text('staff')) ? (int) $text('staff') : null;

        return Inertia::render('Tasks/Journal', [
            'journal' => $journal->build($period, $staff, $user, max(1, (int) $text('page'))),
            'period' => $period->toArray(),
            'today' => now()->toDateString(),
            'maxDays' => Period::MAX_DAYS,
            'staffId' => $staff,
            'staffOptions' => $picks ? StaffDirectory::profiles(StaffDirectory::idsCan('tasks.work')) : [],
        ]);
    }
}
