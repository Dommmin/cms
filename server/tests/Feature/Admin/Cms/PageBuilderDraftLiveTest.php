<?php

declare(strict_types=1);

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageSection;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Role::query()->firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);

    $this->user = User::factory()->create();
    $this->user->assignRole('super-admin');
});

function draftLiveSnapshot(string $content): array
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
                        'configuration' => ['content' => $content, 'max_width' => 'medium'],
                        'is_active' => true,
                        'relations' => [],
                    ],
                ],
            ],
        ],
    ];
}

it('does not sync autosave to live tables for a published page, only the draft', function (): void {
    $page = Page::factory()->published()->create(['version' => 0]);

    $this->actingAs($this->user)
        ->putJson(route('admin.cms.pages.builder.autosave', $page), [
            'expected_version' => 0,
            'snapshot' => draftLiveSnapshot('<p>Draft only</p>'),
        ])
        ->assertOk();

    $page->refresh();

    expect(PageSection::query()->where('page_id', $page->id)->count())->toBe(0)
        ->and($page->builder_snapshot['sections'][0]['blocks'][0]['configuration']['content'])->toBe('<p>Draft only</p>')
        ->and($page->has_unpublished_changes)->toBeTrue()
        ->and($page->is_published)->toBeTrue();
});

it('syncs autosave to live tables for an unpublished page', function (): void {
    $page = Page::factory()->create(['is_published' => false, 'version' => 0]);

    $this->actingAs($this->user)
        ->putJson(route('admin.cms.pages.builder.autosave', $page), [
            'expected_version' => 0,
            'snapshot' => draftLiveSnapshot('<p>Live because unpublished</p>'),
        ])
        ->assertOk();

    $page->refresh();

    $block = PageBlock::query()->where('page_id', $page->id)->firstOrFail();

    expect($block->configuration['content'])->toBe('<p>Live because unpublished</p>')
        ->and($page->has_unpublished_changes)->toBeFalse();
});

it('does not sync manual save to live tables for a published page either', function (): void {
    $page = Page::factory()->published()->create(['version' => 0]);

    $this->actingAs($this->user)
        ->putJson(route('admin.cms.pages.builder.update', $page), [
            'expected_version' => 0,
            'snapshot' => draftLiveSnapshot('<p>Manual draft</p>'),
        ])
        ->assertRedirect();

    expect(PageSection::query()->where('page_id', $page->id)->count())->toBe(0);
});

it('publishing pushes the draft to live and clears has_unpublished_changes', function (): void {
    $page = Page::factory()->published()->create(['version' => 0]);

    $this->actingAs($this->user)
        ->putJson(route('admin.cms.pages.builder.autosave', $page), [
            'expected_version' => 0,
            'snapshot' => draftLiveSnapshot('<p>Goes live on publish</p>'),
        ])
        ->assertOk();

    expect($page->fresh()->has_unpublished_changes)->toBeTrue();

    $this->actingAs($this->user)
        ->post(route('admin.cms.pages.publish', $page))
        ->assertRedirect();

    $page->refresh();
    $block = PageBlock::query()->where('page_id', $page->id)->firstOrFail();

    expect($block->configuration['content'])->toBe('<p>Goes live on publish</p>')
        ->and($page->has_unpublished_changes)->toBeFalse();
});

it('scheduled publish pushes the draft snapshot to live tables', function (): void {
    $page = Page::factory()->create([
        'is_published' => false,
        'scheduled_publish_at' => now()->subMinute(),
        'builder_snapshot' => draftLiveSnapshot('<p>Scheduled content</p>'),
    ]);

    $this->artisan('cms:process-scheduled-pages')->assertSuccessful();

    $page->refresh();
    $block = PageBlock::query()->where('page_id', $page->id)->firstOrFail();

    expect($page->is_published)->toBeTrue()
        ->and($page->scheduled_publish_at)->toBeNull()
        ->and($block->configuration['content'])->toBe('<p>Scheduled content</p>');
});

it('exposes is_published and has_unpublished_changes to the builder UI', function (): void {
    $page = Page::factory()->published()->create(['has_unpublished_changes' => true]);

    $response = $this->actingAs($this->user)
        ->get(route('admin.cms.pages.builder', $page))
        ->assertOk();

    $response->assertInertia(fn ($assertablePage) => $assertablePage
        ->where('page.is_published', true)
        ->where('page.has_unpublished_changes', true));
});
