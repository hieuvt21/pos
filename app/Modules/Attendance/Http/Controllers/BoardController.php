<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Đường dẫn cũ của trang "Theo ngày". Từ 17/12/2026 phần này nằm cuối trang Chấm công (quyết định #89):
 * chuyển về đó, giữ ngày đang xem, cuộn tới phần Theo ngày (hoặc tới mục Yêu cầu sửa giờ khi có #yeu-cau).
 */
class BoardController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $date = (string) $request->query('date');
        $params = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? ['date' => $date] : [];

        return redirect()->to(route('attendance.index', $params).'#theo-ngay');
    }
}
