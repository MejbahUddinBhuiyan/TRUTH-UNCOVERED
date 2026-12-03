<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CitizenAuthController extends Controller
{
    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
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

        // The existing User model hashes passwords via its hashed cast.
        $user = User::create($validated);

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => __('citizen.errors.email_required'),
            'email.email' => __('citizen.errors.email_invalid'),
            'password.required' => __('citizen.errors.password_required'),
        ]);

        if (! Auth::attempt(
            $credentials,
            $request->boolean('remember')
        )) {
            return back()
                ->withErrors([
                    'email' => __('citizen.invalid_credentials'),
                ])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        // Remember the language without retaining the login session.
        $locale = $request->session()->get('locale', 'en');

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Preserve only the allowed language preference.
        if (in_array($locale, ['en', 'bn'], true)) {
            $request->session()->put('locale', $locale);
        }

        return redirect()->route('home');
    }
}
