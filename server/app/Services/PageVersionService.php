<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BlockRelation;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageSection;
use App\Models\PageVersion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PageVersionService
{
    /**
     * Create a new version snapshot of a page
     */
    public function createVersion(
        Page $page,
        ?int $userId = null,
        ?string $changeNote = null,
        bool $isAutosave = false,
        string $source = 'manual',
    ): PageVersion {
        $versionNumber = $this->getNextVersionNumber($page);

        $snapshot = [
            'page' => $page->toArray(),
            'sections' => $this->buildSectionsSnapshot($page),
            'legacy_blocks' => $page->allBlocks()->get()->map(fn ($block) => $block->toArray())->all(),
            'created_at' => now()->toIso8601String(),
        ];

        return PageVersion::query()->create([
            'page_id' => $page->id,
            'version_number' => $versionNumber,
            'snapshot' => $snapshot,
            'created_by' => $userId ?? Auth::id(),
            'change_note' => $changeNote,
            'is_autosave' => $isAutosave,
            'source' => $source,
        ]);
    }

    /**
     * Save current state as draft version
     */
    public function saveDraft(Page $page, ?int $userId = null, ?string $changeNote = null): PageVersion
    {
        $version = $this->createVersion($page, $userId, $changeNote);

        $page->update([
            'draft_version_id' => $version->id,
        ]);

        return $version;
    }

    /**
     * Publish a version (make it live)
     */
    public function publishVersion(Page $page, PageVersion $version): void
    {
        DB::transaction(function () use ($page, $version): void {
            // Restore page from snapshot
            $snapshot = $version->snapshot;
            $pageData = $snapshot['page'];

            // Update page with snapshot data
            $page->update([
                'title' => $pageData['title'],
                'slug' => $pageData['slug'],
                'content' => $pageData['content'] ?? null,
                'excerpt' => $pageData['excerpt'] ?? null,
                'layout' => $pageData['layout'],
                'page_type' => $pageData['page_type'],
                'module_name' => $pageData['module_name'] ?? null,
                'module_config' => $pageData['module_config'] ?? null,
                'is_published' => true,
                'published_at' => now(),
                'published_version_id' => $version->id,
            ]);

            // Restore blocks if page is blocks type
            if ($page->isBlocksType()) {
                // Delete existing sections and blocks
                $page->allBlocks()->delete();
                $page->allSections()->delete();

                // Restore from section snapshot if available
                if (isset($snapshot['sections']) && is_array($snapshot['sections']) && $snapshot['sections'] !== []) {
                    foreach ($snapshot['sections'] as $sectionData) {
                        /** @var PageSection $section */
                        $section = $page->allSections()->create([
                            'section_type' => $sectionData['section']['section_type'] ?? null,
                            'layout' => $sectionData['section']['layout'] ?? 'default',
                            'variant' => $sectionData['section']['variant'] ?? null,
                            'settings' => $sectionData['section']['settings'] ?? null,
                            'position' => $sectionData['section']['position'] ?? 0,
                            'is_active' => $sectionData['section']['is_active'] ?? true,
                        ]);

                        foreach ($sectionData['blocks'] ?? [] as $blockData) {
                            $section->allBlocks()->create([
                                'page_id' => $page->id,
                                'type' => $blockData['type'],
                                'configuration' => $blockData['configuration'],
                                'position' => $blockData['position'],
                                'is_active' => $blockData['is_active'] ?? true,
                            ]);
                        }
                    }
                } elseif (isset($snapshot['legacy_blocks'])) {
                    // Fallback: create a single default section for legacy blocks
                    /** @var PageSection $section */
                    $section = $page->allSections()->create([
                        'section_type' => null,
                        'layout' => 'default',
                        'position' => 0,
                        'is_active' => true,
                    ]);

                    foreach ($snapshot['legacy_blocks'] as $blockData) {
                        $section->allBlocks()->create([
                            'page_id' => $page->id,
                            'type' => $blockData['type'],
                            'configuration' => $blockData['configuration'],
                            'position' => $blockData['position'],
                            'is_active' => $blockData['is_active'] ?? true,
                        ]);
                    }
                }
            }

            // Clear draft version
            $page->update(['draft_version_id' => null]);
        });
    }

    /**
     * Restore page to a specific version. Also overwrites `builder_snapshot` with the restored
     * live content — otherwise the next autosave would look like a draft that "undoes" the
     * restore, since the draft would still hold whatever was in the builder before it ran.
     */
    public function restoreVersion(Page $page, PageVersion $version): void
    {
        $this->publishVersion($page, $version);

        if ($page->isBlocksType()) {
            $page->forceFill([
                'builder_snapshot' => ['sections' => $this->buildSnapshotSectionsFromLiveTables($page->fresh() ?? $page)],
                'has_unpublished_changes' => false,
            ])->save();
        }
    }

    /**
     * Get all versions for a page
     *
     * @return Collection<int, PageVersion>
     */
    public function getVersions(Page $page)
    {
        return PageVersion::query()->where('page_id', $page->id)
            ->orderByDesc('version_number')
            ->with('creator')
            ->get();
    }

    /**
     * Build the `sections` portion of a version snapshot. For blocks-type pages with a
     * builder_snapshot, this records the draft (what the editor actually saved) rather than
     * the live tables — the two only match immediately after a publish.
     *
     * @return array<int, array{section: array<string, mixed>, blocks: array<int, array<string, mixed>>}>
     */
    private function buildSectionsSnapshot(Page $page): array
    {
        if ($page->isBlocksType() && $page->builder_snapshot !== null) {
            $draftSections = $page->builder_snapshot['sections'] ?? [];

            return array_values(array_map(fn (array $section): array => [
                'section' => $section,
                'blocks' => $section['blocks'] ?? [],
            ], $draftSections));
        }

        /** @var Collection<int, PageSection> $sections */
        $sections = $page->allSections()
            ->with('allBlocks')
            ->get();

        return $sections->map(fn (PageSection $section): array => [
            'section' => $section->toArray(),
            'blocks' => $section->allBlocks()->get()->map(fn ($block) => /** @var PageBlock $block */ $block->toArray())->all(),
        ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildSnapshotSectionsFromLiveTables(Page $page): array
    {
        /** @var Collection<int, PageSection> $sections */
        $sections = $page->allSections()->with('allBlocks.relations')->get();

        return $sections->map(fn (PageSection $section): array => [
            'id' => $section->id,
            'section_type' => $section->section_type,
            'layout' => $section->layout,
            'variant' => $section->variant,
            'settings' => $section->settings,
            'position' => $section->position,
            'is_active' => $section->is_active,
            'blocks' => $section->allBlocks->map(fn (PageBlock $block): array => [
                'id' => $block->id,
                'type' => $block->type->value,
                'configuration' => $block->configuration,
                'schema_version' => $block->schema_version,
                'position' => $block->position,
                'is_active' => $block->is_active,
                'reusable_block_id' => $block->reusable_block_id,
                'relations' => (function () use ($block): array {
                    /** @var Collection<int, BlockRelation> $relations */
                    $relations = $block->relations;

                    return $relations->map(fn (BlockRelation $relation): array => [
                        'id' => $relation->id,
                        'relation_type' => $relation->relation_type,
                        'relation_id' => $relation->relation_id,
                        'relation_key' => $relation->relation_key,
                        'position' => $relation->position,
                        'metadata' => $relation->metadata,
                    ])->all();
                })(),
            ])->all(),
        ])->all();
    }

    /**
     * Get next version number for a page
     */
    private function getNextVersionNumber(Page $page): int
    {
        $latestVersion = PageVersion::query()->where('page_id', $page->id)
            ->orderByDesc('version_number')
            ->first();

        return $latestVersion ? $latestVersion->version_number + 1 : 1;
    }
}
