<?php

namespace App\Modules\Customers\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\DocumentNumber;
use App\Modules\Customers\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Form thêm / sửa khách đầy đủ thông tin (giao diện: Components/CustomerFormDialog.vue), dùng ở trang Khách hàng và ô tìm
 * khách của trang Bán hàng. API công khai: module khác được gọi.
 */
class CustomerForm
{
    private const KEY = 'customer_form';

    /** Dữ liệu form cần: ảnh có sẵn, nghề nghiệp hay dùng, giới tính chọn sẵn. @return array{avatarPresets: list<array>, occupations: list<string>, defaultGender: ?string} */
    public function options(): array
    {
        return [
            'avatarPresets' => Customer::avatarPresets(),
            // Nghề nghiệp đã dùng nhiều nhất trong cửa hàng, để gợi ý nhanh
            'occupations' => Customer::query()
                ->whereNotNull('occupation')
                ->where('occupation', '!=', '')
                ->groupBy('occupation')
                ->orderByRaw('count(*) desc')
                ->limit(30)
                ->pluck('occupation')
                ->all(),
            'defaultGender' => $this->defaultGender(),
        ];
    }

    /** Giới tính chọn sẵn khi thêm khách (đặt ở Cài đặt bán hàng), null = không chọn sẵn. */
    public function defaultGender(): ?string
    {
        $gender = Setting::json(self::KEY, [])['default_gender'] ?? null;

        return in_array($gender, Customer::GENDERS, true) ? $gender : null;
    }

    public function setDefaultGender(?string $gender): void
    {
        Setting::putJson(self::KEY, ['default_gender' => in_array($gender, Customer::GENDERS, true) ? $gender : null]);
    }

    public function create(Request $request): Customer
    {
        $customer = Customer::create($this->validated($request) + ['code' => DocumentNumber::next('customer')]);
        $this->applyAvatar($request, $customer);
        $this->defaultAvatar($customer);

        return $customer;
    }

    public function update(Request $request, Customer $customer): void
    {
        $customer->update($this->validated($request, $customer));
        $this->applyAvatar($request, $customer);
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'phone' => preg_replace('/\D+/', '', (string) $request->input('phone')) ?: null,
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['nullable', Rule::in(Customer::GENDERS)],
            'phone' => ['nullable', 'digits:10', Rule::unique('customers', 'phone')->ignore($customer?->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:2000'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'birth_year' => ['nullable', 'integer', 'between:1900,'.now()->year],
            'avatar_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'avatar_preset' => ['nullable', Rule::in(Customer::avatarPresetKeys())],
            'remove_avatar' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Vui lòng nhập họ tên.',
            'phone.digits' => 'Số điện thoại gồm đúng 10 số.',
            'phone.unique' => 'Số điện thoại này đã có khách hàng khác sử dụng.',
            'birth_date.date_format' => 'Ngày sinh không hợp lệ.',
            'birth_date.before_or_equal' => 'Ngày sinh không được ở tương lai.',
            'birth_year.integer' => 'Năm sinh không hợp lệ.',
            'birth_year.between' => 'Năm sinh phải từ 1900 đến năm hiện tại.',
            'avatar_file.image' => 'Ảnh đại diện phải là JPG, PNG hoặc WebP.',
            'avatar_file.mimes' => 'Ảnh đại diện phải là JPG, PNG hoặc WebP.',
            'avatar_file.max' => 'Ảnh đại diện tối đa 2 MB.',
        ]);

        // Có đủ ngày sinh thì lấy năm từ đó; chỉ có năm thì để trống ngày.
        if (! empty($data['birth_date'])) {
            $data['birth_year'] = (int) substr($data['birth_date'], 0, 4);
        } else {
            $data['birth_date'] = null;
        }

        return Arr::except($data, ['avatar_file', 'avatar_preset', 'remove_avatar']);
    }

    /** Chưa có ảnh nhưng đã chọn giới tính: dùng ảnh nam/nữ mặc định. */
    private function defaultAvatar(Customer $customer): void
    {
        $key = Customer::GENDER_AVATARS[$customer->gender] ?? null;
        if (! $customer->avatar && $key) {
            $customer->update(['avatar' => 'preset:'.$key]);
        }
    }

    /** Ảnh tải lên > ảnh có sẵn > xóa ảnh. */
    private function applyAvatar(Request $request, Customer $customer): void
    {
        if ($request->hasFile('avatar_file')) {
            $file = $request->file('avatar_file');
            $name = Str::uuid().'.'.$file->extension();
            $file->move(public_path('uploads/avatars'), $name);

            $customer->deleteUploadedAvatar();
            $customer->avatar = 'uploads/avatars/'.$name;
        } elseif ($request->filled('avatar_preset')) {
            $customer->deleteUploadedAvatar();
            $customer->avatar = 'preset:'.$request->input('avatar_preset');
        } elseif ($request->boolean('remove_avatar')) {
            $customer->deleteUploadedAvatar();
            $customer->avatar = null;
        } else {
            return;
        }

        $customer->save();
    }
}
