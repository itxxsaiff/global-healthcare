<?php

namespace Database\Seeders;

use App\Models\Page;
use App\Support\LegalPages;
use Illuminate\Database\Seeder;

/**
 * Legal and policy pages (text in resources/legal/). Only inserts if missing so
 * admin edits are never overwritten. Have them reviewed before relying on them.
 */
class PageSeeder extends Seeder
{
    public function run(): void
    {
        foreach (LegalPages::all() as $slug => [$title, $meta, $body]) {
            Page::query()->firstOrCreate(['slug' => $slug], [
                'title' => $title,
                'meta_description' => $meta,
                'body' => $body,
            ]);
        }
    }
}
