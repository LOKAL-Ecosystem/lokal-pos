<?php

namespace App\Domain\Notifications;

use Illuminate\Notifications\Notification;

/**
 * One in-app notification: a short title, one line of detail and the screen
 * that deals with it. Stored only; nothing is mailed.
 */
class Alert extends Notification
{
    /**
     * @param  string  $kind  what happened, e.g. expense.pending
     * @param  string  $link  path in the app that handles it
     * @param  int|null  $branchId  the branch it is about; the app switches to it when opened
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly string $link,
        public readonly ?int $branchId = null,
    ) {}

    /** @return list<class-string> */
    public function via(object $notifiable): array
    {
        return [BranchDatabaseChannel::class];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->kind;
    }

    /** @return array{title: string, body: string, link: string} */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'link' => $this->link];
    }
}
