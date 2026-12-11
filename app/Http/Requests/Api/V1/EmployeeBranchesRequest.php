<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeBranchesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', $this->route('employee'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $actor */
        $actor = $this->user();

        return [
            'branch_ids' => $actor->isOwner() ? ['present', 'array'] : ['required', 'array', 'min:1'],
            'branch_ids.*' => ['integer', 'distinct', Rule::in($actor->accessibleBranchIds())],
        ];
    }
}
