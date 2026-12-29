<?php

namespace Tests\Feature;

use App\Livewire\Install\Installer;
use App\Models\User;
use App\Services\InstallationManager;
use App\Support\LocaleResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\TestCase;

class InternationalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_three_supported_locales_have_required_translation_files(): void
    {
        $locales = LocaleResolver::SUPPORTED;
        $domains = ['common', 'navigation', 'authentication', 'installer', 'dashboard', 'notifications', 'validation', 'errors'];

        foreach ($locales as $locale) {
            $this->assertTrue(is_dir(lang_path($locale)), "Missing locale directory: {$locale}");
            foreach ($domains as $domain) {
                $path = lang_path($locale.'/'.$domain.'.php');
                $this->assertFileExists($path, "Missing {$locale}/{$domain}.php");
                $translations = require $path;
                $this->assertIsArray($translations);
                $this->assertNotEmpty($translations);
            }
        }
    }

    public function test_locale_normalization_and_utf8_cyrillic_are_valid(): void
    {
        $resolver = app(LocaleResolver::class);
        $this->assertSame('pt_BR', $resolver->normalize('pt-BR'));
        $this->assertSame('en', $resolver->normalize('en-US'));
        $this->assertSame('ru', $resolver->normalize('ru-RU'));

        $ru = require lang_path('ru/authentication.php');
        $this->assertTrue(mb_check_encoding(implode('', array_values($ru)), 'UTF-8'));
        $this->assertMatchesRegularExpression('/\p{Cyrillic}/u', $ru['title']);
    }

    public function test_language_route_updates_session_and_authenticated_user_preference(): void
    {
        $user = User::factory()->create(['is_admin' => true]);

        $this->actingAs($user)
            ->post(route('locale.update'), ['locale' => 'ru'])
            ->assertRedirect();

        $this->assertSame('ru', session('gogate_locale'));
        $this->assertSame('ru', $user->fresh()->preferred_locale);
    }

    public function test_translation_audit_command_runs(): void
    {
        $this->assertIsInt(Artisan::call('gogate:translation-audit'));
        $this->assertNotEmpty(Artisan::output());
    }

    public function test_installer_starts_with_language_selection_and_persists_it(): void
    {
        $manager = app(InstallationManager::class);
        $manager->resetInstallation();

        foreach (['pt_BR', 'en', 'ru'] as $locale) {
            Livewire::test(Installer::class)
                ->set('locale', $locale)
                ->call('selectLocale')
                ->assertSet('locale', $locale);

            $this->assertSame($locale, $manager->readLocale());
        }

        Livewire::test(Installer::class)
            ->assertSet('step', 1)
            ->assertSee(__('installer.welcome_title'));
    }

    public function test_invalid_language_falls_back_to_default(): void
    {
        $resolver = app(LocaleResolver::class);
        $this->assertNull($resolver->normalize('de-DE'));
        $this->assertContains(config('app.locale'), LocaleResolver::SUPPORTED);
    }
}
