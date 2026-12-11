<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Branch;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

class SaveBranch
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(Branch $branch, array $data): Branch
    {
        return DB::transaction(function () use ($branch, $data): Branch {
            $branch->fill($data);

            if ($branch->exists) {
                Audit::save($branch, 'branch', $branch->id);
            } else {
                // The id, which is also the log's branch, exists only after saving.
                $branch->save();
                Audit::record('branch.created', $branch, after: $data, branchId: $branch->id);
            }

            return $branch->refresh();
        });
    }
}
