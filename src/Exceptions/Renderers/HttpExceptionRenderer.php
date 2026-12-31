<?php

namespace Bsa\Core\Exceptions\Renderers;

use Bsa\Core\Traits\ApiResponseTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class HttpExceptionRenderer
{
    use ApiResponseTrait;

    public function render(HttpExceptionInterface $e, $request)
    {
        $status = $e->getStatusCode();
        $message = $this->message($e);

        return $this->errorResponse($message, $status);
    }

    public function message(HttpExceptionInterface $e): string
    {
        $message = $e->getMessage();
        $defaultMessage = Response::$statusTexts[$e->getStatusCode()] ?? null;

        if ($message === '' || $message === $defaultMessage || $message === 'This action is unauthorized.') {
            return $this->defaultMessage($e->getStatusCode());
        }

        return $message;
    }

    private function defaultMessage(int $status): string
    {
        return match ($status) {
            401 => 'core.base.unauthenticated',
            403 => 'core.base.forbidden',
            404 => 'core.base.not_found',
            405 => 'core.base.method_not_allowed',
            409 => 'core.base.conflict',
            419 => 'core.base.session_expired',
            422 => 'core.base.unprocessable_content',
            429 => 'core.base.too_many_requests',
            503 => 'core.base.service_unavailable',
            500 => 'core.base.unexpected_error',
            default => 'core.base.http_error',
        };
    }
}
