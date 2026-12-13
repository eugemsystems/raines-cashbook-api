<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $business_id
 * @property string $email_token
 * @property bool $email_enabled
 * @property bool $whatsapp_enabled
 * @property list<string>|null $allowed_senders
 * @property bool $auto_accept
 * @property string $auto_accept_confidence
 * @property int|null $default_book_id
 */
class InboxSetting extends Model
{
    use BelongsToBusiness;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['email_enabled' => 'boolean', 'whatsapp_enabled' => 'boolean', 'auto_accept' => 'boolean', 'allowed_senders' => 'array'];
    }
}
