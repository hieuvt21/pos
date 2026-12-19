<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\AppCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Hệ thống → Cài đặt app, phần Bộ nhớ đệm: bật / tắt cho cả cửa hàng, xóa cache mọi máy. */
class AppCacheController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        AppCache::toggle((bool) $data['enabled']);

        return back()->with('success', $data['enabled'] ? 'Đã bật bộ nhớ đệm.' : 'Đã tắt bộ nhớ đệm.');
    }

    public function clear(): RedirectResponse
    {
        AppCache::clear();

        return back()->with('success', 'Đã xóa. Máy khác tự xóa ở lần mở app kế tiếp.');
    }
}
