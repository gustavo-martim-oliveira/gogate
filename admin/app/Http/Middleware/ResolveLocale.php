<?php

namespace App\Http\Middleware;

use App\Support\LocaleResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveLocale
{
    public function __construct(private LocaleResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolver->resolve($request);
        app()->setLocale($locale);
        $request->attributes->set('gogate_locale', $locale);
        view()->share('currentLocale', $locale);
        view()->share('availableLocales', [
            'pt_BR' => ['name' => 'Português (Brasil)', 'short_name' => 'Português'],
            'en' => ['name' => 'English', 'short_name' => 'English'],
            'ru' => ['name' => 'Русский', 'short_name' => 'Русский'],
        ]);

        return $next($request);
    }
}
