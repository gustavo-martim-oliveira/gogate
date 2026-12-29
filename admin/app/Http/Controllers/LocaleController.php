<?php

namespace App\Http\Controllers;

use App\Support\LocaleResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function update(Request $request, LocaleResolver $resolver): RedirectResponse
    {
        $locale = $resolver->normalize((string) $request->input('locale'));
        if ($locale === null) {
            return back()->with('error', __('notifications.invalid_locale'));
        }

        $request->session()->put('gogate_locale', $locale);
        app()->setLocale($locale);

        if ($request->user()) {
            $resolver->persistForUser($request->user(), $locale);
        }

        return back()->with('success', __('notifications.locale_changed'));
    }
}
