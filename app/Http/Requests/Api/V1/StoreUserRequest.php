<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\Employee;
use App\Domain\Identity\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', User::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $actor */
        $actor = $this->user();

        return [
            'employee_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($actor): void {
                $employee = Employee::query()->visibleTo($actor)->whereNull('user_id')->where('id', $value)->first();

                if ($employee === null || ! $actor->coversBranchesOf($employee)) {
                    $fail('validation.exists')->translate();
                }
            }],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'role' => ['required', Rule::in(self::assignableRoles($actor))],
        ];
    }

    /** @return list<string> */
    public static function assignableRoles(User $actor): array
    {
        $own = $actor->roleName();

        return array_values(array_map(
            fn (RoleName $role): string => $role->value,
            array_filter(RoleName::cases(), fn (RoleName $role): bool => (bool) $own?->canManage($role)),
        ));
    }
}
