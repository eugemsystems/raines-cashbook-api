<?php

namespace Database\Seeders;

use App\Models\ChangelogEntry;
use Illuminate\Database\Seeder;

/** Publishes the help articles and What's New entries that ship with this version. Safe to run on every deploy. */
class ProductContentSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(HelpContentSeeder::class);

        // Oldest first, so the entry at the top of the file is listed first.
        foreach (array_reverse((array) config('release_notes')) as $note) {
            ChangelogEntry::query()->firstOrCreate(
                ['title' => $note['title']],
                ['body_md' => $note['body_md'], 'badge' => $note['badge'] ?? null, 'published_at' => min(now(), now()->parse($note['date']))],
            );
        }
    }
}
