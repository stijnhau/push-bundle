<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Controller;

use Stijnhau\PushBundle\Exception\InvalidSubscriptionException;
use Stijnhau\PushBundle\Model\PushRecipientInterface;
use Stijnhau\PushBundle\Service\PushSubscriptions;
use Stijnhau\PushBundle\Transport\PushTransportInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Where the client module (assets/push.js) saves this browser's subscription:
 * POST the PushSubscription.toJSON() body to subscribe, DELETE {"endpoint": ...}
 * to unsubscribe. Both need the logged-in user and a CSRF token in a header.
 */
final readonly class PushSubscriptionController
{
    public function __construct(
        private PushSubscriptions $subscriptions,
        private PushTransportInterface $transport,
        private Security $security,
        private CsrfTokenManagerInterface $csrfTokens,
        private string $csrfTokenId,
        private string $csrfHeader,
    ) {
    }

    public function subscribe(Request $request): Response
    {
        $user = $this->guard($request);
        if (!$this->transport->isEnabled()) {
            throw new NotFoundHttpException('Browser notifications are not configured.');
        }

        $data = $this->payload($request);
        $keys = \is_array($data['keys'] ?? null) ? $data['keys'] : [];

        try {
            $this->subscriptions->subscribe($user, $this->string($data, 'endpoint'), $this->string($keys, 'p256dh'), $this->string($keys, 'auth'));
        } catch (InvalidSubscriptionException $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function unsubscribe(Request $request): Response
    {
        $user = $this->guard($request);
        $endpoint = $this->string($this->payload($request), 'endpoint');
        if ('' === $endpoint) {
            throw new BadRequestHttpException('Missing endpoint.');
        }

        $this->subscriptions->unsubscribe($user, $endpoint);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function guard(Request $request): PushRecipientInterface
    {
        $user = $this->security->getUser();
        if (!$user instanceof PushRecipientInterface) {
            throw new AccessDeniedException('Log in to manage browser notifications.');
        }
        if (!$this->csrfTokens->isTokenValid(new CsrfToken($this->csrfTokenId, (string) $request->headers->get($this->csrfHeader)))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }

        return $user;
    }

    /**
     * @return array<mixed>
     */
    private function payload(Request $request): array
    {
        try {
            return $request->toArray();
        } catch (\Throwable $e) {
            throw new BadRequestHttpException('Expected a JSON object.', $e);
        }
    }

    /**
     * @param array<mixed> $data
     */
    private function string(array $data, string $key): string
    {
        return \is_string($data[$key] ?? null) ? $data[$key] : '';
    }
}
