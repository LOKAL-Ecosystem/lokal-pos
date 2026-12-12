<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Models\Branch;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The caller's own notifications. Those about a branch the caller no longer
 * works at are hidden, like everything else of that branch.
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $unreadOnly = $request->validate(['unread' => ['nullable', 'boolean']])['unread'] ?? false;

        $page = $this->visible($actor)
            ->when($unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->latest()
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        /** @var list<DatabaseNotification> $items */
        $items = $page->items();
        $names = Branch::query()->whereKey(array_filter(array_map(fn (DatabaseNotification $n) => $n->getAttribute('branch_id'), $items)))->pluck('name', 'id');

        return response()->json([
            'data' => array_map(fn (DatabaseNotification $n): array => $this->present($n, $names->all()), $items),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'unread_count' => $this->visible($actor)->whereNull('read_at')->count(),
            ],
        ]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $actor = $this->actor($request);
        /** @var DatabaseNotification $found */
        $found = $this->visible($actor)->findOrFail($notification);
        $found->markAsRead();

        $branchId = $found->getAttribute('branch_id');
        $names = $branchId === null ? [] : Branch::query()->whereKey($branchId)->pluck('name', 'id')->all();

        return response()->json(['data' => $this->present($found, $names)]);
    }

    public function readAll(Request $request): Response
    {
        $this->visible($this->actor($request))->whereNull('read_at')->update(['read_at' => now()]);

        return response()->noContent();
    }

    /** @return MorphMany<DatabaseNotification, User> */
    private function visible(User $actor): MorphMany
    {
        $notifications = $actor->notifications();

        if (! $actor->isOwner()) {
            $branches = $actor->accessibleBranchIds();
            $notifications->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhereIn('branch_id', $branches));
        }

        return $notifications;
    }

    /**
     * @param  array<int, string>  $branchNames
     * @return array<string, mixed>
     */
    private function present(DatabaseNotification $notification, array $branchNames): array
    {
        /** @var array{title?: string, body?: string, link?: string} $data */
        $data = $notification->data;
        $branchId = $notification->getAttribute('branch_id');

        return [
            'id' => $notification->id,
            'kind' => $notification->type,
            'title' => $data['title'] ?? '',
            'body' => $data['body'] ?? '',
            'link' => $data['link'] ?? null,
            'branch_id' => $branchId,
            'branch_name' => $branchId === null ? null : ($branchNames[$branchId] ?? null),
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
