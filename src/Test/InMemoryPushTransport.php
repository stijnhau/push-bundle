<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Test;

use Stijnhau\PushBundle\Model\AbstractPushSubscription;
use Stijnhau\PushBundle\PushMessage;
use Stijnhau\PushBundle\Transport\PushDelivery;
use Stijnhau\PushBundle\Transport\PushTransportInterface;
use Stijnhau\PushBundle\Transport\WebPushTransport;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * For an app's tests: records what would have been pushed instead of calling push services.
 * Swap it in with `static::getContainer()->set(WebPushTransport::class, $transport)`,
 * or install() it.
 */
final class InMemoryPushTransport implements PushTransportInterface
{
    public const string PUBLIC_KEY = 'BPublicKeyForTests';

    /** @var list<array{endpoint: string, message: PushMessage}> */
    public array $sent = [];

    /** @var array<string, PushDelivery> per endpoint; Delivered when absent */
    public array $outcomes = [];

    public function __construct(
        public bool $enabled = true,
    ) {
    }

    public static function install(ContainerInterface $container, bool $enabled = true): self
    {
        $transport = new self($enabled);
        $container->set(WebPushTransport::class, $transport);

        return $transport;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getPublicKey(): string
    {
        return $this->enabled ? self::PUBLIC_KEY : '';
    }

    public function send(AbstractPushSubscription $subscription, PushMessage $message): PushDelivery
    {
        $this->sent[] = ['endpoint' => $subscription->getEndpoint(), 'message' => $message];

        return $this->outcomes[$subscription->getEndpoint()] ?? PushDelivery::Delivered;
    }

    /**
     * @return list<PushMessage>
     */
    public function messagesTo(string $endpoint): array
    {
        return array_values(array_map(
            static fn (array $sent): PushMessage => $sent['message'],
            array_filter($this->sent, static fn (array $sent): bool => $sent['endpoint'] === $endpoint),
        ));
    }
}
