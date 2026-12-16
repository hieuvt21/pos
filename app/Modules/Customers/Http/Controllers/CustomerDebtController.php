<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\Money;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Thu nợ khách (khách trả bớt hoặc trả hết công nợ). */
class CustomerDebtController extends Controller
{
    public function store(Request $request, Customer $customer, CustomerService $customers): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999', 'decimal:0,2'],
            'payment_method' => ['required', Rule::in(PaymentMethods::keys())],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'amount.required' => 'Vui lòng nhập số tiền thu.',
            'amount.numeric' => 'Số tiền phải là số.',
            'amount.gt' => 'Số tiền thu phải lớn hơn 0.',
            'amount.max' => 'Số tiền quá lớn.',
            'amount.decimal' => 'Số tiền tối đa 2 chữ số thập phân.',
            'payment_method.required' => 'Vui lòng chọn phương thức thanh toán.',
            'payment_method.in' => 'Phương thức thanh toán không hợp lệ.',
            'note.max' => 'Ghi chú tối đa 500 ký tự.',
        ]);

        try {
            $customers->receiveDebt($customer->id, (float) $data['amount'], $data['payment_method'], $request->user()->id, $data['note'] ?? null);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return back()->with('success', 'Đã thu nợ '.Money::format((float) $data['amount']).'.');
    }
}
