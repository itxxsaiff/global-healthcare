<?php

use App\Models\Page;
use App\Support\LegalPages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;

/**
 * Safepay website checklist: refreshes Terms, Privacy and Refund & Cancellation, and adds
 * the Complaints and Service Delivery pages. The previous text of each page is saved to
 * storage/app/page-backups/ first, so nothing an admin wrote is lost.
 */
return new class extends Migration
{
    private function backupDir(): string
    {
        return storage_path('app/page-backups');
    }

    public function up(): void
    {
        File::ensureDirectoryExists($this->backupDir());

        foreach (LegalPages::all() as $slug => [$title, $meta, $body]) {
            $page = Page::query()->where('slug', $slug)->first();
            if ($page) {
                File::put($this->backupDir()."/{$slug}-before-2026-12-03.html", (string) $page->body);
                $page->forceFill(['title' => $title, 'meta_description' => $meta, 'body' => $body])->save();
            } else {
                Page::query()->create(['slug' => $slug, 'title' => $title, 'meta_description' => $meta, 'body' => $body]);
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(LegalPages::PAGES) as $slug) {
            $backup = $this->backupDir()."/{$slug}-before-2026-12-03.html";
            if (File::exists($backup)) {
                Page::query()->where('slug', $slug)->update(['body' => File::get($backup)]);
            } elseif (in_array($slug, ['complaints', 'service-delivery'], true)) {
                Page::query()->where('slug', $slug)->delete();
            }
        }
    }
};
