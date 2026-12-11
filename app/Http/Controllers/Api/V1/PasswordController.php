<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdatePasswordRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\Response;

class PasswordController extends Controller
{
    public function update(UpdatePasswordRequest $request): Response
    {
        $user = $this->actor($request);
        $user->update(['password' => $request->validated('password')]);

        Audit::record('profile.password_changed', $user, branchId: $user->employee?->soleBranchId());

        return response()->noContent();
    }
}
