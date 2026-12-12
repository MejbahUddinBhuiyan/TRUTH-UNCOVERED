<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
     * Register a new citizen, admin (@test domain required), or other account.
     */
    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'account_type' => ['nullable', 'string', Rule::in(['citizen', 'admin', 'other'])],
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

        if ($accountType === 'admin' && ! $this->hasAdminTestEmail($validated['email'])) {
            throw ValidationException::withMessages([
                'email' => __('citizen.errors.admin_email_test'),
            ]);
        }

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);

        $user->forceFill([
            'account_type' => $accountType,
            'is_admin' => $accountType === 'admin',
        ])->save();

        Auth::login($user);

        $request->session()->regenerate();

        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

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
    public function login(Request $request): RedirectResponse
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

        if ($accountType === 'admin' && ! $this->hasAdminTestEmail($validated['email'])) {
            return back()
                ->withErrors([
                    'email' => __('citizen.errors.admin_email_test'),
                ])
                ->onlyInput('email', 'account_type');
        }

        if (! Auth::attempt(
            ['email' => $validated['email'], 'password' => $validated['password']],
            $request->boolean('remember')
        )) {
            return back()
                ->withErrors([
                    'email' => __('citizen.invalid_credentials'),
                ])
                ->onlyInput('email', 'account_type');
        }

        $user = $request->user();

        if ($accountType === 'admin' && ! $user->isAdmin()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors([
                    'email' => __('citizen.errors.admin_role_mismatch'),
                ])
                ->onlyInput('email', 'account_type');
        }

        if ($accountType !== null && $accountType !== 'admin' && $user->isAdmin()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors([
                    'account_type' => __('citizen.errors.use_admin_option'),
                ])
                ->onlyInput('email', 'account_type');
        }

        $request->session()->regenerate();

        if ($user->isAdmin()) {
            $request->session()->forget('url.intended');

            return redirect()->route('admin.dashboard');
        }

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Log out while preserving the selected language.
     */
    public function logout(Request $request): RedirectResponse
    {
        $locale = $request->session()->get('locale', 'en');

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (in_array($locale, ['en', 'bn'], true)) {
            $request->session()->put('locale', $locale);
        }

        return redirect()->route('home');
    }

    private function hasAdminTestEmail(string $email): bool
    {
        return preg_match('/@test(\.|$)/i', trim($email)) === 1;
    }
}
