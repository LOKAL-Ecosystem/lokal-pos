<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Customers\Models\MembershipLevel;
use App\Domain\Identity\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class MembershipLevelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::LoyaltyManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'min_spend' => ['required', 'numeric', 'decimal:0,2', 'between:0,999999999999'],
            'points_multiplier' => ['required', 'numeric', 'decimal:0,2', 'between:1,10'],
        ];
    }

    /**
     * Levels go up: each asks for more spending and pays at least as many points.
     *
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $level = $this->route('level');

            if (! $level instanceof MembershipLevel || $validator->errors()->isNotEmpty()) {
                return;
            }

            $others = MembershipLevel::query()->where('organization_id', $level->organization_id)->whereKeyNot($level->id)->get();
            $spend = (float) $this->input('min_spend');
            $multiplier = (float) $this->input('points_multiplier');

            if ($level->position === 1 && $spend !== 0.0) {
                $validator->errors()->add('min_spend', 'Tingkat pertama dimulai dari Rp0.');
            }

            foreach ($others as $other) {
                $below = $other->position < $level->position;

                if ($below && ($spend <= (float) $other->min_spend)) {
                    $validator->errors()->add('min_spend', "Harus lebih besar dari batas {$other->name}.");
                }

                if (! $below && ($spend >= (float) $other->min_spend)) {
                    $validator->errors()->add('min_spend', "Harus lebih kecil dari batas {$other->name}.");
                }

                if ($below && $multiplier < (float) $other->points_multiplier) {
                    $validator->errors()->add('points_multiplier', "Tidak boleh lebih rendah dari {$other->name}.");
                }

                if (! $below && $multiplier > (float) $other->points_multiplier) {
                    $validator->errors()->add('points_multiplier', "Tidak boleh lebih tinggi dari {$other->name}.");
                }
            }
        }];
    }
}
