<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes `content_entries`. Nothing in the live read path resolves it
 * (PageResource / ContentModule always read `pages.content` directly), so
 * the table only ever mattered to the dead PagePresetService / PageCacheService.
 *
 * Before dropping, back-fill `pages.content` for any "module/content" page
 * that still points at a content_entries row but has a null `content` column
 * (the historical migration 2026_02_09_100000 moved content out of the page
 * and into content_entries) — otherwise those pages would render empty.
 *
 * See docs/page-builder-review.md, section 3 ("Mapa bytów treści").
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('content_entries')) {
            $pages = DB::table('pages')
                ->where('page_type', 'module')
                ->where('module_name', 'content')
                ->whereNull('content')
                ->get(['id', 'module_config']);

            foreach ($pages as $page) {
                $config = json_decode((string) $page->module_config, true);
                $contentId = $config['content_id'] ?? null;

                if (! $contentId) {
                    continue;
                }

                $entry = DB::table('content_entries')->where('id', $contentId)->first(['content']);

                if ($entry === null) {
                    continue;
                }

                DB::table('pages')->where('id', $page->id)->update([
                    'content' => $entry->content,
                ]);
            }
        }

        Schema::dropIfExists('content_entries');
    }

    public function down(): void
    {
        Schema::create('content_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->longText('content');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });
    }
};
