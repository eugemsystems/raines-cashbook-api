<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $business_id
 * @property string $month
 * @property int $messages
 * @property int $tokens
 */
class CoachUsage extends Model
{
    protected $table = 'coach_usage';

    protected $guarded = ['id'];
}
