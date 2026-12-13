<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $business_category_id
 * @property string $name
 * @property int $sort
 */
class PaymentModeTemplate extends Model
{
    protected $guarded = ['id'];
}
