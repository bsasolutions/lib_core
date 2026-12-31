<?php

namespace Bsa\Core\Exceptions\Renderers;

use Bsa\Core\Services\RegionalSettingsResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Throwable;

class FilesystemExceptionRenderer
{
    public function render(Throwable $e, Request $request)
    {
        if (
            str_contains($e->getMessage(), 'Failed to open stream') ||
            str_contains($e->getMessage(), 'Permission denied') ||
            str_contains($e->getMessage(), 'could not be opened in append mode') ||
            str_contains($e->getMessage(), 'must be present and writable')
        ) {
            $path = null;

            // if (preg_match('/"([^"]+\.log)"/', $e->getMessage(), $m)) {
            if (preg_match('/"([^"]+)"/', $e->getMessage(), $m)) {
                $path = $m[1];
            }

            return app(RegionalSettingsResolver::class)->withRequestLocale($request, function () use ($path) {
                $key = 'core/base.filesystem_permission_error';
                $message = Lang::has($key) ? __($key) : __('lib_core::'.$key);

                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'data' => null,
                    'meta' => ['path' => $path],
                    'errors' => [],
                ], 500);
            });
        }

        return null;
    }
}
