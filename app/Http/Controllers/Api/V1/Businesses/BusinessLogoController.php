<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\Businesses\BusinessLogo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessLogoController extends Controller
{
    public function __construct(private readonly BusinessLogo $logo) {}

    public function show(Business $business): JsonResponse
    {
        return response()->json(['data' => ['logo' => $this->logo->dataUri($business)]]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $request->validate([
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=5000,max_height=5000'],
        ], [
            'logo.max' => 'The logo must be 2 MB or smaller.',
            'logo.mimes' => 'Use a PNG, JPG or WEBP picture.',
            'logo.dimensions' => 'The picture is too large. Use one no wider or taller than 5000 pixels.',
        ]);

        $this->logo->store($business, $request->file('logo'));

        return $this->show($business);
    }

    public function destroy(Business $business): JsonResponse
    {
        $this->logo->remove($business);

        return $this->show($business);
    }
}
