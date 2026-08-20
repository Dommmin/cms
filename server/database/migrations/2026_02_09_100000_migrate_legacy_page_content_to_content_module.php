<?php

declare(strict_types=1);

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Migrate legacy pages with non-empty content to module "content":
     * create a content_entries row from page.content, set page_type=module,
     * module_name=content, module_config.
     *
     * Writes to `content_entries` via the query builder rather than the
     * ContentEntry model — the model was removed once it became clear the
     * live read path (PageResource) never consulted it, but this historical
     * migration must keep working unchanged for environments that still
     * need to run it.
     */
    public function up(): void
    {
        $pages = Page::query()
            ->whereNotNull('content')
            ->where('content', '!=', '')
            ->where(function ($q): void {
                $q->where('page_type', '!=', 'module')
                    ->orWhereNull('module_name')
                    ->orWhere('module_name', '!=', 'content');
            })
            ->get();

        /** @var Page $page */
        foreach ($pages as $page) {
            $entryId = DB::table('content_entries')->insertGetId([
                'name' => $page->title,
                'content' => $page->content,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $page->update([
                'page_type' => 'module',
                'module_name' => 'content',
                'module_config' => ['content_id' => $entryId],
                'content' => null,
            ]);
        }
    }

    public function down(): void
    {
        // Cannot safely reverse: would need to restore content from ContentEntry.
        // No-op.
    }
};
