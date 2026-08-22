<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AdminExportStatusEnum;
use App\Enums\AdminExportTypeEnum;
use App\Exports\CustomersExport;
use App\Exports\CustomReportExport;
use App\Exports\OrdersExport;
use App\Exports\ProductsExport;
use App\Models\AdminExport;
use App\Models\CustomReport;
use App\Services\CustomReportBuilderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class ProcessAdminExportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(
        public readonly AdminExport $export,
    ) {}

    public function handle(CustomReportBuilderService $reportBuilder): void
    {
        $this->export->update(['status' => AdminExportStatusEnum::Processing]);

        try {
            $exportable = match ($this->export->type) {
                AdminExportTypeEnum::Products => new ProductsExport($this->export->filters ?? []),
                AdminExportTypeEnum::Orders => new OrdersExport($this->export->filters ?? []),
                AdminExportTypeEnum::Customers => new CustomersExport($this->export->filters ?? []),
                AdminExportTypeEnum::CustomReport => new CustomReportExport(
                    CustomReport::query()->findOrFail($this->export->filters['report_id'] ?? null),
                    $reportBuilder,
                ),
            };

            $path = 'exports/'.$this->export->file_name;

            Excel::store($exportable, $path, 'local');

            $this->export->update([
                'status' => AdminExportStatusEnum::Ready,
                'file_path' => $path,
                'ready_at' => now(),
            ]);
        } catch (Throwable $throwable) {
            Log::error('ProcessAdminExportJob failed', [
                'export_id' => $this->export->id,
                'error' => $throwable->getMessage(),
            ]);

            $this->export->update([
                'status' => AdminExportStatusEnum::Failed,
                'error_message' => $throwable->getMessage(),
            ]);

            throw $throwable;
        }
    }
}
