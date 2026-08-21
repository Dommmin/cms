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

it('caches an unsaved snapshot and serves it from the public preview route without persisting anything', function (): void {
    $page = Page::factory()->published()->create([
        'slug' => ['en' => 'preview-draft-endpoint'],
        'version' => 0,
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
        'configuration' => ['content' => '<p>Live content, unaffected</p>'],
        'position' => 0,
        'is_active' => true,
    ]);

    $unsavedSnapshot = [
        'sections' => [
            [
                'section_type' => 'standard',
                'layout' => 'contained',
                'variant' => 'light',
                'is_active' => true,
                'blocks' => [
                    [
                        'type' => 'rich_text',
                        'configuration' => ['content' => '<p>Typed but not saved yet</p>'],
                        'is_active' => true,
                        'relations' => [],
                    ],
                ],
            ],
        ],
    ];

    $response = $this->actingAs($this->user)
        ->postJson(route('admin.cms.pages.builder.preview-draft', $page), [
            'snapshot' => $unsavedSnapshot,
        ])
        ->assertOk()
        ->assertJsonStructure(['url']);

    $url = $response->json('url');
    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);
    $token = $query['token'];

    $preview = $this->getJson('/api/v1/pages/preview-draft-endpoint?preview_token='.$token)->assertOk();

    expect($preview->json('sections.0.blocks.0.configuration.content'))
        ->toBe('<p>Typed but not saved yet</p>');

    $page->refresh();

    expect($page->builder_snapshot)->toBeNull()
        ->and($page->version)->toBe(0)
        ->and(PageBlock::query()->where('page_id', $page->id)->first()?->configuration['content'])
        ->toBe('<p>Live content, unaffected</p>');
});
