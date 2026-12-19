<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Một máy (trình duyệt) đã bật nhận thông báo đẩy. */
#[Fillable(['user_id', 'endpoint_hash', 'endpoint', 'p256dh', 'auth', 'app', 'device', 'user_agent', 'last_used_at'])]
class PushSubscription extends Model
{
    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }
}
