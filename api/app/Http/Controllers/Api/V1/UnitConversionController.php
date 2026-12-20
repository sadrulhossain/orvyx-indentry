<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\UnitConversionException;
use App\Services\UnitConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UnitConversionController extends Controller
{
    /**
     * Convert a quantity
     *
     * kg, tonne and litre only. `density` (kg per litre) is needed when litre is involved. An `override` replaces the
     * calculated value; both are returned so the line can save the override beside the calculation.
     */
    public function __invoke(Request $request, UnitConverter $converter): JsonResponse
    {
        $input = $request->validate([
            'quantity' => ['required', 'string', 'max:20'],
            'from' => ['required', 'string', 'max:20'],
            'to' => ['required', 'string', 'max:20'],
            'density' => ['nullable', 'string', 'max:20'],
            'override' => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $result = $converter->convert($input['quantity'], $input['from'], $input['to'], $input['density'] ?? null, $input['override'] ?? null);
        } catch (UnitConversionException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }

        return response()->json(['data' => $result + ['display' => UnitConverter::display($result['value'])]]);
    }
}
