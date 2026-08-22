<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AdminExportStatusEnum;
use App\Enums\AdminExportTypeEnum;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property AdminExportTypeEnum $type
 * @property array<string, mixed>|null $filters
 * @property AdminExportStatusEnum $status
 * @property string|null $file_path
 * @property string $file_name
 * @property string|null $error_message
 * @property Carbon|null $ready_at
 * @property-read User $user
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 *
 * @method static Builder<static>|AdminExport newModelQuery()
 * @method static Builder<static>|AdminExport newQuery()
 * @method static Builder<static>|AdminExport query()
 */
#[Fillable(['user_id', 'type', 'filters', 'status', 'file_path', 'file_name', 'error_message', 'ready_at'])]
#[Table(name: 'admin_exports')]
class AdminExport extends Model
{
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'type' => AdminExportTypeEnum::class,
            'status' => AdminExportStatusEnum::class,
            'filters' => 'array',
            'ready_at' => 'datetime',
        ];
    }
}
