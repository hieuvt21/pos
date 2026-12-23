<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Customers\Models\Customer;
use App\Modules\Portal\Services\CustomerPortal;
use App\Modules\Sales\Services\CustomerPurchases;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Trang của khách: trang chính, gói, hóa đơn và công nợ. Chỉ đọc, luôn theo khách đang đăng nhập. */
class PortalController extends Controller
{
    public function __construct(private readonly CustomerPortal $portal, private readonly CustomerPurchases $purchases) {}

    public function home(Request $request): Response
    {
        $customer = $this->customer($request);

        return Inertia::render('Portal/Home', [
            'profile' => $this->portal->profile($customer),
            'store' => array_intersect_key(Setting::storeInfo(), ['phone' => 0, 'address' => 0]), // để khách gọi, tìm đường
            'upcoming' => $this->portal->upcoming($customer->id),
            'packages' => $this->portal->packages($customer->id, activeOnly: true),
            'today' => now()->toDateString(),
        ]);
    }

    public function packages(Request $request): Response
    {
        return Inertia::render('Portal/Packages', ['packages' => $this->portal->packages($this->customer($request)->id)]);
    }

    public function purchases(Request $request): Response
    {
        $customer = $this->customer($request);

        return Inertia::render('Portal/Purchases', [
            'sales' => $this->purchases->forCustomer($customer->id),
            'debt' => (float) $customer->debt_balance,
            'debtEntries' => $this->portal->debtEntries($customer->id),
        ]);
    }

    public function purchase(Request $request, int $sale): JsonResponse
    {
        $detail = $this->purchases->detail($this->customer($request)->id, $sale);
        abort_if($detail === null, 404);

        return response()->json($detail);
    }

    private function customer(Request $request): Customer
    {
        return $request->user('customer');
    }
}
