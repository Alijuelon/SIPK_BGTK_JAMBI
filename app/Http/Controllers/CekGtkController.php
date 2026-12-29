<?php

namespace App\Http\Controllers;

use App\Services\GtkCheckService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CekGtkController extends Controller
{
    public function show(Request $request, GtkCheckService $gtk): Response
    {
        return Inertia::render('CekGtk', [
            'attemptsLeft' => $gtk->attemptsLeft($request->user()),
        ]);
    }

    public function check(Request $request, GtkCheckService $gtk): Response
    {
        $validated = $request->validate([
            'type' => ['required', 'in:nuptk,nik'],
            'identity' => ['required', 'digits:16'],
        ]);

        $result = $gtk->check($request->user(), $validated['type'], $validated['identity']);

        return Inertia::render('CekGtk', [
            'result' => $result,
            'attemptsLeft' => $gtk->attemptsLeft($request->user()),
        ]);
    }
}
