<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Customers\Actions\LoyaltyLedger;
use App\Domain\Customers\Models\MembershipLevel;
use App\Domain\Identity\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MembershipLevelRequest;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MembershipLevelController extends Controller
{
    public function __construct(private readonly LoyaltyLedger $loyalty) {}

    /** The three levels, with how the points work, so the screen can explain them. */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize(Permission::CustomersManage->value);

        return response()->json(['data' => [
            'levels' => $this->loyalty->levels($this->actor($request)->organization_id)->map(fn (MembershipLevel $level): array => $this->present($level)),
            'rules' => [
                'earn_per' => LoyaltyLedger::EARN_PER,
                'point_value' => LoyaltyLedger::POINT_VALUE,
                'max_share' => LoyaltyLedger::MAX_SHARE,
            ],
        ]]);
    }

    public function update(MembershipLevelRequest $request, MembershipLevel $level): JsonResponse
    {
        DB::transaction(function () use ($request, $level): void {
            $level->fill($request->validated());
            Audit::save($level, 'membership_level');

            // Thresholds moved, so who is in which level may have too.
            DB::update('UPDATE loyalty_accounts SET membership_level_id = (
                SELECT id FROM membership_levels WHERE organization_id = loyalty_accounts.organization_id
                AND min_spend <= loyalty_accounts.lifetime_spend ORDER BY position DESC LIMIT 1
            ) WHERE organization_id = ?', [$level->organization_id]);
        });

        return response()->json(['data' => $this->present($level->refresh())]);
    }

    /** @return array<string, mixed> */
    private function present(MembershipLevel $level): array
    {
        return [
            'id' => $level->id,
            'position' => $level->position,
            'name' => $level->name,
            'min_spend' => $level->min_spend,
            'points_multiplier' => $level->points_multiplier,
        ];
    }
}
