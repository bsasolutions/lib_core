<?php

declare(strict_types=1);

namespace Bsa\Core\Services;

use Closure;
use FilesystemIterator;
use Illuminate\Http\Request;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

class RegionalSettingsResolver
{
    public const LOCALE_REGEX = '/^(?:[A-Za-z]{2,3}(?:[-_][A-Za-z]{3}){0,3}|[A-Za-z]{4}|[A-Za-z]{5,8})(?:[-_](?:[A-Za-z]{4}|[A-Za-z]{2}|[0-9]{3}|[A-Za-z0-9]{5,8}|[0-9][A-Za-z0-9]{3}|[0-9A-WYZa-wyz](?:[-_][A-Za-z0-9]{2,8})+|x(?:[-_][A-Za-z0-9]{1,8})+))*$/D';

    public const CURRENCY_REGEX = '/^[A-Z]{3}$/D';

    public function withRequestLocale(Request $request, Closure $callback): mixed
    {
        $settings = $request->attributes->get('bsa.regional.settings');
        $language = is_array($settings) ? $this->normalizeLanguage($settings['language'] ?? null) : null;
        if ($language === null) {
            return $callback();
        }

        $previousLocale = app()->getLocale();
        app()->setLocale($this->catalogLocale($language, $settings['locale'] ?? null));

        try {
            return $callback();
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    /** @return list<string> */
    public function supportedLanguages(): array
    {
        $languages = [];
        foreach ($this->catalogLocales() as $catalogLocale) {
            $locale = self::normalizeLocale($catalogLocale);
            if ($locale !== null) {
                $languages[] = $locale;
            }
        }

        $languages = array_values(array_unique($languages));
        sort($languages);

        return $languages;
    }

    public function normalizeLanguage(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $language = self::normalizeLocale($value);
        if ($language === null || strlen($language) > 10) {
            return null;
        }

        return in_array($language, $this->supportedLanguages(), true) ? $language : null;
    }

    public function resolve(Request $request): array
    {
        $defaults = $this->defaults();
        $claims = $this->jwtClaims($request);

        if ($claims !== null) {
            return [
                'language' => $this->normalizeLanguage($claims['language'] ?? null) ?? $defaults['language'],
                'locale' => self::normalizeLocale($claims['locale'] ?? null) ?? $defaults['locale'],
                'currency' => self::normalizeCurrency($claims['currency'] ?? null) ?? $defaults['currency'],
            ];
        }

        return $defaults;
    }

    public function catalogLocale(string $language, mixed $locale = null): string
    {
        $catalogLocales = $this->catalogLocales();
        $language = $this->normalizeLanguage($language)
            ?? $this->normalizeLanguage(config('bsa.regional.language'))
            ?? $this->nativeLanguage();

        $languageSubtag = $this->catalogueLanguage($language);
        $matchingCatalogues = array_values(array_filter(
            $catalogLocales,
            fn (string $catalogue): bool => $this->catalogueLanguage($catalogue) === $languageSubtag
        ));

        if ($matchingCatalogues === []) {
            return $this->fallbackCatalogLocale($catalogLocales);
        }

        $catalogueLanguage = str_replace('-', '_', $language);
        foreach ($matchingCatalogues as $catalogue) {
            if (strcasecmp($catalogue, $catalogueLanguage) === 0) {
                return $catalogue;
            }
        }

        $normalizedLocale = self::normalizeLocale($locale);
        if ($normalizedLocale !== null && $this->catalogueLanguage($normalizedLocale) === $languageSubtag) {
            $catalogueLocale = str_replace('-', '_', $normalizedLocale);
            foreach ($matchingCatalogues as $catalogue) {
                if (strcasecmp($catalogue, $catalogueLocale) === 0) {
                    return $catalogue;
                }
            }
        }

        foreach ($matchingCatalogues as $catalogue) {
            if (strcasecmp($catalogue, $language) === 0) {
                return $catalogue;
            }
        }

        sort($matchingCatalogues);

        return $matchingCatalogues[0];
    }

    public static function normalizeLocale(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = str_replace('_', '-', trim($value));
        if ($value === '' || strlen($value) > 64 || preg_match(self::LOCALE_REGEX, $value) !== 1) {
            return null;
        }

        $parts = explode('-', $value);
        $parts[0] = strtolower($parts[0]);
        $extension = false;
        foreach (array_slice($parts, 1, null, true) as $index => $part) {
            if (strlen($part) === 1) {
                $extension = strtolower($part) === 'x' ? 'private' : true;
                $parts[$index] = strtolower($part);
            } elseif ($extension === 'private' || $extension === true) {
                $parts[$index] = strtolower($part);
            } elseif (strlen($part) === 4 && ctype_alpha($part)) {
                $parts[$index] = ucfirst(strtolower($part));
            } elseif ((strlen($part) === 2 && ctype_alpha($part)) || (strlen($part) === 3 && ctype_digit($part))) {
                $parts[$index] = strtoupper($part);
            } else {
                $parts[$index] = strtolower($part);
            }
        }

        $locale = implode('-', $parts);

        $availableLocales = \ResourceBundle::getLocales('') ?: [];

        return in_array(
            str_replace('-', '_', $locale),
            $availableLocales,
            true
        ) ? $locale : null;

    }

    public static function normalizeCurrency(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $currency = strtoupper(trim($value));

        if (preg_match(self::CURRENCY_REGEX, $currency) !== 1) {
            return null;
        }

        $currencies = \ResourceBundle::create('en', 'ICUDATA-curr');
        $availableCurrencies = $currencies?->get('Currencies');

        return $availableCurrencies instanceof \ResourceBundle
            && $availableCurrencies->get($currency) !== null
            ? $currency
            : null;

    }

    private function defaults(): array
    {
        $configured = (array) config('bsa.regional', []);

        $applicationLocale = self::normalizeLocale(config('app.locale'));
        $fallbackLocale = self::normalizeLocale(config('app.fallback_locale'));

        return [
            'language' => $this->normalizeLanguage($applicationLocale)
                ?? $this->normalizeLanguage($fallbackLocale)
                ?? $this->nativeLanguage(),

            'locale' => self::normalizeLocale($configured['locale'] ?? null)
                ?? $applicationLocale
                ?? 'en-US',

            'currency' => self::normalizeCurrency($configured['currency'] ?? null)
                ?? 'USD',
        ];
    }

    /** @return list<string> */
    private function catalogLocales(): array
    {
        $loader = app('translator')->getLoader();
        $roots = array_unique(array_merge($loader->paths(), array_values($loader->namespaces())));
        $catalogues = [];

        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }

            foreach (new FilesystemIterator($root, FilesystemIterator::SKIP_DOTS) as $entry) {
                if (! $entry->isDir() || self::normalizeLocale($entry->getFilename()) === null) {
                    continue;
                }

                if ($this->containsTranslationFiles($entry->getPathname())) {
                    $catalogues[] = $entry->getFilename();
                }
            }
        }

        $catalogues = array_values(array_unique($catalogues));
        sort($catalogues);

        return $catalogues;
    }

    private function containsTranslationFiles(string $directory): bool
    {
        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        ) as $file) {
            if ($file->isFile() && in_array(strtolower($file->getExtension()), ['php', 'json'], true)) {
                return true;
            }
        }

        return false;
    }

    private function catalogueLanguage(string $catalogue): ?string
    {
        $locale = self::normalizeLocale($catalogue);

        return $locale === null ? null : strtolower(explode('-', $locale, 2)[0]);
    }

    private function nativeLanguage(): string
    {
        $languages = $this->supportedLanguages();

        return in_array('en', $languages, true) ? 'en' : ($languages[0] ?? 'en');
    }

    /** @param list<string> $catalogLocales */
    private function fallbackCatalogLocale(array $catalogLocales): string
    {
        $fallback = (string) config('app.fallback_locale', 'en');
        $normalizedFallback = self::normalizeLocale($fallback);
        if ($normalizedFallback !== null) {
            foreach ($catalogLocales as $catalogue) {
                if (strcasecmp(str_replace('_', '-', $catalogue), $normalizedFallback) === 0) {
                    return $catalogue;
                }
            }
        }

        foreach ($catalogLocales as $catalogue) {
            if (strcasecmp($catalogue, 'en') === 0) {
                return $catalogue;
            }
        }

        return $catalogLocales[0] ?? $fallback;
    }

    private function jwtClaims(Request $request): ?array
    {
        if (! $request->bearerToken()) {
            return null;
        }

        $jwtFacade = 'PHPOpenSourceSaver\\JWTAuth\\Facades\\JWTAuth';
        if (! class_exists($jwtFacade)) {
            return null;
        }

        try {
            $payload = $jwtFacade::parseToken()->getPayload()->toArray();

            return is_array($payload) ? $payload : null;
        } catch (Throwable) {
            return null;
        }
    }
}
