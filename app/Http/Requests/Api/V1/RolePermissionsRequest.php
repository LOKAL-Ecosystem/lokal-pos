<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::RolesManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $grantable = array_filter(Permission::cases(), fn (Permission $p): bool => ! $p->isOwnerOnly());

        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(array_column($grantable, 'value'))],
        ];
    }
}
