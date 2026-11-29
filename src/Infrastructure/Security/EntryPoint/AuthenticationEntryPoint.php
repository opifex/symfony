<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\EntryPoint;

use Override;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final readonly class AuthenticationEntryPoint implements AuthenticationEntryPointInterface
{
    #[Override]
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        throw new HttpException(
            statusCode: Response::HTTP_UNAUTHORIZED,
            message: $authException?->getMessage() ?? 'Full authentication is required to access this resource.',
            previous: $authException,
        );
    }
}
