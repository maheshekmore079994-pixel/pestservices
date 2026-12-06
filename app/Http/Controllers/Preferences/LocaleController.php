<?php

namespace App\Http\Controllers\Preferences;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(config('naturepest.locales')))],
        ]);

        $request->user()->update(['locale' => $validated['locale']]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Language preference saved.',
        ]);

        return back();
    }
}
