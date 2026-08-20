<?php

declare(strict_types=1);

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageSection;
use App\Services\PageBuilder\PageDraftPublisher;

function draftSnapshot(string $content): array
{
    return [
        'sections' => [
            [
                'section_type' => 'standard',
                'layout' => 'contained',
                'variant' => 'light',
                'is_active' => true,
                'blocks' => [
                    [
                        'type' => 'rich_text',
                        'configuration' => ['content' => $content],
                        'is_active' => true,
                        'relations' => [],
                    ],
                ],
            ],
        ],
    ];
}

it('does not sync immediately for a published page but does for an unpublished one', function (): void {
    $publisher = resolve(PageDraftPublisher::class);

    $published = Page::factory()->published()->create();
    $unpublished = Page::factory()->create(['is_published' => false]);

    expect($publisher->shouldSyncImmediately($published))->toBeFalse()
        ->and($publisher->shouldSyncImmediately($unpublished))->toBeTrue();
});

it('publishes the draft to live tables, preserving existing section/block IDs', function (): void {
    $page = Page::factory()->published()->create([
        'builder_snapshot' => draftSnapshot('<p>New draft content</p>'),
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
        'configuration' => ['content' => '<p>Old live content</p>'],
        'position' => 0,
        'is_active' => true,
    ]);

    // Give the draft snapshot the existing IDs so sync() updates in place rather than recreating.
    $snapshot = draftSnapshot('<p>New draft content</p>');
    $snapshot['sections'][0]['id'] = $section->id;
    $snapshot['sections'][0]['blocks'][0]['id'] = $block->id;
    $page->forceFill(['builder_snapshot' => $snapshot])->save();

    resolve(PageDraftPublisher::class)->publish($page);

    $page->refresh();

    expect(PageSection::query()->where('page_id', $page->id)->count())->toBe(1)
        ->and(PageSection::query()->find($section->id))->not->toBeNull()
        ->and(PageBlock::query()->find($block->id)?->configuration['content'])->toBe('<p>New draft content</p>')
        ->and($page->has_unpublished_changes)->toBeFalse()
        ->and($page->published_version_id)->not->toBeNull();
});

it('marks the page published without syncing when it has no draft snapshot', function (): void {
    $page = Page::factory()->create(['is_published' => false, 'builder_snapshot' => null]);

    resolve(PageDraftPublisher::class)->publish($page);

    $page->refresh();

    expect($page->is_published)->toBeTrue()
        ->and(PageSection::query()->where('page_id', $page->id)->count())->toBe(0);
});
