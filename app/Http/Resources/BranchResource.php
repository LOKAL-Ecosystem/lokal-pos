<?php

namespace App\Http\Resources;

use App\Domain\Identity\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Branch
 */
class BranchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'address' => $this->address,
            'phone' => $this->phone,
            'manager' => $this->manager === null ? null : ['id' => $this->manager->id, 'name' => $this->manager->name],
            'operating_hours' => $this->operating_hours,
            'timezone' => $this->timezone,
            'is_active' => $this->is_active,
            'tax_rate' => $this->tax_rate,
            'tax_inclusive' => $this->tax_inclusive,
            'tax_on_service' => $this->tax_on_service,
            'service_charge_rate' => $this->service_charge_rate,
            'cash_rounding' => $this->cash_rounding,
            'cashier_discount_limit' => $this->cashier_discount_limit,
            'allow_negative_stock' => $this->allow_negative_stock,
            'allow_open_bill' => $this->allow_open_bill,
            'receipt_settings' => $this->receipt_settings,
        ];
    }
}
