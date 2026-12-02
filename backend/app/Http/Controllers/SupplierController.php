<?php

namespace App\Http\Controllers;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Purchasing\SaveSupplier;
use App\Http\Requests\SupplierRequest;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

final class SupplierController extends Controller
{
    public function index(Request $r)
    {
        Gate::authorize('suppliers.view');
        $d = $r->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['sometimes', 'in:all,active,inactive'], 'page' => ['sometimes', 'integer', 'min:1']]);

        return JsonResource::collection(Supplier::when(($d['status'] ?? 'all') !== 'all', fn ($q) => $q->where('is_active', $d['status'] === 'active'))->when($d['search'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($term)])->orWhereRaw("code LIKE ? ESCAPE '!'", [CatalogSearch::pattern($term)])->orWhereRaw("tax_id LIKE ? ESCAPE '!'", [CatalogSearch::pattern($term)])))->orderBy('name')->orderBy('id')->paginate(20)->withQueryString());
    }

    public function show(Supplier $supplier)
    {
        Gate::authorize('suppliers.view');

        return ['data' => $supplier];
    }

    public function store(SupplierRequest $r, SaveSupplier $service)
    {
        return response()->json(['data' => $service->execute($r->user(), $r->validated())], 201);
    }

    public function update(SupplierRequest $r, Supplier $supplier, SaveSupplier $service)
    {
        return ['data' => $service->execute($r->user(), $r->validated(), $supplier)];
    }
}
