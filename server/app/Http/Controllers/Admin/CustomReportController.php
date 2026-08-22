<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AdminExportTypeEnum;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessAdminExportJob;
use App\Models\AdminExport;
use App\Models\CustomReport;
use App\Services\CustomReportBuilderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class CustomReportController extends Controller
{
    public function __construct(
        private readonly CustomReportBuilderService $builder
    ) {}

    public function index(): Response
    {
        $reports = CustomReport::query()
            ->with('user')
            ->where('user_id', Auth::id())
            ->orWhere('is_public', true)
            ->latest()
            ->get();

        return Inertia::render('admin/reports/index', [
            'reports' => $reports,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/reports/create', [
            'dataSources' => $this->builder->getAvailableDataSources(),
            'metrics' => $this->builder->getAvailableMetrics(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'data_source' => ['required', 'string', 'in:'.implode(',', $this->builder->getAvailableDataSources())],
            'metrics' => ['required', 'array'],
            'metrics.*' => ['string', 'in:'.implode(',', $this->builder->getAvailableMetrics())],
            'dimensions' => ['nullable', 'array'],
            'filters' => ['nullable', 'array'],
            'filters.*.field' => ['sometimes', 'string', 'max:64', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'filters.*.operator' => ['sometimes', 'string', 'in:=,!=,>,<,>=,<=,like,in,not_in'],
            'group_by' => ['nullable', 'array'],
            'group_by.*.field' => ['sometimes', 'string', 'max:64', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'group_by.*.type' => ['sometimes', 'string', 'in:date,month,week,plain'],
            'chart_type' => ['nullable', 'string', 'in:table,line,bar,pie'],
            'is_public' => ['boolean'],
        ]);

        $report = CustomReport::query()->create([
            ...$validated,
            'user_id' => Auth::id(),
        ]);

        return to_route('admin.reports.show', $report)
            ->with('success', 'Report created successfully.');
    }

    public function show(CustomReport $report): Response
    {
        $report->load('user');

        $results = $this->builder->build($report);

        return Inertia::render('admin/reports/show', [
            'report' => $report,
            'results' => $results,
        ]);
    }

    public function edit(CustomReport $report): Response
    {
        return Inertia::render('admin/reports/edit', [
            'report' => $report,
            'dataSources' => $this->builder->getAvailableDataSources(),
            'metrics' => $this->builder->getAvailableMetrics(),
        ]);
    }

    public function update(Request $request, CustomReport $report): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'data_source' => ['required', 'string', 'in:'.implode(',', $this->builder->getAvailableDataSources())],
            'metrics' => ['required', 'array'],
            'metrics.*' => ['string', 'in:'.implode(',', $this->builder->getAvailableMetrics())],
            'dimensions' => ['nullable', 'array'],
            'filters' => ['nullable', 'array'],
            'filters.*.field' => ['sometimes', 'string', 'max:64', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'filters.*.operator' => ['sometimes', 'string', 'in:=,!=,>,<,>=,<=,like,in,not_in'],
            'group_by' => ['nullable', 'array'],
            'group_by.*.field' => ['sometimes', 'string', 'max:64', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'group_by.*.type' => ['sometimes', 'string', 'in:date,month,week,plain'],
            'chart_type' => ['nullable', 'string', 'in:table,line,bar,pie'],
            'is_public' => ['boolean'],
        ]);

        $report->update($validated);

        return to_route('admin.reports.show', $report)
            ->with('success', 'Report updated successfully.');
    }

    public function destroy(CustomReport $report): RedirectResponse
    {
        $report->delete();

        return to_route('admin.reports.index')
            ->with('success', 'Report deleted successfully.');
    }

    public function export(CustomReport $report): HttpResponse
    {
        $csv = $this->builder->exportToCsv($report);

        return response($csv)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', sprintf('attachment; filename="%s.csv"', $report->name));
    }

    public function exportExcel(Request $request, CustomReport $report): RedirectResponse
    {
        $filename = str($report->name)->slug()->append('-').now()->format('Y-m-d-His').'.xlsx';

        $export = AdminExport::query()->create([
            'user_id' => $request->user()->id,
            'type' => AdminExportTypeEnum::CustomReport,
            'filters' => ['report_id' => $report->id],
            'file_name' => $filename,
        ]);

        dispatch(new ProcessAdminExportJob($export));

        return back()->with('success', 'Eksport raportu został dodany do kolejki. Otrzymasz powiadomienie, gdy plik będzie gotowy do pobrania.');
    }

    public function exportPdf(CustomReport $report): \Illuminate\Http\Response
    {
        $results = $this->builder->build($report);
        $filename = str($report->name)->slug()->append('-').now()->format('Y-m-d').'.pdf';

        return Pdf::view('pdf.report', ['report' => $report, 'results' => $results])
            ->name($filename)
            ->download()
            ->toResponse(request());
    }

    public function getFilters(string $dataSource): array
    {
        return $this->builder->getAvailableFilters($dataSource);
    }
}
