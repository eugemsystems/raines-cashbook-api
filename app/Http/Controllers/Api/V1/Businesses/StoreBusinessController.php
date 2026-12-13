<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Enums\BusinessRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Businesses\StoreBusinessRequest;
use App\Http\Resources\Api\V1\Businesses\BusinessResource;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessSubcategory;
use App\Models\BusinessType;
use App\Services\AuditLogService;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

class StoreBusinessController extends Controller
{
    public function __invoke(StoreBusinessRequest $request, BusinessProvisioner $provisioner, AuditLogService $audit): JsonResponse
    {
        // Only people who were given the permission may set up a business. Invited team members do not need it.
        abort_unless($request->user()->can('businesses.setup.create'), 403, 'You have not been given permission to set up a business. Ask your administrator.');

        $data = $request->safe()->except(['business_category_id', 'business_subcategory_id', 'business_type_id']);
        $data['business_category_id'] = $this->idOf(BusinessCategory::class, $request->input('business_category_id'));
        $data['business_subcategory_id'] = $this->idOf(BusinessSubcategory::class, $request->input('business_subcategory_id'));
        $data['business_type_id'] = $this->idOf(BusinessType::class, $request->input('business_type_id'));

        $business = $provisioner->create($request->user(), $data);
        $business->setAttribute('my_role_enum', BusinessRole::from(BusinessRole::PRIMARY_ADMIN));
        $audit->record('business.created', $request->user(), $business, [], $request->ip());

        return (new BusinessResource($business))->response()->setStatusCode(201);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function idOf(string $model, mixed $ulid): ?int
    {
        if (! is_string($ulid) || $ulid === '') {
            return null;
        }

        $id = $model::query()->where('ulid', $ulid)->value('id');

        return $id === null ? null : (int) $id;
    }
}
