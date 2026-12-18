<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CitizenAuthController extends Controller
{
    /**
     * Display the registration page.
     */
    public function showRegister(): View
    {
        return view('auth.register');
    }

    /**
     * Public registration creates only non-administrative accounts.
     */
    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'account_type' => ['nullable', 'string', Rule::in(['citizen', 'other'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:254',
                Rule::unique('users', 'email'),
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
                'regex:/^(?=.*\p{L})(?=.*[0-9]).+$/u',
            ],
        ], [
            'account_type.in' => __('citizen.errors.account_type_invalid'),
            'name.required' => __('citizen.errors.name_required'),
            'name.max' => __('citizen.errors.name_max'),
            'email.required' => __('citizen.errors.email_required'),
            'email.email' => __('citizen.errors.email_invalid'),
            'email.max' => __('citizen.errors.email_max'),
            'email.unique' => __('citizen.errors.email_taken'),
            'password.required' => __('citizen.errors.password_required'),
            'password.min' => __('citizen.errors.password_min'),
            'password.regex' => __('citizen.errors.password_format'),
            'password.confirmed' => __('citizen.errors.password_confirmed'),
        ]);

        $accountType = $validated['account_type'] ?? 'citizen';

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);

        $user->forceFill([
            'account_type' => $accountType,
            'is_admin' => false,
        ])->save();

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Display the login page.
     */
    public function showLogin(): View
    {
        return view('auth.login');
    }

    /**
     * Authenticate a user and redirect based on account type.
     */
    public function login(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'account_type' => ['nullable', 'string', Rule::in(['citizen', 'admin', 'other'])],
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'account_type.in' => __('citizen.errors.account_type_invalid'),
            'email.required' => __('citizen.errors.email_required'),
            'email.email' => __('citizen.errors.email_invalid'),
            'password.required' => __('citizen.errors.password_required'),
        ]);

        $accountType = $validated['account_type'] ?? null;

        if (! Auth::attemptWhen(
            ['email' => $validated['email'], 'password' => $validated['password']],
            static function (User $user) use ($accountType): bool {
                if ($accountType === null) {
                    return true;
                }

                if ($user->isAdmin()) {
                    return $accountType === 'admin';
                }

                return $accountType !== 'admin' && $accountType === ($user->account_type ?? 'citizen');
            },
            $request->boolean('remember')
        )) {
            if ($request->expectsJson()) {
                return response()->json([
                    'code' => 'AUTH_REQUIRED',
                    'message' => __('citizen.invalid_credentials'),
                ], 422)->header('Cache-Control', 'private, no-store');
            }

            return back()
                ->withErrors([
                    'email' => __('citizen.invalid_credentials'),
                ])
                ->onlyInput('email', 'account_type');
        }

        // Regenerate the session after successful authentication.
        $request->session()->regenerate();

        if ($request->expectsJson()) {
            $citizen = ! $request->user()->isAdmin();
            $ready = $citizen && $request->user()->offline_access_revoked_at === null
                && is_string($request->user()->offline_account_id) && Str::isUuid($request->user()->offline_account_id);

            return response()->json([
                'authenticated' => true,
                'owner' => $request->user()->isAdmin() ? null : (string) $request->user()->id,
                'account_id' => $ready ? $request->user()->offlineAccountId() : null,
                'offline_status' => $citizen ? ($ready ? 'ready' : 'revoked') : null,
                'role' => $request->user()->isAdmin() ? 'admin' : 'citizen',
            ])->header('Cache-Control', 'private, no-store');
        }

        // Administrators always enter the Admin Dashboard.
        if ($request->user()->isAdmin()) {
            $request->session()->forget('url.intended');

            return redirect()->route('admin.dashboard');
        }

        // Ordinary citizens enter the Citizen Dashboard.
        return redirect()->intended(route('dashboard'));
    }

    /**
     * Log out while preserving the selected language.
     */
    public function logout(Request $request): RedirectResponse
    {
        // Remember the language without retaining the login session.
        $locale = $request->session()->get('locale', 'en');

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Preserve only the supported language preferences.
        if (in_array($locale, ['en', 'bn'], true)) {
            $request->session()->put('locale', $locale);
        }

        return redirect()->route('home');
    }
}
