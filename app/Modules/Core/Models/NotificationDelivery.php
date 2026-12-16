<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Một lần gửi thông báo qua kênh ngoài app (Telegram, email).
 *
 * @property int $id
 * @property string $channel
 * @property ?int $user_id người nhận tin riêng (null = nhóm / email chung)
 * @property string $type
 * @property string $title
 * @property ?string $body
 * @property ?string $url
 * @property string $status
 * @property ?string $error
 * @property int $attempts
 * @property ?Carbon $sent_at
 * @property Carbon $created_at
 */
class NotificationDelivery extends Model
{
    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'created_at' => 'datetime', 'attempts' => 'integer'];
    }
}
