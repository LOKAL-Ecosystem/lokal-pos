<?php

namespace App\Domain\Notifications;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/** The database channel, with the branch kept in its own column. */
class BranchDatabaseChannel extends DatabaseChannel
{
    /**
     * @param  mixed  $notifiable
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification): array
    {
        return [
            ...parent::buildPayload($notifiable, $notification),
            'branch_id' => $notification instanceof Alert ? $notification->branchId : null,
        ];
    }
}
