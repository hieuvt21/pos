<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Customers\Services\CustomerForm;
use App\Modules\Sales\Support\SaleAssignment;
use App\Modules\Sales\Support\SalesSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Bán hàng → Cài đặt bán hàng. */
class SalesSettingsController extends Controller
{
    private const NO_GENDER = 'none';

    public function edit(CustomerForm $customers): Response
    {
        return Inertia::render('Sales/Settings', [
            'settings' => SalesSettings::get(),
            'defaultGender' => $customers->defaultGender() ?? self::NO_GENDER,
            'tabs' => $this->options(SalesSettings::tabs()),
            'sorts' => $this->options(SalesSettings::SORTS),
            'paymentMethods' => PaymentMethods::options(),
            'canAssignStaff' => SaleAssignment::available(), // false: khóa nút, cần bật Giao việc trước
        ]);
    }

    public function update(Request $request, CustomerForm $customers): RedirectResponse
    {
        $data = $request->validate([
            'default_tab' => ['required', Rule::in(array_keys(SalesSettings::tabs()))],
            'show_out_of_stock' => ['required', 'boolean'],
            'layout' => ['required', Rule::in(SalesSettings::LAYOUTS)],
            'sort' => ['required', Rule::in(array_keys(SalesSettings::SORTS))],
            'payment_method' => ['required', Rule::in(PaymentMethods::keys())],
            'auto_print' => ['required', 'boolean'],
            'beep' => ['required', 'boolean'],
            'edit_price' => ['required', 'boolean'],
            'assign_staff' => ['sometimes', 'boolean'],
            'default_gender' => ['required', Rule::in([self::NO_GENDER, 'male', 'female'])],
        ], [
            'default_tab.*' => 'Hãy chọn danh mục mặc định.',
            'layout.*' => 'Hãy chọn mẫu giao diện.',
            'sort.*' => 'Hãy chọn thứ tự hàng.',
            'payment_method.*' => 'Hãy chọn hình thức thanh toán mặc định.',
            'default_gender.*' => 'Hãy chọn giới tính chọn sẵn khi thêm khách.',
        ]);

        if (! SaleAssignment::available()) {
            unset($data['assign_staff']);
        }
        foreach (array_intersect(['show_out_of_stock', 'auto_print', 'beep', 'edit_price', 'assign_staff'], array_keys($data)) as $key) {
            $data[$key] = (bool) $data[$key];
        }
        SalesSettings::put(Arr::except($data, 'default_gender'));
        $customers->setDefaultGender($data['default_gender']); // của form thêm khách, dùng chung với trang Khách hàng

        return back()->with('success', 'Đã lưu cài đặt bán hàng.');
    }

    /** @param  array<string, string>  $labels  @return list<array{value: string, label: string}> */
    private function options(array $labels): array
    {
        return array_map(fn (string $value) => ['value' => $value, 'label' => $labels[$value]], array_keys($labels));
    }
}
