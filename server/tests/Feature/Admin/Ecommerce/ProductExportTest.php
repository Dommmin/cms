<?php

declare(strict_types=1);

use App\Enums\AdminExportStatusEnum;
use App\Models\AdminExport;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

beforeEach(function (): void {
    seed([RolePermissionSeeder::class]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

it('queues a products export and serves it once ready', function (): void {
    Product::factory()->count(2)->create();

    // QUEUE_CONNECTION=sync in phpunit.xml — the export job runs inline here.
    $response = actingAs($this->admin, 'sanctum')
        ->get(route('admin.ecommerce.products.export', ['is_active' => '1']));

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $export = AdminExport::query()->latest()->firstOrFail();
    expect($export->user_id)->toBe($this->admin->id)
        ->and($export->type->value)->toBe('products')
        ->and($export->filters)->toBe(['is_active' => '1'])
        ->and($export->status)->toBe(AdminExportStatusEnum::Ready)
        ->and($export->file_path)->not->toBeNull();

    $download = actingAs($this->admin, 'sanctum')
        ->get(route('admin.exports.download', $export));

    $download->assertSuccessful();
    $download->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it('blocks unauthenticated access to products export', function (): void {
    $this->get(route('admin.ecommerce.products.export'))
        ->assertRedirect(route('login'));
});
