<?php

namespace App\Http\Resources;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Employee
 */
class EmployeeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();

        // Looked up once per request, not once per listed employee.
        if (! $request->attributes->has('accessible_branch_ids')) {
            $request->attributes->set('accessible_branch_ids', $viewer->accessibleBranchIds());
        }

        $allowed = (array) $request->attributes->get('accessible_branch_ids');

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'phone' => $this->phone,
            'hired_at' => $this->hired_at?->format('Y-m-d'),
            // Never reveal branches outside the viewer's access.
            'branches' => $this->branches->whereIn('id', $allowed)
                ->map(fn (Branch $branch): array => ['id' => $branch->id, 'code' => $branch->code, 'name' => $branch->name])
                ->values(),
            'account' => $this->user === null ? null : [
                'id' => $this->user->id,
                'email' => $this->user->email,
                'role' => $this->user->roleName()?->value,
                'is_active' => $this->user->is_active,
            ],
        ];
    }
}
