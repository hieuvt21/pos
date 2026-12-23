<?php

namespace App\Modules\Customers\Services;

use App\Modules\Core\Support\DocumentNumber;
use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerDebtEntry;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * API công khai của module Khách hàng. Module khác (Bán hàng, Thu chi...) chỉ gọi qua lớp này.
 */
class CustomerService
{
    public function find(int $id): ?Customer
    {
        return Customer::find($id);
    }

    /** Tìm nhanh theo tên, mã, số điện thoại (ô chọn khách ở màn POS). */
    public function search(string $term, int $limit = 10): Collection
    {
        $query = Customer::query()->search($term);

        // Gõ toàn số (vd 4 số cuối điện thoại): khách có SĐT kết thúc bằng số đó lên đầu
        $digits = preg_replace('/\D+/', '', $term);
        if ($digits !== '' && $digits === preg_replace('/[\s.\-]+/', '', trim($term))) {
            $query->orderByRaw('phone like ? desc', ['%'.$digits]);
        }

        return $query->orderedBy('name')->limit($limit)->get();
    }

    /**
     * Id mọi khách khớp tên, mã hoặc số điện thoại (kể cả khách đã xóa), để module khác lọc dữ liệu của mình theo khách.
     *
     * @return list<int>
     */
    public function idsMatching(string $term): array
    {
        return trim($term) === '' ? [] : Customer::withTrashed()->search($term)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Thông tin gọn của nhiều khách (kể cả đã xóa mềm, để xem lại lịch cũ), theo id.
     *
     * @param  array<int|null>  $ids
     * @return array<int, array{id: int, code: string, name: string, phone: ?string, avatar_url: ?string}>
     */
    public function briefs(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        return Customer::withTrashed()->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Customer $c) => [$c->id => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'phone' => $c->phone,
                'avatar_url' => $c->avatar_url,
            ]])->all();
    }

    /** Tên khách theo id (khách đã xóa thì không có trong kết quả). @param array<int|null> $ids @return array<int, string> */
    public function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids === [] ? [] : Customer::whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    /**
     * Thêm nhanh khách chỉ với họ tên và số điện thoại (ô chọn khách ở Lịch hẹn).
     * SĐT bắt buộc, đúng 10 số và chưa có khách nào dùng. Lỗi trả về theo khóa `name` / `phone`.
     *
     * @throws ValidationException
     */
    public function quickCreate(string $name, ?string $phone): Customer
    {
        $data = Validator::make([
            'name' => trim($name),
            'phone' => preg_replace('/\D+/', '', (string) $phone) ?: null,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'digits:10', Rule::unique('customers', 'phone')],
        ], [
            'name.required' => 'Vui lòng nhập họ tên.',
            'name.max' => 'Họ tên tối đa 255 ký tự.',
            'phone.required' => 'Vui lòng nhập số điện thoại.',
            'phone.digits' => 'Số điện thoại gồm đúng 10 số.',
            'phone.unique' => 'Số điện thoại này đã có khách hàng khác sử dụng.',
        ])->validate();

        return Customer::create($data + ['code' => DocumentNumber::next('customer')]);
    }

    /** Cộng dồn tổng chi tiêu khi thanh toán xong. Gọi trong transaction của hóa đơn. */
    public function addSpent(int $id, float $amount): void
    {
        DB::transaction(fn () => Customer::whereKey($id)->lockForUpdate()->firstOrFail()->increment('total_spent', $amount));
    }

    /** Trừ chi tiêu khi trả hàng / hủy hóa đơn (không để âm). */
    public function subtractSpent(int $id, float $amount): void
    {
        DB::transaction(function () use ($id, $amount) {
            $customer = Customer::whereKey($id)->lockForUpdate()->firstOrFail();
            $customer->update(['total_spent' => max(0, (float) $customer->total_spent - $amount)]);
        });
    }

    /** Số khách mới tạo trong khoảng thời gian (không tính khách đã xóa). */
    public function newCount(\DateTimeInterface $from, \DateTimeInterface $to): int
    {
        return Customer::whereBetween('created_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')])->count();
    }

    /**
     * Tổng công nợ khách hiện tại và những khách nợ nhiều nhất (báo cáo).
     *
     * @return array{total: float, count: int, items: list<array{id: int, code: string, name: string, phone: ?string, debt: float}>}
     */
    public function debtOverview(int $limit = 5): array
    {
        $query = Customer::where('debt_balance', '>', 0);

        return [
            'total' => (float) (clone $query)->sum('debt_balance'),
            'count' => (clone $query)->count(),
            'items' => $query->orderByDesc('debt_balance')->orderBy('id')->limit(max(1, $limit))->get()
                ->map(fn (Customer $c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'phone' => $c->phone, 'debt' => (float) $c->debt_balance])
                ->all(),
        ];
    }

    /** Khóa dòng khách để các thao tác cùng khách chạy lần lượt. Gọi trong transaction. */
    public function lock(int $id): void
    {
        Customer::whereKey($id)->lockForUpdate()->firstOrFail(['id']);
    }

    /** Công nợ hiện tại của khách (số tiền khách còn nợ cửa hàng). */
    public function debtBalance(int $id): float
    {
        return (float) Customer::whereKey($id)->value('debt_balance');
    }

    /**
     * Ghi nợ cho khách (mua chịu, trả thiếu). Gọi trong transaction của phiếu phát sinh nợ.
     * `$refType` / `$refId` trỏ về chứng từ gốc, ví dụ ('customer_package', id gói).
     */
    public function addDebt(int $id, float $amount, ?string $refType = null, ?int $refId = null, ?int $userId = null, ?string $note = null): CustomerDebtEntry
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Số tiền ghi nợ phải lớn hơn 0.');
        }

        return $this->postDebt($id, CustomerDebtEntry::TYPE_CHARGE, $amount, null, $refType, $refId, $userId, $note);
    }

    /**
     * Khách trả bớt hoặc trả hết nợ. Ném DomainException nếu số tiền lớn hơn công nợ hiện tại.
     */
    public function receiveDebt(int $id, float $amount, string $method, ?int $userId = null, ?string $note = null, ?string $refType = null, ?int $refId = null): CustomerDebtEntry
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Số tiền thu phải lớn hơn 0.');
        }
        if (! in_array($method, PaymentMethods::keys(), true)) {
            throw new InvalidArgumentException('Phương thức thanh toán không hợp lệ.');
        }

        return $this->postDebt($id, CustomerDebtEntry::TYPE_PAYMENT, -$amount, $method, $refType, $refId, $userId, $note);
    }

    /** Trừ công nợ bằng tiền hoàn trả hàng (không có tiền mặt đi qua quầy). Ghi sổ loại `adjust`, không có phương thức thanh toán. */
    public function offsetDebt(int $id, float $amount, ?string $refType = null, ?int $refId = null, ?int $userId = null, ?string $note = null): CustomerDebtEntry
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Số tiền bù trừ phải lớn hơn 0.');
        }

        return $this->postDebt($id, CustomerDebtEntry::TYPE_ADJUST, -$amount, null, $refType, $refId, $userId, $note);
    }

    /**
     * Lịch sử công nợ mới nhất trước.
     *
     * @return list<array{id: int, type: string, amount: float, balance_after: float, payment_method: ?string, note: ?string, by: ?string, ref_type: ?string, ref_id: ?int, created_at: ?string}>
     */
    public function debtEntries(int $id, int $limit = 30): array
    {
        return CustomerDebtEntry::query()
            ->where('customer_id', $id)
            ->with('creator:id,name')
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (CustomerDebtEntry $e) => [
                'id' => $e->id,
                'type' => $e->type,
                'amount' => $e->amount,
                'balance_after' => $e->balance_after,
                'payment_method' => $e->payment_method,
                'note' => $e->note,
                'by' => $e->creator?->name,
                'ref_type' => $e->ref_type,
                'ref_id' => $e->ref_id,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->all();
    }

    /** Ghi một dòng sổ và cập nhật số dư trong một transaction, khóa dòng khách để hai máy không ghi chồng nhau. */
    private function postDebt(int $id, string $type, float $signed, ?string $method, ?string $refType, ?int $refId, ?int $userId, ?string $note): CustomerDebtEntry
    {
        return DB::transaction(function () use ($id, $type, $signed, $method, $refType, $refId, $userId, $note) {
            $customer = Customer::whereKey($id)->lockForUpdate()->firstOrFail();
            $balance = round((float) $customer->debt_balance + $signed, 2);

            if ($balance < 0) {
                throw new DomainException('Số tiền thu lớn hơn công nợ hiện tại của khách.');
            }

            $customer->forceFill(['debt_balance' => $balance])->save();

            return CustomerDebtEntry::create([
                'customer_id' => $customer->id,
                'type' => $type,
                'amount' => $signed,
                'balance_after' => $balance,
                'ref_type' => $refType,
                'ref_id' => $refId,
                'payment_method' => $method,
                'note' => $note,
                'created_by' => $userId,
            ]);
        });
    }
}
