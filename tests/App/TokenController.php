<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Tests\App;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** Hands the test a CSRF token from the browser's own session, as a page of the app would. */
final readonly class TokenController
{
    public function __construct(private CsrfTokenManagerInterface $tokens)
    {
    }

    public function __invoke(): Response
    {
        return new Response($this->tokens->getToken('stijnhau_push')->getValue());
    }
}
