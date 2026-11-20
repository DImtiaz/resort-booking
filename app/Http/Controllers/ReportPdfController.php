<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportRequest;
use App\Models\Setting;
use App\Services\PdfService;
use App\Services\ReportService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ReportPdfController extends Controller
{
    public function __invoke(ReportRequest $request, ReportService $reports, PdfService $pdf): Response
    {
        $period = $request->period();

        return $pdf->response('pdf.report', [
            'title' => __('reports.title').' — '.$period->label(),
            'hotel' => Setting::get('hotel_name'),
            'summary' => $reports->summary($period),
            // Money only for the owner — never computed for staff.
            'money' => Gate::allows('view-money') ? $reports->moneyFor($period) : null,
        ], "report-{$period->slug()}.pdf", $period->days() > 7 ? 'L' : 'P');
    }
}
