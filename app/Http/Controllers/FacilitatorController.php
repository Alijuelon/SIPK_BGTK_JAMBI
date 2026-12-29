<?php

namespace App\Http\Controllers;

use App\Models\ClassSession;
use App\Models\FinancialProfile;
use App\Models\LearningMaterial;
use App\Support\CommitteeAccess;
use App\Support\ReferenceOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class FacilitatorController extends Controller
{
    private function allowed(ClassSession $session): void
    {
        abort_unless(
            CommitteeAccess::isSessionFacilitator(auth()->user(), $session)
                || CommitteeAccess::canManageMaterials(auth()->user(), $session->activity_id),
            403,
        );
    }

    public function paymentProfile(): Response
    {
        $profile = FinancialProfile::where('user_id', auth()->id())->first();

        return Inertia::render('Facilitator/PaymentProfile', [
            'profile' => $profile ? [
                'recipient_type' => $profile->recipient_type,
                'recipient_tax_status' => $profile->recipient_tax_status,
                'bank_name' => $profile->bank_name,
                'account_holder' => $profile->account_holder,
                'account_masked' => $profile->account_number_masked,
                'npwp_masked' => $profile->npwp_masked,
                'verification_status' => $profile->verification_status,
                'verification_note' => $profile->verification_note,
                'nip' => $profile->nip,
                'birth_place' => $profile->birth_place,
                'birth_date' => $profile->birth_date,
                'gender' => $profile->gender,
                'position' => $profile->position,
                'rank_grade' => $profile->rank_grade,
                'work_unit' => $profile->work_unit,
                'office_address' => $profile->office_address,
                'email' => $profile->email,
            ] : null,
            'genders' => ReferenceOptions::GENDERS,
            'taxStatuses' => ReferenceOptions::recipientTaxStatusOptions(),
        ]);
    }

    public function savePaymentProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'nip' => ['required', 'string', 'max:32'],
            'birth_place' => ['required', 'string', 'max:100'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'gender' => ['required', Rule::in(ReferenceOptions::GENDERS)],
            'position' => ['required', 'string', 'max:150'],
            'rank_grade' => ['required', 'string', 'max:50'],
            'work_unit' => ['required', 'string', 'max:150'],
            'office_address' => ['required', 'string', 'max:500'],
            'email' => ['required', 'email', 'max:150'],
            'bank_name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'string', 'max:50'],
            'account_holder' => ['required', 'string', 'max:150'],
            'npwp' => ['nullable', 'string', 'max:30'],
            'recipient_tax_status' => ['nullable', Rule::in(array_keys(ReferenceOptions::RECIPIENT_TAX_STATUSES))],
        ]);

        $existing = FinancialProfile::where('user_id', $user->id)->first();
        $npwp = filled($validated['npwp'] ?? null) ? $validated['npwp'] : null;

        // Verifikasi Keuangan hanya diulang saat data pembayaran berubah;
        // sunting biodata saja tidak membatalkan verifikasi yang sudah ada.
        $paymentChanged = $existing === null
            || $existing->bank_name !== $validated['bank_name']
            || $existing->account_holder !== $validated['account_holder']
            || $this->decryptOrNull($existing->account_number_encrypted) !== $validated['account_number']
            || $this->decryptOrNull($existing->npwp_encrypted) !== $npwp;

        $attributes = [
            'recipient_type' => 'fasilitator',
            'recipient_tax_status' => $validated['recipient_tax_status'] ?? null,
            'bank_name' => $validated['bank_name'],
            'account_number_encrypted' => Crypt::encryptString($validated['account_number']),
            'account_number_masked' => FinancialProfile::mask($validated['account_number']),
            'account_holder' => $validated['account_holder'],
            'npwp_encrypted' => $npwp !== null ? Crypt::encryptString($npwp) : null,
            'npwp_masked' => $npwp !== null ? FinancialProfile::mask($npwp) : null,
            'nip' => $validated['nip'],
            'birth_place' => $validated['birth_place'],
            'birth_date' => $validated['birth_date'],
            'gender' => $validated['gender'],
            'position' => $validated['position'],
            'rank_grade' => $validated['rank_grade'],
            'work_unit' => $validated['work_unit'],
            'office_address' => $validated['office_address'],
            'email' => $validated['email'],
            'updated_by' => $user->id,
        ];

        if ($paymentChanged) {
            $attributes['verification_status'] = 'unverified';
        }

        FinancialProfile::updateOrCreate(['user_id' => $user->id], $attributes);

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'financial_profile.self_saved',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['bank_name' => $validated['bank_name'], 'payment_changed' => $paymentChanged]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $paymentChanged
                ? 'Data penerima honorarium disimpan dan menunggu verifikasi Keuangan.'
                : 'Biodata fasilitator berhasil diperbarui.',
        ]);

        return back();
    }

    private function decryptOrNull(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return null;
        }
    }

    public function materials(ClassSession $session): Response
    {
        return Inertia::render('Facilitator/Materials', $this->materialsPayload($session));
    }

    /**
     * @return array<string, mixed>
     */
    public function materialsPayload(ClassSession $session): array
    {
        $this->allowed($session);

        $materials = LearningMaterial::query()
            ->where('class_session_id', $session->id)
            ->when($session->activity_class_id, fn ($q) => $q->orWhere('activity_class_id', $session->activity_class_id))
            ->latest()
            ->get(['id', 'class_session_id', 'activity_class_id', 'material_type', 'title', 'description', 'mime', 'size', 'created_at']);

        return [
            'session' => $session->only(['id', 'activity_id', 'activity_class_id', 'title']),
            'materials' => $materials,
            'readOnly' => $this->sessionIsReadOnly($session),
            'workspace' => request()->is('panitia/*') ? 'panitia' : 'fasilitator',
            'config' => [
                'allowed_mimes' => config('learning.materials.allowed_mimes', ['pdf', 'ppt', 'pptx', 'doc', 'docx']),
                'max_size_kb' => config('learning.materials.max_size_kb', 20480),
            ],
        ];
    }

    public function upload(Request $request, ClassSession $session): RedirectResponse
    {
        $this->allowed($session);
        $this->ensureWritable($session);
        $mimes = implode(',', config('learning.materials.allowed_mimes', ['pdf', 'ppt', 'pptx', 'doc', 'docx']));
        $maxKb = config('learning.materials.max_size_kb', 20480);

        $v = $request->validate([
            'title' => 'required|string|max:200',
            'description' => 'nullable|string|max:2000',
            'material_type' => 'nullable|in:materi,bahan_tayang',
            'file' => ['required', 'file', 'mimes:'.$mimes, 'max:'.$maxKb],
        ]);

        $file = $v['file'];
        $path = $file->store('learning-materials', 'private');

        $material = LearningMaterial::create([
            'class_session_id' => $session->id,
            'activity_class_id' => $session->activity_class_id,
            'uploaded_by' => auth()->id(),
            'material_type' => $v['material_type'] ?? 'materi',
            'title' => $v['title'],
            'description' => $v['description'] ?? null,
            'path' => $path,
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
        ]);

        $this->audit($request, 'learning_material.uploaded', [
            'material_id' => $material->id,
            'class_session_id' => $session->id,
            'activity_class_id' => $session->activity_class_id,
            'material_type' => $material->material_type,
        ]);

        return back()->with('status', 'Materi berhasil diunggah.');
    }

    public function replaceMaterial(Request $request, ClassSession $session, LearningMaterial $material): RedirectResponse
    {
        $this->allowed($session);
        $this->ensureWritable($session);
        $this->authorize('manage', $material);
        abort_unless($this->materialBelongsToSessionScope($session, $material), 404);

        $mimes = implode(',', config('learning.materials.allowed_mimes', ['pdf', 'ppt', 'pptx', 'doc', 'docx']));
        $maxKb = config('learning.materials.max_size_kb', 20480);

        $v = $request->validate([
            'title' => 'required|string|max:200',
            'description' => 'nullable|string|max:2000',
            'material_type' => 'nullable|in:materi,bahan_tayang',
            'file' => ['required', 'file', 'mimes:'.$mimes, 'max:'.$maxKb],
        ]);

        $oldPath = $material->path;
        $newPath = $v['file']->store('learning-materials', 'private');

        $material->update([
            'title' => $v['title'],
            'description' => $v['description'] ?? $material->description,
            'material_type' => $v['material_type'] ?? $material->material_type,
            'path' => $newPath,
            'mime' => $v['file']->getMimeType() ?? 'application/octet-stream',
            'size' => $v['file']->getSize(),
        ]);

        if ($oldPath && Storage::disk('private')->exists($oldPath)) {
            Storage::disk('private')->delete($oldPath);
        }

        $this->audit($request, 'learning_material.replaced', [
            'material_id' => $material->id,
            'class_session_id' => $session->id,
        ]);

        return back()->with('status', 'Materi berhasil diperbarui.');
    }

    public function destroyMaterial(Request $request, ClassSession $session, LearningMaterial $material): RedirectResponse
    {
        $this->allowed($session);
        $this->ensureWritable($session);
        $this->authorize('manage', $material);
        abort_unless($this->materialBelongsToSessionScope($session, $material), 404);

        if ($material->path && Storage::disk('private')->exists($material->path)) {
            Storage::disk('private')->delete($material->path);
        }

        $id = $material->id;
        $title = $material->title;
        $material->delete();

        $this->audit($request, 'learning_material.deleted', [
            'material_id' => $id,
            'title' => $title,
            'class_session_id' => $session->id,
        ]);

        return back()->with('status', 'Materi dihapus.');
    }

    public function material(Request $request, ClassSession $session, int $material)
    {
        $m = LearningMaterial::findOrFail($material);
        abort_unless($this->materialBelongsToSessionScope($session, $m), 404);
        $this->authorize('view', $m);
        abort_unless(Storage::disk('private')->exists($m->path), 404);

        $this->audit($request, 'learning_material.downloaded', [
            'material_id' => $material,
            'class_session_id' => $session->id,
        ]);

        return Storage::disk('private')->download($m->path, $this->downloadName($m));
    }

    private function sessionIsReadOnly(ClassSession $session): bool
    {
        return in_array($session->activity?->status, ['completed', 'archived'], true);
    }

    private function ensureWritable(ClassSession $session): void
    {
        abort_if($this->sessionIsReadOnly($session), 422, 'Kegiatan sudah selesai. Materi hanya dapat dilihat.');
    }

    private function materialBelongsToSessionScope(ClassSession $session, LearningMaterial $material): bool
    {
        return (int) $material->class_session_id === $session->id
            || ($session->activity_class_id && (int) $material->activity_class_id === (int) $session->activity_class_id);
    }

    private function downloadName(LearningMaterial $material): string
    {
        $ext = pathinfo($material->path, PATHINFO_EXTENSION);

        return $ext ? $material->title.'.'.$ext : $material->title;
    }

    private function audit(Request $request, string $event, array $metadata): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => $event,
            'ip_address' => $request->ip(),
            'metadata' => json_encode($metadata),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
