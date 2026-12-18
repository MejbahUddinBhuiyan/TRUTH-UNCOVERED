<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LanguageController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => [
                'required',
                'string',
                Rule::in(['en', 'bn']),
            ],
        ]);

        $request->session()->put(
            'locale',
            $validated['locale']
        );

        // Remember the choice for email notifications (Multi-Admin Verification).
        $user = $request->user();
        if ($user !== null) {
            $user->forceFill(['preferred_locale' => $validated['locale']])->save();
        }

        return back();
    }
}
