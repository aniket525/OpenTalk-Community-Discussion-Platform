<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReportRequest;
use App\Services\ReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function create(Request $request, ReportService $reportService): View
    {
        $type = (string) $request->query('type', '');
        $id = (int) $request->query('id', 0);

        if (! in_array($type, ['thread', 'post', 'comment', 'user', 'group', 'message'], true) || $id <= 0) {
            abort(404);
        }

        $resolved = $reportService->resolveTarget($type, $id);
        $this->authorize('report', $resolved['model']);

        return view('reports.create', [
            'type' => $type,
            'target' => $resolved['model'],
            'thread' => $resolved['thread'],
            'label' => $resolved['label'],
            'backUrl' => $resolved['back_url'],
        ]);
    }

    public function store(StoreReportRequest $request, ReportService $reportService): RedirectResponse
    {
        $validated = $request->validated();

        $resolved = $reportService->resolveTarget(
            $validated['reportable_type'],
            (int) $validated['reportable_id']
        );

        $this->authorize('report', $resolved['model']);

        $reportService->submitReport(
            reporter: $request->user(),
            target: $resolved['model'],
            categoryId: $resolved['category_id'],
            reason: $validated['reason'],
            details: $validated['details'] ?? null,
        );

        return redirect($resolved['back_url'])
            ->with('status', 'Report submitted. Moderators will review it shortly.');
    }
}
