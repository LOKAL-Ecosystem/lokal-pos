<?php

namespace App\Support\Audit;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Audit
{
    private const SECRET = ['password', 'remember_token'];

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public static function record(
        string $action,
        ?Model $subject = null,
        array $before = [],
        array $after = [],
        ?int $branchId = null,
        ?User $actor = null,
    ): void {
        $actor ??= Auth::user();
        $organizationId = $actor->organization_id ?? $subject?->getAttribute('organization_id');

        if ($organizationId === null) {
            return;
        }

        $hidden = array_flip(self::SECRET);

        ActivityLog::query()->create([
            'organization_id' => $organizationId,
            'branch_id' => $branchId,
            'user_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'before' => array_diff_key($before, $hidden) ?: null,
            'after' => array_diff_key($after, $hidden) ?: null,
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * Save a model and log "{name}.created" or "{name}.updated" with what changed.
     */
    public static function save(Model $model, string $name, ?int $branchId = null): void
    {
        $created = ! $model->exists;
        $dirty = $model->getDirty();
        $before = $created ? [] : array_intersect_key($model->getRawOriginal(), $dirty);

        $model->save();

        if ($created || $dirty !== []) {
            self::record($name.($created ? '.created' : '.updated'), $model, $before, $dirty, $branchId);
        }
    }
}
