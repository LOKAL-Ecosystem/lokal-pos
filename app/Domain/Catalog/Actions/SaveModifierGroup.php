<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\Modifier;
use App\Domain\Catalog\Models\ModifierGroup;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

class SaveModifierGroup
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $modifiers  those left out are removed
     */
    public function __invoke(ModifierGroup $group, array $data, array $modifiers): ModifierGroup
    {
        return DB::transaction(function () use ($group, $data, $modifiers): ModifierGroup {
            $group->fill($data);
            Audit::save($group, 'modifier_group');

            $existing = $group->modifiers()->get()->keyBy('id');

            foreach ($existing->except(array_filter(array_column($modifiers, 'id'))) as $removed) {
                $removed->delete();
                Audit::record('modifier.deleted', $removed, ['name' => $removed->name]);
            }

            foreach ($modifiers as $order => $input) {
                $modifier = isset($input['id']) ? $existing->get((int) $input['id']) : null;

                if ($modifier === null) {
                    $modifier = new Modifier;
                    $modifier->modifier_group_id = $group->id;
                }

                $modifier->fill([...$input, 'sort_order' => $order]);
                Audit::save($modifier, 'modifier');
            }

            return $group->load('modifiers')->loadCount('products');
        });
    }
}
