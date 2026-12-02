<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Transport;

use GuzzleHttp\Psr7\HttpFactory;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Stijnhau\PushBundle\Model\AbstractPushSubscription;
use Stijnhau\PushBundle\PushMessage;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Web Push (RFC 8030) with VAPID, via minishlink/web-push. Off (isEnabled() false) while
 * any of the three VAPID settings is empty, so an app without keys simply has no push.
 *
 * Endpoints come from browsers, i.e. from users: requests go through
 * NoPrivateNetworkHttpClient, which refuses private, loopback and link-local
 * addresses (checked on the resolved IP, on every redirect hop).
 */
final class WebPushTransport implements PushTransportInterface
{
    private ?WebPush $webPush = null;

    public function __construct(
        private readonly string $publicKey,
        #[\SensitiveParameter]
        private readonly string $privateKey,
        private readonly string $subject,
        /** How long a push service keeps an undelivered message for an offline browser, in seconds. */
        private readonly int $ttl = 86400,
        private readonly bool $blockPrivateNetworks = true,
        private readonly ?HttpClientInterface $httpClient = null,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function isEnabled(): bool
    {
        return '' !== $this->publicKey && '' !== $this->privateKey && '' !== $this->subject;
    }

    public function getPublicKey(): string
    {
        return $this->isEnabled() ? $this->publicKey : '';
    }

    public function send(AbstractPushSubscription $subscription, PushMessage $message): PushDelivery
    {
        if (!$this->isEnabled()) {
            return PushDelivery::Failed;
        }

        try {
            $report = $this->webPush()->sendOneNotification(
                new Subscription($subscription->getEndpoint(), $subscription->getP256dhKey(), $subscription->getAuthToken()),
                json_encode($message, \JSON_THROW_ON_ERROR),
                // A topic (max 32 chars) lets the push service replace a still-undelivered message with the same tag.
                ['TTL' => $this->ttl, 'topic' => null !== $message->tag ? md5($message->tag) : null],
            );
        } catch (\Throwable $e) {
            $this->logger->warning('Web Push to subscription {id} failed: {error}', ['id' => $subscription->getId(), 'error' => $e->getMessage()]);

            return PushDelivery::Failed;
        }

        if ($report->isSuccess()) {
            return PushDelivery::Delivered;
        }
        if ($report->isSubscriptionExpired()) {
            return PushDelivery::Expired;
        }

        $this->logger->warning('Web Push to subscription {id} failed: {reason}', ['id' => $subscription->getId(), 'reason' => $report->getReason()]);

        return PushDelivery::Failed;
    }

    private function webPush(): WebPush
    {
        if (null !== $this->webPush) {
            return $this->webPush;
        }

        $client = $this->httpClient ?? HttpClient::create();
        if ($this->blockPrivateNetworks) {
            $client = new NoPrivateNetworkHttpClient($client);
        }
        $factory = new HttpFactory();

        return $this->webPush = new WebPush(
            auth: ['VAPID' => ['subject' => $this->subject, 'publicKey' => $this->publicKey, 'privateKey' => $this->privateKey]],
            client: new Psr18Client($client, $factory, $factory),
            requestFactory: $factory,
            streamFactory: $factory,
            logger: $this->logger,
        );
    }
}
