<?php

declare(strict_types=1);

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageSection;
use App\Services\PagePreviewService;

it('renders the draft snapshot for a published page preview, not the live tables', function (): void {
    $page = Page::factory()->published()->create([
        'slug' => ['en' => 'preview-draft-page'],
        'builder_snapshot' => [
            'sections' => [
                [
                    'id' => 999,
                    'section_type' => 'standard',
                    'layout' => 'contained',
                    'variant' => 'light',
                    'position' => 0,
                    'is_active' => true,
                    'blocks' => [
                        [
                            'id' => 999,
                            'type' => 'rich_text',
                            'configuration' => ['content' => '<p>Draft — only in preview</p>'],
                            'position' => 0,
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

    PageBlock::query()->create([
        'page_id' => $page->id,
        'section_id' => $section->id,
        'type' => 'rich_text',
        'configuration' => ['content' => '<p>Live — only on storefront</p>'],
        'position' => 0,
        'is_active' => true,
    ]);

    $token = resolve(PagePreviewService::class)->createToken($page, null, null, 30);

    $preview = $this->getJson('/api/v1/pages/preview-draft-page?preview_token='.$token)->assertOk();
    expect($preview->json('sections.0.blocks.0.configuration.content'))
        ->toBe('<p>Draft — only in preview</p>');

    $public = $this->getJson('/api/v1/pages/preview-draft-page')->assertOk();
    expect($public->json('sections.0.blocks.0.configuration.content'))
        ->toBe('<p>Live — only on storefront</p>');
});

it('falls back to live tables for preview when the page has no builder_snapshot', function (): void {
    $page = Page::factory()->published()->create([
        'slug' => ['en' => 'preview-no-snapshot'],
        'builder_snapshot' => null,
    ]);

    $section = PageSection::query()->create([
        'page_id' => $page->id,
        'section_type' => 'standard',
        'layout' => 'contained',
        'variant' => 'light',
        'position' => 0,
        'is_active' => true,
    ]);

    PageBlock::query()->create([
        'page_id' => $page->id,
        'section_id' => $section->id,
        'type' => 'rich_text',
        'configuration' => ['content' => '<p>Live fallback content</p>'],
        'position' => 0,
        'is_active' => true,
    ]);

    $token = resolve(PagePreviewService::class)->createToken($page, null, null, 30);

    $preview = $this->getJson('/api/v1/pages/preview-no-snapshot?preview_token='.$token)->assertOk();

    expect($preview->json('sections.0.blocks.0.configuration.content'))
        ->toBe('<p>Live fallback content</p>');
});
