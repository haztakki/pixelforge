<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShowProfitReportRequest;
use App\Http\Resources\Admin\ProfitReportResource;
use App\Services\Reporting\ProfitReportBuilder;
use Inertia\Inertia;
use Inertia\Response;

final class ProfitReportController extends Controller
{
    public function __invoke(ShowProfitReportRequest $request, ProfitReportBuilder $profitReportBuilder): Response
    {
        $start = $request->startDate();
        $end = $request->endDate();

        return Inertia::render('Admin/ProfitReport', [
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'report' => new ProfitReportResource($profitReportBuilder->between($start, $end)),
        ]);
    }
}
