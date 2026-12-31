<?php

namespace Bsa\Core\Exceptions\Renderers;

use Bsa\Core\Services\RegionalSettingsResolver;
use Bsa\Core\Traits\ApiResponseTrait;
use Illuminate\Validation\ValidationException;

class ValidationExceptionRenderer
{
    use ApiResponseTrait;

    public function render(ValidationException $e, $request)
    {
        return app(RegionalSettingsResolver::class)->withRequestLocale($request, function () use ($e) {
            $errors = $e->errors();
            $firstField = array_key_first($errors);
            $firstMessage = $errors[$firstField][0] ?? '';

            return $this->errorResponse(
                $firstMessage,
                $e->status,
                ['exception' => class_basename($e)],
                $errors
            );
        });
    }
}
