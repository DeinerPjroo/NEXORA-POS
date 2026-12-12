<?php

namespace App\Http\Controllers;

use App\Domains\Identity\ManagePosTerminal;
use App\Models\PosTerminal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class PosTerminalController extends Controller
{
    public function index()
    {
        Gate::authorize('branches.view');
        $items = PosTerminal::orderBy('id')->paginate(20);

        return ['data' => $items->getCollection()->map(fn ($t) => self::dto($t)), 'meta' => ['page' => $items->currentPage(), 'last_page' => $items->lastPage()]];
    }

    public function save(Request $request, ManagePosTerminal $service, ?PosTerminal $posTerminal = null)
    {
        Gate::authorize('branches.manage');
        $data = $request->validate(['idempotency_key' => ['required', 'uuid'], 'revision' => [$posTerminal ? 'required' : 'prohibited', 'integer', 'min:1'], 'name' => ['required', 'string', 'max:80', 'regex:/\S/u'], 'branch_id' => ['required', 'integer', 'min:1'], 'is_active' => ['required', 'boolean'], 'tenant_id' => ['prohibited'], 'public_id' => ['prohibited'], 'created_by' => ['prohibited']]);

        return response()->json(['data' => self::dto($service->execute($request->user(), $data, $posTerminal))], $posTerminal ? 200 : 201);
    }

    private static function dto(PosTerminal $terminal): array
    {
        return $terminal->only(['id', 'public_id', 'branch_id', 'name', 'is_active', 'revision']);
    }
}
