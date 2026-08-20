<?php

declare(strict_types=1);

use App\Models\BlockRelation;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageSection;

/**
 * Baseline: verifies the public page render endpoint reads section/block content
 * from the live tables (page_sections/page_blocks), not from builder_snapshot.
 *
 * This must stay green before and after the draft/live separation work — it is
 * the safety net proving existing published pages keep rendering correctly.
 */
it('renders a published page from the live section/block tables', function (): void {
    $page = Page::factory()->published()->create([
        'slug' => ['en' => 'draft-live-baseline'],
        'title' => ['en' => 'Draft Live Baseline'],
        'builder_snapshot' => [
            'sections' => [
                [
                    'section_type' => 'standard',
                    'layout' => 'contained',
                    'variant' => 'light',
                    'is_active' => true,
                    'blocks' => [
                        [
                            'type' => 'rich_text',
                            'configuration' => ['content' => '<p>Draft content — must NOT render</p>'],
                            'is_active' => true,
                            'relations' => [],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $section = PageSection::query()->create([
        'page_id' => $page->id,
        'section_type' => 'standard',
        'layout' => 'contained',
        'variant' => 'light',
        'position' => 0,
        'is_active' => true,
    ]);

    $block = PageBlock::query()->create([
        'page_id' => $page->id,
        'section_id' => $section->id,
        'type' => 'rich_text',
        'configuration' => ['content' => '<p>Live content — must render</p>'],
        'position' => 0,
        'is_active' => true,
    ]);

    BlockRelation::query()->create([
        'page_block_id' => $block->id,
        'relation_type' => 'note',
        'relation_id' => 1,
        'relation_key' => 'test',
        'position' => 0,
    ]);

    $response = $this->getJson('/api/v1/pages/draft-live-baseline')->assertOk();

    $blocks = $response->json('sections.0.blocks');

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]['configuration']['content'])->toBe('<p>Live content — must render</p>')
        ->and($blocks[0]['id'])->toBe($block->id);
});
