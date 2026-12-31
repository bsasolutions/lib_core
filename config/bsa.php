<?php

$applicationLocale = trim((string) env('APP_LOCALE', ''));
$defaultLocale = $applicationLocale !== '' ? str_replace('_', '-', $applicationLocale) : 'en-US';
$defaultLanguage = strtolower(explode('-', $defaultLocale, 2)[0]);

return [
    'regional' => [
        'language' => env('BSA_LANGUAGE', $defaultLanguage),
        'locale' => env('BSA_REGIONAL_LOCALE', $defaultLocale),
        'currency' => env('BSA_CURRENCY', 'USD'),
    ],
];
