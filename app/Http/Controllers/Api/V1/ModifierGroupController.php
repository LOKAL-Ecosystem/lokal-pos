<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\Actions\SaveModifierGroup;
use App\Domain\Catalog\Models\ModifierGroup;
use App\Domain\Identity\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ModifierGroupRequest;
use App\Http\Resources\ModifierGroupResource;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ModifierGroupController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize(Permission::CatalogManage->value);

        return ModifierGroupResource::collection(
            ModifierGroup::query()
                ->visibleTo($this->actor($request))
                ->with('modifiers')
                ->withCount('products')
                ->orderBy('name')
                ->get(),
        );
    }

    public function store(ModifierGroupRequest $request, SaveModifierGroup $save): ModifierGroupResource
    {
        $group = new ModifierGroup;
        $group->organization_id = $this->actor($request)->organization_id;

        return $this->save($group, $request, $save);
    }

    public function show(ModifierGroup $modifierGroup): ModifierGroupResource
    {
        Gate::authorize(Permission::CatalogManage->value);

        return new ModifierGroupResource($modifierGroup->load('modifiers')->loadCount('products'));
    }

    public function update(ModifierGroupRequest $request, ModifierGroup $modifierGroup, SaveModifierGroup $save): ModifierGroupResource
    {
        return $this->save($modifierGroup, $request, $save);
    }

    public function destroy(ModifierGroup $modifierGroup): Response
    {
        Gate::authorize(Permission::CatalogManage->value);

        DB::transaction(function () use ($modifierGroup): void {
            $modifierGroup->products()->detach();
            $modifierGroup->delete();
            Audit::record('modifier_group.deleted', $modifierGroup, ['name' => $modifierGroup->name]);
        });

        return response()->noContent();
    }

    private function save(ModifierGroup $group, ModifierGroupRequest $request, SaveModifierGroup $save): ModifierGroupResource
    {
        return new ModifierGroupResource($save(
            $group,
            $request->safe()->except('modifiers'),
            array_values((array) $request->validated('modifiers')),
        ));
    }
}
