<?php

namespace App\Modules\Customers\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

/** Xóa khách hàng (`customers`); `customer_debts`: sổ công nợ + đưa chi tiêu, nợ của khách về 0. */
class CustomerWipe implements WipesData
{
    public function counts(string $set): array
    {
        return $set === 'customers'
            ? ['khách hàng' => DB::table('customers')->count()]
            : ['lần ghi công nợ' => DB::table('customer_debt_entries')->count()];
    }

    public function wipe(string $set): array
    {
        if ($set === 'customer_debts') {
            DB::table('customer_debt_entries')->delete();
            DB::table('customers')->update(['total_spent' => 0, 'debt_balance' => 0]);

            return [];
        }

        $images = DB::table('customers')->where('avatar', 'like', 'uploads/%')->pluck('avatar')->all();
        DB::table('customers')->delete();

        return $images;
    }
}
