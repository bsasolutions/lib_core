<?php

declare(strict_types=1);

namespace Bsa\Core\Http\Middleware;

use Bsa\Core\Services\RegionalSettingsResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ApplyRegionalSettings
{
    public function __construct(private readonly RegionalSettingsResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $previousLocale = app()->getLocale();
        $settings = $this->resolver->resolve($request);
        $request->attributes->set('bsa.regional.settings', $settings);
        app()->setLocale($this->resolver->catalogLocale($settings['language']));

        try {
            return $next($request);
        } catch (ValidationException $exception) {
            $this->resolver->withRequestLocale($request, fn () => $exception->errors());

            throw $exception;
        } finally {
            app()->setLocale($previousLocale);
        }
    }
}
