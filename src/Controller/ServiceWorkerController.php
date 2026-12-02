<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Controller;

use Symfony\Component\HttpFoundation\Response;

/**
 * Serves resources/sw.js. A service worker only controls pages under its own path, so it is
 * served from a route at the site root (/sw.js) rather than as a fingerprinted asset.
 */
final readonly class ServiceWorkerController
{
    public function __construct(
        private string $defaultTitle,
    ) {
    }

    public function __invoke(): Response
    {
        $script = str_replace(
            '__DEFAULT_TITLE__',
            json_encode($this->defaultTitle, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG),
            (string) file_get_contents(__DIR__.'/../../resources/sw.js'),
        );

        $response = new Response($script, Response::HTTP_OK, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Service-Worker-Allowed' => '/',
        ]);
        // Browsers check for a new version themselves (bypassing the HTTP cache); keep proxies out of it.
        $response->setPublic();
        $response->setMaxAge(0);

        return $response;
    }
}
