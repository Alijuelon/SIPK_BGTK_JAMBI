<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        $profile = \Illuminate\Support\Facades\DB::table('application_profiles')
            ->join('applications', 'applications.id', '=', 'application_profiles.application_id')
            ->where('applications.user_id', $request->user()->id)
            ->latest('application_profiles.id')
            ->first(['application_profiles.nik_encrypted', 'application_profiles.account_masked', 'application_profiles.tax_id_masked']);

        $nikMasked = null;
        if ($profile && $profile->nik_encrypted) {
            try {
                $nik = \Illuminate\Support\Facades\Crypt::decryptString((string) $profile->nik_encrypted);
                $nikMasked = str_repeat('•', max(0, strlen($nik) - 4)).substr($nik, -4);
            } catch (\Throwable) {
                $nikMasked = null;
            }
        }

        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'maskedIdentity' => [
                'nik' => $nikMasked,
                'account' => $profile->account_masked ?? null,
                'tax_id' => $profile->tax_id_masked ?? null,
            ],
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
