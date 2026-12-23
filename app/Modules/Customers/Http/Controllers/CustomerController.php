<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\CustomerTiers;
use App\Modules\Core\Support\TempPassword;
use App\Modules\Core\Support\UniqueName;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerForm;
use App\Modules\Customers\Services\CustomerLogin;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public const SORTS = ['newest', 'oldest', 'name', 'name_desc', 'age_asc', 'age_desc', 'birthday', 'spent', 'spent_asc'];

    public function index(Request $request, CustomerLogin $login, CustomerForm $form): Response
    {
        $canLogin = $request->user()->can('customers.login');
        $search = trim((string) $request->query('search', ''));
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'newest';
        $scope = in_array($request->query('scope'), ['extra', 'year'], true) ? $request->query('scope') : 'basic';
        $tier = is_numeric($request->query('tier')) ? (int) $request->query('tier') : null;

        $customers = Customer::query()
            ->search($search, $scope)
            ->inTier($tier)
            ->orderedBy($sort)
            ->paginate(UniqueName::perPage($request->query('per_page')))
            ->withQueryString()
            ->through(fn (Customer $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'gender' => $c->gender,
                'avatar' => $c->avatar,
                'avatar_url' => $c->avatar_url,
                'phone' => $c->phone,
                'address' => $c->address,
                'occupation' => $c->occupation,
                'note' => $c->note,
                'birth_date' => $c->birth_date?->format('Y-m-d'),
                'birth_year' => $c->birth_year,
                'birthday_in' => $this->birthdayIn($c->birth_date),
                'total_spent' => (float) $c->total_spent,
                'tier' => CustomerTiers::for($c->total_spent),
                'login' => $canLogin ? $login->state($c) : null, // chỉ người được cấp đăng nhập cho khách mới thấy
            ]);

        $tiers = CustomerTiers::config();

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'filters' => ['search' => $search, 'scope' => $scope, 'sort' => $sort, 'tier' => $tier],
            'tiersEnabled' => $tiers['enabled'],
            'tiers' => $tiers['tiers'],
            'formOptions' => $form->options(),
            'importResult' => session('import_result'),
            'tempPassword' => TempPassword::props(),
        ]);
    }

    /** Chi tiết khách (lịch sử mua hàng) cho khung xem nhanh. */
    public function show(Customer $customer): JsonResponse
    {
        return response()->json($customer->purchaseHistory());
    }

    public function store(Request $request, CustomerForm $form): RedirectResponse
    {
        $form->create($request);

        return redirect()->route('customers.index')->with('success', 'Đã thêm khách hàng.');
    }

    public function update(Request $request, Customer $customer, CustomerForm $form): RedirectResponse
    {
        $form->update($request, $customer);

        return redirect()->route('customers.index')->with('success', 'Đã cập nhật khách hàng.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        if ((float) $customer->total_spent > 0 || (float) $customer->debt_balance != 0.0) {
            return back()->with('error', 'Khách đã có giao dịch, không thể xóa.');
        }

        $customer->deleteUploadedAvatar();
        // Giải phóng số điện thoại (cột phone là duy nhất, kể cả khi đã xóa mềm)
        $customer->forceFill(['phone' => null])->save();
        $customer->delete();

        return redirect()->route('customers.index')->with('success', 'Đã xóa khách hàng.');
    }

    /**
     * Kiểm tra trùng số điện thoại ngay khi nhập.
     * Trả về cùng định dạng với users.check để dùng chung composable useUniqueCheck.
     */
    public function check(Request $request): JsonResponse
    {
        abort_unless($request->input('field') === 'phone', 422);

        $phone = preg_replace('/\D/', '', (string) $request->input('value'));
        $ignore = $request->integer('ignore') ?: null;

        if ($phone === '') {
            return response()->json(['valid' => true, 'available' => true]);
        }
        if (! preg_match('/^\d{10}$/', $phone)) {
            return response()->json(['valid' => false, 'message' => 'Số điện thoại gồm đúng 10 số.']);
        }

        $found = Customer::where('phone', $phone)
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
            ->first(['id', 'name']);

        return response()->json([
            'valid' => true,
            'available' => ! $found,
            'message' => $found ? "Số này đã dùng cho khách \"{$found->name}\"." : null,
        ]);
    }

    /** Số ngày tới sinh nhật kế tiếp (0 = hôm nay); null nếu chưa biết đủ ngày tháng. */
    private function birthdayIn(?CarbonInterface $birth): ?int
    {
        if (! $birth) {
            return null;
        }

        $today = now()->startOfDay();
        $next = $birth->copy()->setYear($today->year)->startOfDay();
        if ($next->lt($today)) {
            $next = $birth->copy()->setYear($today->year + 1)->startOfDay();
        }

        return (int) $today->diffInDays($next);
    }
}
