<?php

namespace App\Http\Controllers;

use App\Domains\Sales\PaymentReportData;
use App\Domains\Sales\PaymentReportGroups;
use App\Http\Requests\PaymentHistoryRequest;
use Illuminate\Support\Facades\DB;

final class PaymentInsightsController extends Controller
{
    public function __invoke(PaymentHistoryRequest $request, PaymentReportData $reader, PaymentReportGroups $groups)
    {
        $data = $request->validated();

        return DB::transaction(function () use ($request, $reader, $groups, $data) {
            $report = $reader->read($request->user(), $data);
            $section = $groups->section($request->user(), $report['payments'], $data['group_by'] ?? 'method');

            return response()->json(['data' => ['patterns' => $report['patterns'], 'summary' => $report['summary'], 'section' => $section, 'count' => $report['payments']->count(), 'as_of' => now()->toIso8601String(), 'timezone' => $report['timezone']]])->header('Cache-Control', 'private, no-store');
        });
    }
}
