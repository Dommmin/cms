<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

use function Pest\Laravel\get;

it('applies a settings change on the very next request without needing a worker restart', function (): void {
    DB::table('settings')->updateOrInsert(
        ['group' => 'payments', 'key' => 'payu_pos_id'],
        ['label' => 'PayU POS ID', 'value' => json_encode('111111'), 'type' => 'string', 'is_public' => false],
    );
    cache()->forget('settings.payments');

    get('/health');
    expect(config('services.payu.pos_id'))->toBe('111111');

    // Simulate SettingsController::update(): write + forget, same as a real admin save.
    DB::table('settings')
        ->where('group', 'payments')->where('key', 'payu_pos_id')
        ->update(['value' => json_encode('222222')]);
    cache()->forget('settings.payments');

    // No app restart between these two requests — middleware must pick up the change.
    get('/health');
    expect(config('services.payu.pos_id'))->toBe('222222');
});

it('leaves config untouched when the settings cache has not been invalidated', function (): void {
    DB::table('settings')->updateOrInsert(
        ['group' => 'payments', 'key' => 'payu_pos_id'],
        ['label' => 'PayU POS ID', 'value' => json_encode('111111'), 'type' => 'string', 'is_public' => false],
    );
    cache()->forget('settings.payments');

    get('/health');
    expect(config('services.payu.pos_id'))->toBe('111111');

    DB::table('settings')
        ->where('group', 'payments')->where('key', 'payu_pos_id')
        ->update(['value' => json_encode('222222')]);
    // Deliberately not forgetting the cache here — stale value should still be served.

    get('/health');
    expect(config('services.payu.pos_id'))->toBe('111111');
});
