<?php

declare(strict_types=1);

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageSection;
use App\Services\PageVersionService;

it('records the draft snapshot in a version, not the live tables, for a blocks-type page', function (): void {
    $page = Page::factory()->published()->create([
        'builder_snapshot' => [
            'sections' => [
                [
                    'section_type' => 'standard',
                    'layout' => 'contained',
                    'variant' => null,
                    'is_active' => true,
                    'position' => 0,
                    'blocks' => [
                        [
                            'type' => 'rich_text',
                            'configuration' => ['content' => '<p>Draft — unpublished</p>'],
                            'is_active' => true,
                            'position' => 0,
                        ],
                    ],
                ],
            ],
        ],
    ]);

    PageSection::query()->create([
        'page_id' => $page->id,
        'section_type' => 'standard',
        'layout' => 'contained',
        'variant' => null,
        'position' => 0,
        'is_active' => true,
    ]);

    $version = resolve(PageVersionService::class)->createVersion($page, null, 'Autosave', true, 'autosave');

    expect($version->snapshot['sections'][0]['blocks'][0]['configuration']['content'])
        ->toBe('<p>Draft — unpublished</p>');
});

it('overwrites builder_snapshot with restored live content after restoreVersion', function (): void {
    $page = Page::factory()->create(['is_published' => false, 'builder_snapshot' => null]);

    $section = PageSection::query()->create([
        'page_id' => $page->id,
        'section_type' => 'standard',
        'layout' => 'contained',
        'variant' => null,
        'position' => 0,
        'is_active' => true,
    ]);

    PageBlock::query()->create([
        'page_id' => $page->id,
        'section_id' => $section->id,
        'type' => 'rich_text',
        'configuration' => ['content' => '<p>Version 1</p>'],
        'position' => 0,
        'is_active' => true,
    ]);

    $service = resolve(PageVersionService::class);
    $version = $service->createVersion($page, null, 'v1', false, 'manual');

    // Mutate live content so restoring is observable.
    PageSection::query()->where('page_id', $page->id)->first()->allBlocks()->first()->update([
        'configuration' => ['content' => '<p>Mutated</p>'],
    ]);

    $service->restoreVersion($page, $version);

    $page->refresh();

    expect($page->builder_snapshot['sections'][0]['blocks'][0]['configuration']['content'])
        ->toBe('<p>Version 1</p>')
        ->and($page->has_unpublished_changes)->toBeFalse();
});
