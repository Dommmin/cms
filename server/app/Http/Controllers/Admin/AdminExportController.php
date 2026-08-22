<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AdminExportStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\AdminExport;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminExportController extends Controller
{
    public function download(AdminExport $export): StreamedResponse
    {
        abort_unless($export->user_id === auth()->id(), 403);
        abort_unless($export->status === AdminExportStatusEnum::Ready && $export->file_path !== null, 404);

        return Storage::disk('local')->download($export->file_path, $export->file_name);
    }
}
