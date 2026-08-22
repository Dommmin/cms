<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Vite;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

/*
 * Etap 5 of docs/octane-migration-plan.md — this suite is a quality gate,
 * not a demo: it proves that fixes from Etap 1-2 (and the framework's own
 * per-request behaviors) actually hold when the SAME PHP process serves two
 * requests back to back, which is what an Octane worker does. Pest's test
 * client doesn't reboot the application between two get()/actingAs() calls
 * inside one test — that's exactly the persistent-process condition we need
 * to reproduce these leaks without a real Octane server running.
 */

it('does not leak locale between sequential requests in the same process', function (): void {
    $product = Product::factory()->create();
    $product->setTranslation('name', 'en', 'English Widget');
    $product->setTranslation('name', 'pl', 'Polski Widget');
    $product->setTranslation('slug', 'en', 'octane-leak-widget');
    $product->setTranslation('slug', 'pl', 'octane-leak-widget');
    $product->save();

    $en = getJson('/api/v1/products/octane-leak-widget?locale=en');
    $en->assertOk();

    expect($en->json('name'))->toBe('English Widget');

    // Same process, no app restart — must not still be answering in English.
    $pl = getJson('/api/v1/products/octane-leak-widget?locale=pl');
    $pl->assertOk();

    expect($pl->json('name'))->toBe('Polski Widget');
});

it('does not leak the authenticated user between sequential requests', function (): void {
    $userA = User::factory()->create(['email' => 'user-a@example.test']);
    $userB = User::factory()->create(['email' => 'user-b@example.test']);

    $asA = actingAs($userA, 'sanctum')->getJson('/api/v1/auth/me');
    $asA->assertOk();

    expect($asA->json('email'))->toBe('user-a@example.test');

    // Switching the authenticated user mid-process, same as one worker
    // handling requests from two different customers back to back.
    $asB = actingAs($userB, 'sanctum')->getJson('/api/v1/auth/me');
    $asB->assertOk();

    expect($asB->json('email'))->toBe('user-b@example.test');
});

it('generates a fresh CSP nonce for every request, not just the first one in a worker', function (): void {
    $first = $this->get('/up');
    $firstNonce = Vite::cspNonce();
    expect($firstNonce)->not->toBeNull();

    $second = $this->get('/up');
    $secondNonce = Vite::cspNonce();

    expect($secondNonce)->not->toBeNull()
        ->and($secondNonce)->not->toBe($firstNonce);

    expect($first->headers->get('Content-Security-Policy'))->toContain("nonce-{$firstNonce}");
    expect($second->headers->get('Content-Security-Policy'))->toContain("nonce-{$secondNonce}");
});
