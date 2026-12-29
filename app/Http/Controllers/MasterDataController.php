<?php

namespace App\Http\Controllers;

use App\Services\MasterDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MasterDataController extends Controller
{
    public function master(Request $request, string $table, MasterDataService $master): Response
    {
        $master->assertTable($table);
        $this->authorize('manage-master');

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => trim((string) $request->query('status', '')),
            'type' => trim((string) $request->query('type', '')),
            'parent_id' => trim((string) $request->query('parent_id', '')),
            'region_id' => trim((string) $request->query('region_id', '')),
            'education_level_id' => trim((string) $request->query('education_level_id', '')),
            'school_id' => trim((string) $request->query('school_id', '')),
            'employment_status' => trim((string) $request->query('employment_status', '')),
            'rank_grade' => trim((string) $request->query('rank_grade', '')),
            'is_active' => trim((string) $request->query('is_active', '')),
            'valid_on' => trim((string) $request->query('valid_on', '')),
        ];
        $paginator = $master->paginate($table, $filters);

        return Inertia::render('SuperAdmin/Master', [
            'table' => $table,
            'tables' => $master->tableOptions(),
            'meta' => $master->meta($table),
            'options' => $master->options(),
            'items' => $paginator->items(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
            ],
            'query' => $filters,
        ]);
    }

    public function save(Request $request, string $table, MasterDataService $master): RedirectResponse
    {
        $master->assertTable($table);
        $this->authorize('manage-master');

        $master->create(
            $table,
            $request->except(['_method', '_token']),
            $request->user(),
            $request->file('file'),
        );

        return back()->with('status', 'Data master tersimpan.');
    }

    public function update(Request $request, string $table, int $id, MasterDataService $master): RedirectResponse
    {
        $master->assertTable($table);
        $this->authorize('manage-master');

        $master->update(
            $table,
            $id,
            $request->except(['_method', '_token']),
            $request->user(),
            $request->file('file'),
        );

        return back()->with('status', 'Data master diperbarui.');
    }

    public function disable(Request $request, string $table, int $id, MasterDataService $master): RedirectResponse
    {
        $master->assertTable($table);
        $this->authorize('manage-master');

        $master->disable($table, $id, $request->user());

        return back()->with('status', 'Data master dinonaktifkan.');
    }

    public function destroy(Request $request, string $table, int $id, MasterDataService $master): RedirectResponse
    {
        $master->assertTable($table);
        $this->authorize('manage-master');

        $master->delete($table, $id, $request->user());

        return back()->with('status', 'Data master dihapus.');
    }
}
