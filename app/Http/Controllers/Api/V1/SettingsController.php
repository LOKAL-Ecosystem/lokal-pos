<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Models\Organization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SettingsRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->respond($this->actor($request)->organization);
    }

    public function update(SettingsRequest $request): JsonResponse
    {
        $organization = $this->actor($request)->organization;

        DB::transaction(function () use ($organization, $request): void {
            $organization->fill($request->validated());
            Audit::save($organization, 'organization');
        });

        return $this->respond($organization);
    }

    private function respond(Organization $organization): JsonResponse
    {
        return response()->json(['data' => [
            'name' => $organization->name,
            'timezone' => $organization->timezone,
            'currency' => $organization->refresh()->currency,
        ]]);
    }
}
