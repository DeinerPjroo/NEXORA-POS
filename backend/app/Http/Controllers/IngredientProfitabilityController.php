<?php

namespace App\Http\Controllers;

use App\Domains\Reporting\IngredientProfitability;
use App\Http\Requests\IngredientProfitabilityRequest;

final class IngredientProfitabilityController extends Controller
{
    public function __invoke(IngredientProfitabilityRequest $r, IngredientProfitability $s)
    {
        return $s->read($r->user(), $r->validated());
    }
}
