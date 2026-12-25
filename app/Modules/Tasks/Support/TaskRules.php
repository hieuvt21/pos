<?php

namespace App\Modules\Tasks\Support;

use App\Modules\Tasks\Services\TaskService;

/** Luật kiểm tra dữ liệu giao việc, dùng chung cho hộp Giao việc và màn Bán hàng (SaleTaskAssigner). */
final class TaskRules
{
    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'staff' => ['required', 'array', 'min:1', 'max:'.TaskService::MAX_STAFF],
            'staff.*' => ['integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'regex:/^\d{8,11}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'line_ids' => ['nullable', 'array', 'max:500'],
            'line_ids.*' => ['integer'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'title.required' => 'Vui lòng nhập việc cần làm.',
            'title.max' => 'Việc cần làm tối đa 150 ký tự.',
            'staff.required' => 'Chọn ít nhất một nhân viên.',
            'staff.max' => 'Tối đa '.TaskService::MAX_STAFF.' nhân viên cho một việc.',
            'staff.*' => 'Danh sách nhân viên không hợp lệ.',
            'date.required' => 'Vui lòng chọn ngày làm.',
            'date.date_format' => 'Ngày làm không hợp lệ.',
            'time.date_format' => 'Giờ làm không hợp lệ (dạng 09:30).',
            'customer_name.max' => 'Tên khách tối đa 255 ký tự.',
            'customer_phone.regex' => 'Số điện thoại chưa đúng, cần đủ 10 số.',
            'address.max' => 'Địa chỉ tối đa 255 ký tự.',
            'note.max' => 'Ghi chú tối đa 1000 ký tự.',
        ];
    }
}
