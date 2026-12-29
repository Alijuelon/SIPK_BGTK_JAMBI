<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProgramResource;
use App\Services\PublicProgramService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ProgramsController extends Controller
{
    public function index(Request $request, PublicProgramService $programs): Response
    {
        $filters = $request->only(['q', 'level', 'region', 'gtk_type', 'mode']);
        $paginator = $programs->paginate($filters);

        return Inertia::render('Programs/Index', [
            'programs' => ProgramResource::collection($paginator->getCollection())->resolve(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ],
            'query' => $filters,
            'filters' => $programs->filterOptions(),
        ]);
    }

    public function show(PublicProgramService $programs, string $program): Response
    {
        abort_unless(is_numeric($program), 404);

        return Inertia::render('Programs/Show', [
            'program' => (new ProgramResource($programs->find((int) $program)))->resolve(),
        ]);
    }
}
