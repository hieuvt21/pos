<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Sales\Support\SalesSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Bán hàng → Cài đặt bán hàng. */
class SalesSettingsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Sales/Settings', [
            'settings' => SalesSettings::get(),
            'tabs' => $this->options(SalesSettings::tabs()),
            'sorts' => $this->options(SalesSettings::SORTS),
            'paymentMethods' => PaymentMethods::options(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_tab' => ['required', Rule::in(array_keys(SalesSettings::tabs()))],
            'show_out_of_stock' => ['required', 'boolean'],
            'layout' => ['required', Rule::in(SalesSettings::LAYOUTS)],
            'sort' => ['required', Rule::in(array_keys(SalesSettings::SORTS))],
            'payment_method' => ['required', Rule::in(PaymentMethods::keys())],
            'auto_print' => ['required', 'boolean'],
            'beep' => ['required', 'boolean'],
        ], [
            'default_tab.*' => 'Hãy chọn danh mục mặc định.',
            'layout.*' => 'Hãy chọn mẫu giao diện.',
            'sort.*' => 'Hãy chọn thứ tự hàng.',
            'payment_method.*' => 'Hãy chọn hình thức thanh toán mặc định.',
        ]);

        foreach (['show_out_of_stock', 'auto_print', 'beep'] as $key) {
            $data[$key] = (bool) $data[$key];
        }
        SalesSettings::put($data);

        return back()->with('success', 'Đã lưu cài đặt bán hàng.');
    }

    /** @param  array<string, string>  $labels  @return list<array{value: string, label: string}> */
    private function options(array $labels): array
    {
        return array_map(fn (string $value) => ['value' => $value, 'label' => $labels[$value]], array_keys($labels));
    }
}
