<?php

namespace App\Http\Resources;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user with everything the SPA needs to draw itself.
 *
 * @mixin User
 */
class MeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->roleName()?->value,
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values(),
            'organization' => [
                'name' => $this->organization->name,
                'timezone' => $this->organization->timezone,
                'currency' => $this->organization->currency,
            ],
            'branches' => Branch::query()->visibleTo($this->resource)->orderBy('name')->get()
                ->map(fn (Branch $branch): array => [
                    'id' => $branch->id,
                    'code' => $branch->code,
                    'name' => $branch->name,
                    'is_active' => $branch->is_active,
                ]),
        ];
    }
}
