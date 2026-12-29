<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AlertService;
use App\Support\AlertRegistry;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membuat alert otomatis untuk setiap aksi mutasi yang berhasil:
 * notifikasi in-app ke peran terkait, pengguna terdampak, dan pelaku, serta toast ke pelaku.
 */
class RecordActionAlert
{
    public function __construct(private readonly AlertService $alerts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();

        /** @var Response $response */
        $response = $next($request);

        if (! $actor instanceof User || ! in_array(strtoupper($request->method()), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $response;
        }

        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        if ($request->hasSession() && $request->session()->has('errors')) {
            return $response;
        }

        $payload = AlertRegistry::resolve($request, $actor);

        if ($payload === null) {
            return $response;
        }

        $this->alerts->dispatch(
            actor: $actor,
            type: $payload['type'],
            title: $payload['title'],
            body: $payload['body'],
            roles: $payload['roles'],
            targetUserIds: $payload['targets'],
            activityId: $payload['activity_id'],
            targetTitle: $payload['target_title'],
            targetBody: $payload['target_body'],
            actorRole: $actor->resolveActiveRole($request->session()->get('active_role')),
        );

        if (! array_key_exists('toast', Inertia::getFlashed())) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $payload['title']]);
        }

        return $response;
    }
}
