<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Support\Audit\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can(Permission::ActivityLogsView->value), 403);

        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:60'],
        ]);

        // visibleTo applies first, so a filter can only narrow what is allowed.
        $page = ActivityLog::query()
            ->visibleTo($actor)
            ->with('user')
            ->when($filters['branch_id'] ?? null, fn ($query, $id) => $query->where('branch_id', $id))
            ->when($filters['user_id'] ?? null, fn ($query, $id) => $query->where('user_id', $id))
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->through(fn (ActivityLog $log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'branch_id' => $log->branch_id,
                'user' => $log->user === null ? null : ['id' => $log->user->id, 'name' => $log->user->name],
                'subject_type' => $log->subject_type === null ? null : class_basename($log->subject_type),
                'subject_id' => $log->subject_id,
                'before' => $log->before,
                'after' => $log->after,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        return response()->json([
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
