<?php

namespace App\Console\Commands;

use App\Support\LocaleResolver;
use Illuminate\Console\Command;

class TranslationAudit extends Command
{
    protected $signature = 'gogate:translation-audit';

    protected $description = 'Audit user-facing translation keys across the GoGate Admin';

    public function handle(): int
    {
        $missing = [];
        $directories = [
            app_path(),
            resource_path('views'),
            resource_path('js'),
        ];

        foreach ($directories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $file) {
                if (! is_file($file->getPathname())) {
                    continue;
                }
                if (! in_array($file->getExtension(), ['php', 'js'], true) && ! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $content = (string) file_get_contents($file->getPathname());
                preg_match_all("/(?:__|@lang)\\(['\\\"]([a-zA-Z0-9_.-]+)['\\\"]/", $content, $matches);
                foreach (array_unique($matches[1] ?? []) as $key) {
                    foreach (LocaleResolver::SUPPORTED as $locale) {
                        if (! $this->keyExists($locale, $key)) {
                            $relative = str_replace(base_path().'/', '', $file->getPathname());
                            $missing[$locale][] = $key.' ('.$relative.')';
                        }
                    }
                }
            }
        }

        foreach (LocaleResolver::SUPPORTED as $locale) {
            $keys = $missing[$locale] ?? [];
            if ($keys === []) {
                $this->info("{$locale}: no missing referenced translation keys.");
            } else {
                $this->warn("{$locale}: ".count(array_unique($keys)).' missing key references.');
                foreach (array_unique($keys) as $key) {
                    $this->line("  {$key}");
                }
            }
        }

        return $missing === [] ? self::SUCCESS : self::FAILURE;
    }

    private function keyExists(string $locale, string $key): bool
    {
        if (! str_contains($key, '.')) {
            return __($key, [], $locale) !== $key;
        }

        [$domain, $nested] = explode('.', $key, 2);
        $translations = trans($domain, [], $locale);
        if (! is_array($translations)) {
            return false;
        }

        $value = $translations;
        foreach (explode('.', $nested) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return false;
            }
            $value = $value[$segment];
        }

        return is_string($value) && $value !== '';
    }
}
