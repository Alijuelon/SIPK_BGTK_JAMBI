<?php

namespace App\Http\Controllers;

use App\Models\FinancialProfile;
use App\Support\ReferenceOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MasterProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        $gtk = DB::table('gtk_profiles')
            ->where('user_id', $user->id)
            ->first(['id', 'nuptk', 'nip', 'employment_status', 'rank_grade', 'position', 'subject', 'school_id', 'nik_encrypted']);

        $school = $gtk?->school_id
            ? DB::table('schools')->where('id', $gtk->school_id)->first(['id', 'name'])
            : null;

        $finance = DB::table('financial_profiles')->where('user_id', $user->id)->first();

        return Inertia::render('settings/MasterProfile', [
            'profile' => [
                'nuptk' => $gtk?->nuptk,
                'nip' => $gtk?->nip,
                'employment_status' => $gtk?->employment_status,
                'rank_grade' => $gtk?->rank_grade,
                'position' => $gtk?->position,
                'subject' => $gtk?->subject,
                'school_id' => $gtk?->school_id ? (int) $gtk->school_id : null,
                'school_name' => $school?->name,
                'nik' => $this->decryptOrNull($gtk?->nik_encrypted),
            ],
            'finance' => [
                'recipient_tax_status' => $finance?->recipient_tax_status,
                'bank_name' => $finance?->bank_name,
                'account' => $this->decryptOrNull($finance?->account_number_encrypted),
                'npwp' => $this->decryptOrNull($finance?->npwp_encrypted),
                'verification_status' => $finance?->verification_status,
            ],
            'phone' => $user->phone,
            'options' => [
                'employment_statuses' => ReferenceOptions::EMPLOYMENT_STATUSES,
                'grades' => ReferenceOptions::GRADES,
                'tax_statuses' => ReferenceOptions::recipientTaxStatusOptions(),
                'schools' => DB::table('schools')
                    ->where('status', 'active')
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn ($row) => ['value' => (int) $row->id, 'label' => (string) $row->name])
                    ->values(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $v = $request->validate([
            'nuptk' => 'nullable|string|max:32',
            'nip' => 'nullable|string|max:32',
            'employment_status' => ['nullable', Rule::in(ReferenceOptions::EMPLOYMENT_STATUSES)],
            'rank_grade' => ['nullable', Rule::in(ReferenceOptions::GRADES)],
            'position' => 'nullable|string|max:100',
            'subject' => 'nullable|string|max:100',
            'school_id' => 'nullable|exists:schools,id',
            'nik' => 'nullable|digits:16',
            'bank_name' => 'nullable|string|max:100',
            'account' => 'nullable|string|max:50',
            'npwp' => 'nullable|string|max:50',
            'recipient_tax_status' => ['nullable', Rule::in(array_keys(ReferenceOptions::RECIPIENT_TAX_STATUSES))],
        ]);

        $nik = trim((string) ($v['nik'] ?? ''));

        DB::table('gtk_profiles')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'name' => $user->name,
                'nuptk' => $this->nullIfBlank($v['nuptk'] ?? null),
                'nip' => $this->nullIfBlank($v['nip'] ?? null),
                'employment_status' => $this->nullIfBlank($v['employment_status'] ?? null),
                'rank_grade' => $this->nullIfBlank($v['rank_grade'] ?? null),
                'position' => $this->nullIfBlank($v['position'] ?? null),
                'subject' => $this->nullIfBlank($v['subject'] ?? null),
                'school_id' => $v['school_id'] ?? null,
                'nik_encrypted' => $nik !== '' ? Crypt::encryptString($nik) : null,
                'status' => 'active',
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        $existing = DB::table('financial_profiles')->where('user_id', $user->id)->first();

        $financeRow = [
            'bank_name' => $this->nullIfBlank($v['bank_name'] ?? null),
            'account_number_encrypted' => $this->encryptOrNone($v['account'] ?? null),
            'account_number_masked' => FinancialProfile::mask($v['account'] ?? null),
            'npwp_encrypted' => $this->encryptOrNone($v['npwp'] ?? null),
            'npwp_masked' => FinancialProfile::mask($v['npwp'] ?? null),
            'recipient_tax_status' => $this->nullIfBlank($v['recipient_tax_status'] ?? null),
            'updated_by' => $user->id,
            'updated_at' => now(),
        ];

        if ($existing === null) {
            $financeRow += [
                'user_id' => $user->id,
                'recipient_type' => $user->hasRole('fasilitator') ? 'fasilitator' : 'peserta',
                'verification_status' => 'unverified',
                'created_at' => now(),
            ];
        } else {
            // Data keuangan berubah ⇒ verifikasi keuangan sebelumnya tidak lagi berlaku.
            $financeRow += [
                'verification_status' => 'unverified',
                'verification_note' => null,
                'verified_by' => null,
                'verified_at' => null,
            ];
        }

        DB::table('financial_profiles')->updateOrInsert(['user_id' => $user->id], $financeRow);

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'master_profile.updated',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Profil master tersimpan.');
    }

    private function decryptOrNull(?string $encrypted): ?string
    {
        if ($encrypted === null || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    private function nullIfBlank(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === null || $value === '' ? null : (string) $value;
    }

    private function encryptOrNone(mixed $value): ?string
    {
        $value = $this->nullIfBlank($value);

        return $value === null ? null : Crypt::encryptString($value);
    }
}
