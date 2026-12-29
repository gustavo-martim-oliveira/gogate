<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

class LocaleResolver
{
    public const SUPPORTED = ['pt_BR', 'en', 'ru'];

    public function resolve(Request $request): string
    {
        $user = $request->user();
        if ($user instanceof User && is_string($user->preferred_locale) && $this->isSupported($user->preferred_locale)) {
            return $user->preferred_locale;
        }

        $sessionLocale = $request->session()->get('gogate_locale');
        if (is_string($sessionLocale) && $this->isSupported($sessionLocale)) {
            return $sessionLocale;
        }

        $global = $this->globalLocale();
        if ($this->isSupported($global)) {
            return $global;
        }

        return 'pt_BR';
    }

    public function normalize(?string $locale): ?string
    {
        $locale = trim((string) $locale);

        return match (strtolower(str_replace('-', '_', $locale))) {
            'pt', 'pt_br', 'pt_br', 'pt-br' => 'pt_BR',
            'ru', 'ru_ru', 'ru-ru' => 'ru',
            'en', 'en_us', 'en-gb', 'en_us', 'en-gb' => 'en',
            default => null,
        };
    }

    public function isSupported(string $locale): bool
    {
        return in_array($locale, self::SUPPORTED, true);
    }

    public function globalLocale(): string
    {
        $statePath = storage_path('app/gogate/installation.json');
        if (is_file($statePath)) {
            $state = json_decode((string) file_get_contents($statePath), true);
            if (is_array($state) && is_string($state['locale'] ?? null)) {
                $normalized = $this->normalize($state['locale']);
                if ($normalized !== null) {
                    return $normalized;
                }
            }
        }

        $configured = $this->normalize(config('gogate.locale'));

        return $configured ?? 'pt_BR';
    }

    public function persistForUser(User $user, string $locale): void
    {
        $normalized = $this->normalize($locale);
        if ($normalized !== null) {
            $user->forceFill(['preferred_locale' => $normalized])->save();
        }
    }
}
