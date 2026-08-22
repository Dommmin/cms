<?php

declare(strict_types=1);

use App\Enums\AdminExportStatusEnum;
use App\Enums\AdminExportTypeEnum;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->enum('type', array_column(AdminExportTypeEnum::cases(), 'value'));
            $table->json('filters')->nullable();
            $table->enum('status', array_column(AdminExportStatusEnum::cases(), 'value'))->default(AdminExportStatusEnum::Pending->value);
            $table->string('file_path')->nullable();
            $table->string('file_name');
            $table->text('error_message')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_exports');
    }
};
