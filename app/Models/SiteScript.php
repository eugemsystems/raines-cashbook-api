<?php

namespace App\Models;

use App\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Code pasted in the admin, such as a chat widget, that the customer website adds to its pages.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $code
 * @property string $placement head | body
 * @property string $pages home | website | everywhere
 * @property bool $needs_consent
 * @property bool $is_enabled
 * @property int $sort
 * @property int|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class SiteScript extends Model
{
    use HasPublicUlid;

    public const PLACEMENTS = ['head' => 'In the page head', 'body' => 'At the end of the page'];

    public const PAGES = [
        'home' => 'Home page only',
        'website' => 'Every public page (home, contact, legal, sign in, sign up)',
        'everywhere' => 'Everywhere, including inside the app',
    ];

    protected $guarded = ['id'];

    /** The same defaults as the table, so a new script answers with them before it is read back. */
    protected $attributes = ['placement' => 'body', 'pages' => 'home', 'needs_consent' => true, 'is_enabled' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['needs_consent' => 'boolean', 'is_enabled' => 'boolean', 'sort' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
