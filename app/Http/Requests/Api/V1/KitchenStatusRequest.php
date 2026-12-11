<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Sales\Enums\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KitchenStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::KitchenOperate->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Cancelling is a cash matter, not a kitchen one.
        $steps = [OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed];

        return [
            'from' => ['required', Rule::enum(OrderStatus::class)->only($steps)],
            'status' => ['required', Rule::enum(OrderStatus::class)->only($steps)],
        ];
    }
}
