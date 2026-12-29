<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\User;

/**
 * Mengirim alert in-app ke peran terkait, pengguna terdampak, dan pelaku.
 * Semua notifikasi masuk ke tabel `notifications` (lonceng + halaman Notifikasi).
 */
final class AlertService
{
    public function __construct(private readonly NotificationDispatchService $notifier) {}

    /**
     * @param  array<int, string>  $roles
     * @param  array<int, int|string>  $targetUserIds
     */
    public function dispatch(
        User $actor,
        string $type,
        string $title,
        string $body,
        array $roles = [],
        array $targetUserIds = [],
        ?int $activityId = null,
        ?string $targetTitle = null,
        ?string $targetBody = null,
        ?string $actorRole = null,
    ): void {
        $actorId = (string) $actor->id;

        $targetIds = collect($targetUserIds)
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->reject(fn (string $id) => $id === $actorId)
            ->unique()
            ->values();

        if ($activityId !== null && ! Activity::query()->whereKey($activityId)->exists()) {
            $activityId = null;
        }

        $existingUserIds = User::query()
            ->whereIn('id', $targetIds->concat([$actorId])->all())
            ->pluck('id')
            ->map(fn ($id) => (string) $id);

        $actorExists = $existingUserIds->contains($actorId);
        $targetIds = $targetIds->filter(fn (string $id) => $existingUserIds->contains($id))->values();

        if ($targetIds->isNotEmpty()) {
            $this->notifier->send(
                $targetIds,
                $activityId,
                $type,
                $targetTitle ?? $title,
                $targetBody ?? $body,
            );
        }

        foreach ($roles as $role) {
            $roleIds = User::query()
                ->where('is_active', true)
                ->whereHas('roles', fn ($query) => $query->where('role', $role))
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->reject(fn (string $id) => $id === $actorId || $targetIds->contains($id))
                ->unique()
                ->values();

            if ($roleIds->isNotEmpty()) {
                $this->notifier->send($roleIds, $activityId, $type, $title, $body, $role);
            }
        }

        if ($actorExists) {
            $this->notifier->send(
                [$actorId],
                $activityId,
                $type,
                $title,
                $body,
                $actorRole,
            );
        }
    }
}
