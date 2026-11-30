<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Amenities\SaveAmenityRequest;
use App\Http\Requests\Admin\Apartment\SyncAmenitiesRequest;
use App\Http\Resources\Admin\AdminApartmentResource;
use App\Http\Resources\Admin\AmenityResource;
use App\Models\Amenity;
use App\Models\Apartment;
use App\Services\Amenity\AmenityService;
use App\Services\Apartment\ApartmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Catalogue des équipements (création, libellés, suppression) et équipements d'un logement. */
class AmenityController extends Controller
{
    public function __construct(
        private readonly AmenityService $amenities,
        private readonly ApartmentService $apartments,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Amenity::class);

        return AmenityResource::collection($this->amenities->catalog());
    }

    public function store(SaveAmenityRequest $request): JsonResponse
    {
        Gate::authorize('create', Amenity::class);

        return (new AmenityResource($this->amenities->create($request->label())))->response()->setStatusCode(201);
    }

    public function update(SaveAmenityRequest $request, Amenity $amenity): AmenityResource
    {
        Gate::authorize('update', $amenity);

        return new AmenityResource($this->amenities->update($amenity, $request->label()));
    }

    public function destroy(Amenity $amenity): Response
    {
        Gate::authorize('delete', $amenity);
        $this->amenities->delete($amenity);

        return response()->noContent();
    }

    public function sync(SyncAmenitiesRequest $request, Apartment $apartment): AdminApartmentResource
    {
        Gate::authorize('update', $apartment);

        return new AdminApartmentResource($this->apartments->syncAmenities($apartment, $request->amenityIds()));
    }
}
