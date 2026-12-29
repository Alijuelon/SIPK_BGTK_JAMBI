<?php

namespace App\Http\Controllers;

use App\Services\PublicHomeService;
use Inertia\Inertia;
use Inertia\Response;

final class PublicHomeController extends Controller
{
    public function __invoke(PublicHomeService $home): Response
    {
        return Inertia::render('Welcome', $home->data());
    }
}
