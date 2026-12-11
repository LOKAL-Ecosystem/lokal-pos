<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\MeResource;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function show(Request $request): MeResource
    {
        return new MeResource($this->actor($request));
    }

    public function update(UpdateProfileRequest $request): MeResource
    {
        $user = $this->actor($request);

        DB::transaction(function () use ($user, $request): void {
            $user->fill($request->validated());
            Audit::save($user, 'profile', $user->employee?->soleBranchId());
            $user->employee?->update(['name' => $user->name]);
        });

        return new MeResource($user);
    }
}
