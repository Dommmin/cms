<?php

declare(strict_types=1);

namespace App\Services\PageBuilder;

use App\Models\BlockRelation;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageSection;
use Illuminate\Database\Eloquent\Collection;

/**
 * Builds an in-memory `sections`/`blocks`/`relations` relation tree from a page's
 * `builder_snapshot`, without touching `page_sections`/`page_blocks`. Used by the preview
 * endpoint so a published page's preview shows the draft, while the public render still reads
 * the live tables untouched.
 *
 * Produces the same relation shape `PageResource` expects from a real `->load([...])` call
 * (`relationLoaded('sections')`, `section->relationLoaded('blocks')`, `block->relations`), so
 * the resource needs no draft-awareness of its own.
 */
class PageDraftHydrator
{
    public function hydrate(Page $page): Page
    {
        $sections = collect($page->builder_snapshot['sections'] ?? [])
            ->filter(fn (array $section): bool => $section['is_active'] ?? true)
            ->sortBy('position')
            ->values()
            ->map(fn (array $section): PageSection => $this->buildSection($page, $section));

        $page->setRelation('sections', new Collection($sections->all()));

        return $page;
    }

    /**
     * @param  array<string, mixed>  $sectionData
     */
    private function buildSection(Page $page, array $sectionData): PageSection
    {
        $section = new PageSection();
        $section->forceFill([
            'page_id' => $page->id,
            'section_type' => $sectionData['section_type'] ?? null,
            'layout' => $sectionData['layout'] ?? 'default',
            'variant' => $sectionData['variant'] ?? null,
            'settings' => $sectionData['settings'] ?? null,
            'position' => $sectionData['position'] ?? 0,
            'is_active' => $sectionData['is_active'] ?? true,
        ]);
        $section->exists = true;
        $section->id = $sectionData['id'] ?? null;

        $blocks = collect($sectionData['blocks'] ?? [])
            ->filter(fn (array $block): bool => $block['is_active'] ?? true)
            ->sortBy('position')
            ->values()
            ->map(fn (array $block): PageBlock => $this->buildBlock($page, $section, $block));

        $section->setRelation('blocks', new Collection($blocks->all()));

        return $section;
    }

    /**
     * @param  array<string, mixed>  $blockData
     */
    private function buildBlock(Page $page, PageSection $section, array $blockData): PageBlock
    {
        $block = new PageBlock();
        $block->forceFill([
            'page_id' => $page->id,
            'section_id' => $section->id,
            'type' => $blockData['type'] ?? '',
            'configuration' => $blockData['configuration'] ?? null,
            'schema_version' => (int) ($blockData['schema_version'] ?? 1),
            'position' => $blockData['position'] ?? 0,
            'is_active' => $blockData['is_active'] ?? true,
            'reusable_block_id' => $blockData['reusable_block_id'] ?? null,
        ]);
        $block->exists = true;
        $block->id = $blockData['id'] ?? null;

        $relations = collect($blockData['relations'] ?? [])
            ->sortBy('position')
            ->values()
            ->map(function (array $relationData) use ($block): BlockRelation {
                $relation = new BlockRelation();
                $relation->forceFill([
                    'page_block_id' => $block->id,
                    'relation_type' => $relationData['relation_type'] ?? '',
                    'relation_id' => $relationData['relation_id'] ?? 0,
                    'relation_key' => $relationData['relation_key'] ?? null,
                    'position' => $relationData['position'] ?? 0,
                    'metadata' => $relationData['metadata'] ?? null,
                ]);
                $relation->exists = true;
                $relation->id = $relationData['id'] ?? null;

                return $relation;
            });

        $block->setRelation('relations', new Collection($relations->all()));

        return $block;
    }
}
