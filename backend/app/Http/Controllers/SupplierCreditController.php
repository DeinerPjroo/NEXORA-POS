<?php

namespace App\Http\Controllers;

use App\Domains\Purchasing\RecordSupplierCredit;
use App\Domains\Purchasing\RecordSupplierPayment;
use App\Domains\Purchasing\SupplierPayableBalance;
use App\Http\Requests\SupplierCreditRequest;
use App\Models\SupplierCredit;
use App\Models\SupplierPayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

final class SupplierCreditController extends Controller
{
    public function context(Request $r, SupplierPayable $supplierPayable, SupplierPayableBalance $balance)
    {
        RecordSupplierCredit::authorize();

        return ['data' => DB::transaction(fn () => ['payable' => $supplierPayable, 'balance' => $balance->calculate($supplierPayable), 'timezone' => $r->user()->tenant()->firstOrFail()->timezone])];
    }

    public function index(Request $r, SupplierPayable $supplierPayable)
    {
        RecordSupplierPayment::authorizeRead();
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return JsonResource::collection(SupplierCredit::where('supplier_payable_id', $supplierPayable->id)->latest('id')->paginate(20));
    }

    public function store(SupplierCreditRequest $r, SupplierPayable $supplierPayable, RecordSupplierCredit $service)
    {
        return response()->json(['data' => $service->execute($r->user(), $supplierPayable, $r->validated())], 201);
    }
}
