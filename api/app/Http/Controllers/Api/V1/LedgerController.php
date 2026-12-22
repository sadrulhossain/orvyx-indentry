<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Principal;
use App\Models\SalesPerson;
use App\Services\LedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LedgerController extends Controller
{
    /**
     * Ledger of a principal
     *
     * What we billed (issued commission invoices) against what they paid (money receipts), oldest first, with the running balance and the balance per currency.
     * `?currency_id=` narrows it to one currency. A positive balance is owed to us.
     */
    public function principal(Request $request, Principal $principal): JsonResponse
    {
        $request->validate(['currency_id' => ['sometimes', 'integer']]);

        return response()->json(['data' => ['principal' => ['id' => $principal->id, 'name' => $principal->name]] + LedgerService::principal($principal->id, $request->integer('currency_id') ?: null)]);
    }

    /**
     * Ledger of a sales person
     *
     * The share earned on fully paid commission invoices against the payouts made, oldest first, with the running balance and the balance per currency.
     * `?currency_id=` narrows it to one currency. A positive balance is still payable to them.
     */
    public function salesPerson(Request $request, SalesPerson $salesPerson): JsonResponse
    {
        $request->validate(['currency_id' => ['sometimes', 'integer']]);

        return response()->json(['data' => ['sales_person' => ['id' => $salesPerson->id, 'name' => $salesPerson->name]] + LedgerService::salesPerson($salesPerson->id, $request->integer('currency_id') ?: null)]);
    }
}
