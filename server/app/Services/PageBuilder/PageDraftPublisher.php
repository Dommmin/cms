<?php

declare(strict_types=1);

namespace App\Services\PageBuilder;

use App\Models\Page;
use App\Models\PageVersion;
use App\Services\PageBuilderSyncService;
use App\Services\PageVersionService;
use Illuminate\Support\Facades\DB;

/**
 * Owns the draft/live boundary for the page builder: `pages.builder_snapshot` is the draft,
 * `page_sections`/`page_blocks` are live. Autosave and manual "Save" only ever touch the draft
 * for a published page — this service is the only place that pushes a draft to live.
 */
class PageDraftPublisher
{
    public function __construct(
        private readonly PageBuilderSyncService $syncService,
        private readonly PageVersionService $versionService,
    ) {}

    /**
     * Whether a builder save should sync `builder_snapshot` straight into the live
     * `page_sections`/`page_blocks` tables. True for unpublished pages (nothing to protect
     * from a half-finished edit yet); false once a page is live, where sync only happens
     * via {@see publish()}.
     */
    public function shouldSyncImmediately(Page $page): bool
    {
        return ! $page->is_published;
    }

    /**
     * Push the current draft (`builder_snapshot`) to the live tables and mark the page published.
     * Uses {@see PageBuilderSyncService::sync()}, which updates/creates/deletes by matching
     * existing row IDs, so section/block IDs referenced elsewhere (e.g. still-open builder tabs,
     * `?block=` deep links) survive a publish instead of being destroyed and recreated.
     */
    public function publish(Page $page, ?int $userId = null): PageVersion
    {
        return DB::transaction(function () use ($page, $userId): PageVersion {
            if ($page->builder_snapshot !== null) {
                $this->syncService->sync($page, $page->builder_snapshot);
            }

            $version = $this->versionService->createVersion(
                page: $page->fresh() ?? $page,
                userId: $userId,
                changeNote: 'Publish',
                isAutosave: false,
                source: 'publish',
            );

            $page->forceFill([
                'is_published' => true,
                'published_at' => now(),
                'published_version_id' => $version->id,
                'draft_version_id' => null,
                'has_unpublished_changes' => false,
            ])->save();

            return $version;
        });
    }
}
