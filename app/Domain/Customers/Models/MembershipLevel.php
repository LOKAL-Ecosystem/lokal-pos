<?php

namespace App\Domain\Customers\Models;

use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $position
 * @property string $name
 * @property string $min_spend
 * @property string $points_multiplier
 */
#[Fillable(['name', 'min_spend', 'points_multiplier'])]
class MembershipLevel extends Model
{
    use BelongsToOrganization;
}
