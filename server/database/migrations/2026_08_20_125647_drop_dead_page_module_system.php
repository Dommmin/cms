<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Removes the page_modules / module_layouts system and the related dead
 * columns on `pages`. Nothing in the application reads or writes these —
 * ModuleRegistryService, PageModule and ModuleLayout have no callers, and
 * the storefront resolves page modules through the `module_name` string
 * column (ModuleRenderer switch), not through these tables.
 *
 * See docs/page-builder-review.md, section 3 ("Mapa bytów treści").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table): void {
            $table->dropForeign(['page_module_id']);
            $table->dropForeign(['module_layout_id']);
            $table->dropColumn([
                'page_module_id',
                'module_type',
                'module_layout_id',
                'module_configuration',
                'is_draft',
                'is_auto_generated',
                'auto_gen_pattern',
            ]);
        });

        Schema::dropIfExists('module_layouts');
        Schema::dropIfExists('page_modules');
    }

    public function down(): void
    {
        Schema::create('page_modules', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('name');
            $table->string('icon', 100)->nullable();
            $table->text('description')->nullable();
            $table->boolean('has_list_page')->default(true);
            $table->boolean('has_detail_page')->default(true);
            $table->string('list_route_pattern')->nullable();
            $table->string('detail_route_pattern')->nullable();
            $table->string('model_class')->nullable();
            $table->string('route_key_name')->default('slug');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(true);
            $table->timestamps();
        });

        Schema::create('module_layouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_module_id')->constrained('page_modules')->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('name');
            $table->string('type');
            $table->string('component_name');
            $table->string('preview_image')->nullable();
            $table->json('configuration_schema')->nullable();
            $table->json('default_configuration')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['page_module_id', 'key']);
        });

        Schema::table('pages', function (Blueprint $table): void {
            $table->foreignId('page_module_id')->nullable()->after('module_name')
                ->constrained('page_modules')->nullOnDelete();
            $table->string('module_type', 20)->nullable()->after('page_module_id');
            $table->foreignId('module_layout_id')->nullable()->after('module_type')
                ->constrained('module_layouts')->nullOnDelete();
            $table->json('module_configuration')->nullable()->after('module_layout_id');
            $table->boolean('is_draft')->default(true)->after('is_published');
            $table->boolean('is_auto_generated')->default(false)->after('draft_version_id');
            $table->string('auto_gen_pattern')->nullable()->after('is_auto_generated');
        });
    }
};
