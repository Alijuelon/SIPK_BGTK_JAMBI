<?php

namespace App\Http\Controllers;

use App\Services\AnnouncementService;
use App\Support\ReferenceOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AnnouncementAdminController extends Controller
{
    public function __construct(private AnnouncementService $announcements) {}

    /**
     * Kategori baku ditambah kategori lama yang sudah tersimpan di database.
     *
     * @return array<int, string>
     */
    private function categories(): array
    {
        $existing = DB::table('announcements')
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category')
            ->map(fn ($value) => (string) $value)
            ->filter()
            ->all();

        return collect(ReferenceOptions::ANNOUNCEMENT_CATEGORIES)
            ->merge($existing)
            ->unique()
            ->values()
            ->all();
    }

    public function index(): Response
    {
        return Inertia::render('AdminBgtk/Announcements', [
            'announcements' => $this->announcements->list(),
            'categories' => $this->categories(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100', Rule::in($this->categories())],
            'summary' => ['required', 'string', 'max:500'],
            'body' => ['required', 'string'],
            'status' => ['required', 'in:draft,published'],
            'pinned' => ['boolean'],
        ]);

        $this->announcements->create($validated, $request->user());

        return back()->with('status', 'Pengumuman tersimpan.');
    }

    public function update(Request $request, int $announcement): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100', Rule::in($this->categories())],
            'summary' => ['required', 'string', 'max:500'],
            'body' => ['required', 'string'],
            'status' => ['required', 'in:draft,published'],
            'pinned' => ['boolean'],
        ]);

        $this->announcements->update($announcement, $validated, $request->user());

        return back()->with('status', 'Pengumuman diperbarui.');
    }

    public function destroy(Request $request, int $announcement): RedirectResponse
    {
        $this->announcements->delete($announcement, $request->user());

        return back()->with('status', 'Pengumuman dihapus.');
    }
}
