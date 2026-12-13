<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property int $category_id
 * @property string $title
 * @property string $body_md
 * @property bool $is_published
 * @property int $sort
 */
class HelpArticle extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }
}
