<?php

namespace App\Http\Controllers;

use App\Domains\Cash\CustodyCompletion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CashCustodyCompletionController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate(['branch_id' => ['required', 'integer', 'min:1'], 'kind' => ['required', 'in:courier_return,courier_settle'], 'resource_id' => ['required', 'integer', 'min:1']]);

        return ['data' => DB::transaction(fn () => CustodyCompletion::snapshot($request->user(), (int) $data['branch_id'], $data['kind'], (int) $data['resource_id']))];
    }
}
