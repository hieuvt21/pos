<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\Period;
use App\Modules\Reports\Services\StoreOverview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trang Cửa hàng (trang chủ sau đăng nhập). Có quyền `reports.view`: báo cáo theo kỳ đầy đủ.
 * Không có: bản rút gọn (bán hôm nay của chính mình) và các khối "Cần chú ý" theo quyền.
 */
class StoreController extends Controller
{
    public function __invoke(Request $request, StoreOverview $overview): Response
    {
        $user = $request->user();
        $full = $user->can('reports.view');

        $props = [
            'mode' => $full ? 'full' : 'basic',
            'today' => now()->toDateString(),
            'attention' => $overview->attention($user),
        ];

        if ($full) {
            $period = Period::make($this->text($request, 'period'), $this->text($request, 'from'), $this->text($request, 'to'));
            $props['period'] = $period->toArray();
            $props['maxDays'] = Period::MAX_DAYS;
            $props['report'] = $overview->report($period, $user->can('inventory.cost'), $request->boolean('fresh') || $request->hasHeader('X-Report-Fresh'));
            $props['recent'] = $user->can('sales.view') ? $overview->recent(8) : null;
        } else {
            $props['mine'] = $overview->mine($user);
            $props['recent'] = $user->can('sales.view') ? $overview->recent(5, $user->id) : null;
        }

        return Inertia::render('Reports/Store', $props);
    }

    private function text(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }
}
