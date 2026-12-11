<?php

namespace App\Support\Tenancy;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/** Central master data: shared by every branch of one business. */
trait BelongsToOrganization
{
    /**
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where($this->qualifyColumn('organization_id'), $user->organization_id);
    }
}
