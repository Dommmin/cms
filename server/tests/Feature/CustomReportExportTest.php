<?php

declare(strict_types=1);

use App\Enums\AdminExportStatusEnum;
use App\Models\AdminExport;
use App\Models\CustomReport;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

beforeEach(function (): void {
    seed([RolePermissionSeeder::class]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

it('queues an excel export for a custom report and serves it once ready', function (): void {
    $report = CustomReport::factory()->create([
        'user_id' => $this->admin->id,
        'data_source' => 'orders',
        'metrics' => ['count'],
        'dimensions' => [],
        'group_by' => [],
    ]);

    // QUEUE_CONNECTION=sync in phpunit.xml — the export job runs inline here.
    $response = actingAs($this->admin, 'sanctum')
        ->get(route('admin.reports.export.excel', $report));

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $export = AdminExport::query()->latest()->firstOrFail();
    expect($export->user_id)->toBe($this->admin->id)
        ->and($export->status)->toBe(AdminExportStatusEnum::Ready)
        ->and($export->file_path)->not->toBeNull();

    $download = actingAs($this->admin, 'sanctum')
        ->get(route('admin.exports.download', $export));

    $download->assertSuccessful();
    $download->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it("refuses to serve another user's export", function (): void {
    $other = User::factory()->create();
    $other->assignRole('admin');

    $export = AdminExport::factory()->create([
        'user_id' => $other->id,
        'status' => AdminExportStatusEnum::Ready,
        'file_path' => 'exports/does-not-matter.xlsx',
    ]);

    $response = actingAs($this->admin, 'sanctum')
        ->get(route('admin.exports.download', $export));

    $response->assertForbidden();
});

it('downloads pdf export for a custom report', function (): void {
    $report = CustomReport::factory()->create([
        'user_id' => $this->admin->id,
        'data_source' => 'orders',
        'metrics' => ['count'],
        'dimensions' => [],
        'group_by' => [],
    ]);

    $response = actingAs($this->admin, 'sanctum')
        ->get(route('admin.reports.export.pdf', $report));

    $response->assertSuccessful();
    $response->assertHeader('content-type', 'application/pdf');
});

it('returns 404 for excel export of non-existent report', function (): void {
    $response = actingAs($this->admin, 'sanctum')
        ->get(route('admin.reports.export.excel', 99999));

    $response->assertNotFound();
});

it('returns 404 for pdf export of non-existent report', function (): void {
    $response = actingAs($this->admin, 'sanctum')
        ->get(route('admin.reports.export.pdf', 99999));

    $response->assertNotFound();
});

it('unauthenticated request cannot access excel export', function (): void {
    $report = CustomReport::factory()->create(['user_id' => $this->admin->id]);

    $response = $this->get(route('admin.reports.export.excel', $report));

    $response->assertRedirect(route('login'));
});

it('unauthenticated request cannot access pdf export', function (): void {
    $report = CustomReport::factory()->create(['user_id' => $this->admin->id]);

    $response = $this->get(route('admin.reports.export.pdf', $report));

    $response->assertRedirect(route('login'));
});
