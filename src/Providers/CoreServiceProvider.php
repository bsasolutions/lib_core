<?php

declare(strict_types=1);

namespace Bsa\Core\Providers;

use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/bsa.php', 'bsa');
    }

    public function boot(): void
    {
        // Register translations for the package
        $this->loadTranslationsFrom(__DIR__.'/../../resources/lang', 'lib_core');
        $this->registerLaravelValidationTranslations();

        // Opcional: Allow package translations to be published
        $this->publishes([
            __DIR__.'/../../resources/lang' => resource_path('lang/vendor/lib_core'),
        ], 'lib_core-lang');
    }

    private function registerLaravelValidationTranslations(): void
    {
        $translator = $this->app['translator'];

        foreach (['en', 'pt_BR'] as $locale) {
            $catalogPath = __DIR__.'/../../resources/lang/'.$locale.'/core/validation.php';
            if (! is_file($catalogPath)) {
                continue;
            }

            $catalog = require $catalogPath;
            $missingLines = [];
            foreach ($catalog as $rule => $message) {
                $typedRule = in_array($rule, ['between', 'gt', 'gte', 'lt', 'lte', 'max', 'min', 'size'], true);
                $keys = $typedRule
                    ? array_map(static fn (string $type): string => 'validation.'.$rule.'.'.$type, ['array', 'file', 'numeric', 'string'])
                    : ['validation.'.$rule];

                foreach ($keys as $key) {
                    if (! $translator->hasForLocale($key, $locale)) {
                        $missingLines[$key] = str_replace(':field', ':attribute', $message);
                    }
                }
            }

            if ($missingLines !== []) {
                $translator->addLines($missingLines, $locale);
            }
        }
    }
}
