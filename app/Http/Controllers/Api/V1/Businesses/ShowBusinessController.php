<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Businesses\BusinessResource;
use App\Models\Business;

class ShowBusinessController extends Controller
{
    public function __invoke(Business $business): BusinessResource
    {
        return new BusinessResource($business->load('category', 'type'));
    }
}
