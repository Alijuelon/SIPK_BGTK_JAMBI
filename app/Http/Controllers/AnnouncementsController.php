<?php

namespace App\Http\Controllers;

use App\Http\Resources\AnnouncementResource;
use App\Services\PublicAnnouncementService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AnnouncementsController extends Controller
{
    public function index(Request $request, PublicAnnouncementService $announcements): Response
    {
        $filters = $request->only(['q', 'category']);
        $paginator = $announcements->paginate($filters);

        return Inertia::render('Announcements/Index', [
            'announcements' => AnnouncementResource::collection($paginator->getCollection())->resolve(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ],
            'query' => $filters,
            'categories' => $announcements->categories(),
        ]);
    }

    public function show(PublicAnnouncementService $announcements, string $announcement): Response
    {
        $model = $announcements->find($announcement);

        return Inertia::render('Announcements/Show', [
            'announcement' => (new AnnouncementResource($model))->resolve(),
            'related' => AnnouncementResource::collection($announcements->related($model))->resolve(),
        ]);
    }
}
