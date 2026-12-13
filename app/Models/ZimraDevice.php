<?php

namespace App\Models;

use App\Concerns\BelongsToBusiness;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $business_id
 * @property string $environment
 * @property int|null $device_id
 * @property string|null $serial_no
 * @property string|null $model_name
 * @property string|null $model_version
 * @property string|null $activation_key
 * @property string|null $private_key
 * @property string|null $certificate
 * @property CarbonInterface|null $certificate_valid_till
 * @property string $status
 * @property string $mode
 * @property array<string, mixed>|null $config
 * @property string|null $qr_url
 * @property string|null $default_hs_code
 * @property bool $auto_close_day
 * @property string $close_time
 * @property int|null $fiscal_day_no
 * @property string $fiscal_day_status
 * @property CarbonInterface|null $fiscal_day_opened_at
 * @property string|null $fiscal_day_date
 * @property int $receipt_counter
 * @property int $last_global_no
 * @property string|null $last_hash
 * @property array<string, array<string, mixed>>|null $day_counters
 * @property string|null $last_error
 */
class ZimraDevice extends Model
{
    use BelongsToBusiness;

    protected $guarded = ['id'];

    protected $hidden = ['activation_key', 'private_key'];

    protected function casts(): array
    {
        return [
            'activation_key' => 'encrypted', 'private_key' => 'encrypted',
            'certificate_valid_till' => 'datetime', 'config_synced_at' => 'datetime', 'fiscal_day_opened_at' => 'datetime',
            'config' => 'array', 'day_counters' => 'array', 'auto_close_day' => 'boolean',
            'device_id' => 'integer', 'fiscal_day_no' => 'integer', 'receipt_counter' => 'integer', 'last_global_no' => 'integer',
        ];
    }

    public function isRegistered(): bool
    {
        return $this->status === 'registered' && $this->certificate !== null && $this->private_key !== null;
    }

    public function dayIsOpen(): bool
    {
        return in_array($this->fiscal_day_status, ['FiscalDayOpened', 'FiscalDayCloseFailed'], true);
    }
}
