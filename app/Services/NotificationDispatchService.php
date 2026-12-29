<?php

namespace App\Services;

class NotificationDispatchService
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function send(iterable $userIds, ?int $activityId, string $type, string $title, string $body, ?string $role = null): void
    {
        $this->notifications->send($userIds, $activityId, $type, $title, $body, $role);
    }
}
