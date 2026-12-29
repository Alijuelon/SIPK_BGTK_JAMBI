<?php

namespace App\Services;

use App\Models\IntegrationSetting;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    /** @var array<int, string> */
    private const EXTERNAL_CHANNELS = ['email', 'whatsapp'];

    /**
     * Dispatch in-app notifications and record channel delivery logs without
     * leaking sensitive payloads into notification_logs.
     *
     * @param  iterable<int|string>  $userIds
     */
    public function send(iterable $userIds, ?int $activityId, string $type, string $title, string $body, ?string $role = null): void
    {
        $now = now();
        $notificationRows = [];
        $logRows = [];

        $external = $this->externalChannelStates();

        foreach (collect($userIds)->filter()->unique() as $userId) {
            $notificationRows[] = [
                'user_id' => $userId,
                'activity_id' => $activityId,
                'type' => $type,
                'role' => $role,
                'title' => $title,
                'body' => $body,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $logRows[] = [
                'user_id' => $userId,
                'channel' => 'in_app',
                'event' => $type,
                'status' => 'sent',
                'metadata' => json_encode(['title' => $title, 'activity_id' => $activityId]),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            foreach ($external as $channel => $state) {
                $logRows[] = [
                    'user_id' => $userId,
                    'channel' => $channel,
                    'event' => $type,
                    'status' => $state,
                    'metadata' => json_encode(['title' => $title, 'activity_id' => $activityId]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($notificationRows !== []) {
            DB::table('notifications')->insert($notificationRows);
        }
        if ($logRows !== []) {
            DB::table('notification_logs')->insert($logRows);
        }
    }

    /**
     * External channels are only queued when an integration row exists and is
     * not in manual mode. Credentials are never inspected or logged here.
     *
     * @return array<string, string>
     */
    private function externalChannelStates(): array
    {
        $states = [];
        $rows = IntegrationSetting::whereIn('provider', self::EXTERNAL_CHANNELS)->get();
        foreach ($rows as $row) {
            $states[$row->provider] = $row->manual_mode ? 'manual_mode' : 'queued';
        }

        return $states;
    }
}
