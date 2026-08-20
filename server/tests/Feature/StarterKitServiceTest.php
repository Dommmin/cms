<?php

declare(strict_types=1);

use App\Models\Page;
use App\Models\PageBlock;
use App\Services\StarterKitService;

it('populates live section/block tables for pages created by a starter kit, not just the draft', function (): void {
    $kits = config('cms.starter_kits');
    $kitKey = array_key_first($kits);

    $result = resolve(StarterKitService::class)->applyKit($kitKey);

    expect($result['pages'])->not->toBeEmpty();

    foreach ($result['pages'] as $page) {
        /** @var Page $page */
        $page->refresh();
        if (! $page->isBlocksType()) {
            continue;
        }

        if ($page->builder_snapshot === null) {
            continue;
        }

        expect($page->is_published)->toBeTrue()
            ->and(PageBlock::query()->where('page_id', $page->id)->count())
            ->toBeGreaterThan(0);
    }
});
