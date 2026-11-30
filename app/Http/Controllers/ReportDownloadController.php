<?php

namespace App\Http\Controllers;

use App\Analytics\DashboardFilters;
use App\Models\AuditLog;
use App\Reports\ContractExport;
use App\Reports\Csv;
use App\Reports\InvoiceExport;
use App\Reports\SpendingSummary;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportDownloadController extends Controller
{
    public function invoices(Request $request): StreamedResponse
    {
        $this->authorizeDownload($request);
        $filters = $this->filters($request);

        $this->audit($request, 'invoices_csv', $filters->label());

        $export = new InvoiceExport($filters);

        return Csv::download($this->filename($request, 'invoices', $filters, 'csv'), $export->header(), $export->rows());
    }

    public function contracts(Request $request): StreamedResponse
    {
        $this->authorizeDownload($request);
        $today = $this->today();

        $this->audit($request, 'contracts_csv', $today->toDateString());

        $export = new ContractExport($today);
        $name = Str::slug($request->user()->currentBusiness->name)."-contracts-{$today->toDateString()}.csv";

        return Csv::download($name, $export->header(), $export->rows());
    }

    public function summary(Request $request): Response
    {
        $this->authorizeDownload($request);
        $filters = $this->filters($request);

        $this->audit($request, 'summary_pdf', $filters->label());

        $data = (new SpendingSummary($filters, $request->user()->currentBusiness))->data($this->today());

        return Pdf::loadView('reports.summary', $data)
            ->setPaper('a4')
            ->download($this->filename($request, 'spending-summary', $filters, 'pdf'));
    }

    /** Reports leave DocuMind, so only owners and managers can download them. */
    private function authorizeDownload(Request $request): void
    {
        $user = $request->user();

        abort_unless($user->roleIn($user->currentBusiness)?->canManage() ?? false, 403);
    }

    private function filters(Request $request): DashboardFilters
    {
        return DashboardFilters::fromInput($request->only(['range', 'from', 'to', 'category', 'status']), $this->today());
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(config('documind.display_timezone'))->toDateString());
    }

    private function filename(Request $request, string $what, DashboardFilters $filters, string $extension): string
    {
        return Str::slug($request->user()->currentBusiness->name)
            ."-{$what}-{$filters->from->toDateString()}-to-{$filters->to->toDateString()}.{$extension}";
    }

    private function audit(Request $request, string $report, string $period): void
    {
        AuditLog::record('report.downloaded', $request->user()->currentBusiness, ['report' => $report, 'period' => $period]);
    }
}
