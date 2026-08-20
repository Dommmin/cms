<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfills `pages.builder_snapshot` from `page_sections`/`page_blocks`/`block_relations`
 * for any blocks-type page that doesn't have one yet.
 *
 * Part of the draft/live separation (see docs/page-builder-review.md, "Log wdrożenia").
 * From this point on, `builder_snapshot` is the source of truth for the builder/preview,
 * while the live tables back the public storefront render. Every existing page must have
 * a snapshot that matches its current live content, or the preview/draft UI would show
 * it as empty on first load.
 *
 * Idempotent: only touches pages where `builder_snapshot IS NULL`. Data-only migration —
 * `down()` is intentionally a no-op, since a page with a snapshot that mirrors its live
 * content is a strictly valid state, not something that needs reverting.
 */
return new class extends Migration
{
    public function up(): void
    {
        $pages = DB::table('pages')
            ->where('page_type', 'blocks')
            ->whereNull('builder_snapshot')
            ->get(['id']);

        foreach ($pages as $page) {
            $sections = DB::table('page_sections')
                ->where('page_id', $page->id)
                ->orderBy('position')
                ->get();

            $snapshotSections = [];

            foreach ($sections as $section) {
                $blocks = DB::table('page_blocks')
                    ->where('section_id', $section->id)
                    ->orderBy('position')
                    ->get();

                $snapshotBlocks = [];

                foreach ($blocks as $block) {
                    $relations = DB::table('block_relations')
                        ->where('page_block_id', $block->id)
                        ->orderBy('position')
                        ->get();

                    $snapshotBlocks[] = [
                        'id' => $block->id,
                        'type' => $block->type,
                        'configuration' => $block->configuration !== null ? json_decode((string) $block->configuration, true) : null,
                        'schema_version' => $block->schema_version,
                        'position' => $block->position,
                        'is_active' => (bool) $block->is_active,
                        'reusable_block_id' => $block->reusable_block_id,
                        'relations' => $relations->map(fn ($relation): array => [
                            'id' => $relation->id,
                            'relation_type' => $relation->relation_type,
                            'relation_id' => $relation->relation_id,
                            'relation_key' => $relation->relation_key,
                            'position' => $relation->position,
                            'metadata' => $relation->metadata !== null ? json_decode((string) $relation->metadata, true) : null,
                        ])->all(),
                    ];
                }

                $snapshotSections[] = [
                    'id' => $section->id,
                    'section_type' => $section->section_type,
                    'layout' => $section->layout,
                    'variant' => $section->variant,
                    'settings' => $section->settings !== null ? json_decode((string) $section->settings, true) : null,
                    'position' => $section->position,
                    'is_active' => (bool) $section->is_active,
                    'blocks' => $snapshotBlocks,
                ];
            }

            DB::table('pages')->where('id', $page->id)->update([
                'builder_snapshot' => json_encode(['sections' => $snapshotSections]),
            ]);
        }
    }

    public function down(): void
    {
        // Intentional no-op — see class docblock.
    }
};
