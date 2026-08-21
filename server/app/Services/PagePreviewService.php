<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Page;
use App\Models\PagePreviewToken;
use App\Models\PageVersion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PagePreviewService
{
    private const string DRAFT_CACHE_PREFIX = 'page_preview_draft:';

    public function createToken(Page $page, ?PageVersion $version = null, ?int $userId = null, int $ttlMinutes = 15): string
    {
        $token = Str::random(64);

        PagePreviewToken::query()->create([
            'page_id' => $page->id,
            'page_version_id' => $version?->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes($ttlMinutes),
            'created_by' => $userId ?? Auth::id(),
        ]);

        return $token;
    }

    public function findValidToken(string $token): ?PagePreviewToken
    {
        $hash = hash('sha256', $token);

        return PagePreviewToken::query()
            ->where('token_hash', $hash)
            ->where('expires_at', '>', now())
            ->first();
    }

    /**
     * Cache an unsaved builder snapshot for preview, without writing anything to the page.
     * Used so the iframe preview can reflect in-progress edits before autosave persists them.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function cacheDraftSnapshot(Page $page, array $snapshot, int $ttlMinutes = 30): string
    {
        $token = Str::random(64);

        Cache::put(self::DRAFT_CACHE_PREFIX.$token, [
            'page_id' => $page->id,
            'snapshot' => $snapshot,
        ], now()->addMinutes($ttlMinutes));

        return $token;
    }

    /**
     * @return array{page_id: int, snapshot: array<string, mixed>}|null
     */
    public function findCachedDraft(string $token): ?array
    {
        /** @var array{page_id: int, snapshot: array<string, mixed>}|null $cached */
        $cached = Cache::get(self::DRAFT_CACHE_PREFIX.$token);

        return $cached;
    }
}
