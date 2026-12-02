<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Stijnhau\PushBundle\Messenger\SendPush;
use Stijnhau\PushBundle\Model\PushRecipientInterface;
use Stijnhau\PushBundle\PushMessage;
use Stijnhau\PushBundle\Transport\PushDelivery;
use Stijnhau\PushBundle\Transport\PushTransportInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Sends a notification to every browser a user subscribed, and forgets the browsers the push
 * service says are gone. Whether the user wants this notification is the app's call: check
 * that before calling.
 *
 * Best-effort throughout: a push service that's slow, down or refuses a stale subscription
 * never turns the action that caused the notification into a failure.
 */
final readonly class PushSender
{
    public function __construct(
        private PushTransportInterface $transport,
        private PushSubscriptions $subscriptions,
        private EntityManagerInterface $entityManager,
        /** Set when `stijnhau_push.messenger_transport` is: queue() then goes through it. */
        private ?MessageBusInterface $bus = null,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->transport->isEnabled();
    }

    /**
     * What a request should call: hands the sending to a worker when Messenger is configured
     * for it, else sends right away.
     */
    public function queue(PushRecipientInterface $user, PushMessage $message): void
    {
        if (!$this->transport->isEnabled()) {
            return;
        }
        if (null === $this->bus || null === $user->getId()) {
            $this->send($user, $message);

            return;
        }

        try {
            $this->bus->dispatch(new SendPush($user->getId(), $message));
        } catch (\Throwable $e) {
            $this->logger->warning('Queueing a push for user {id} failed: {error}', ['id' => $user->getId(), 'error' => $e->getMessage()]);
        }
    }

    /**
     * Sends now, to every browser of the user.
     *
     * @return int how many browsers it was delivered to
     */
    public function send(PushRecipientInterface $user, PushMessage $message): int
    {
        if (!$this->transport->isEnabled()) {
            return 0;
        }

        $delivered = 0;
        $expired = false;
        foreach ($this->subscriptions->forUser($user) as $subscription) {
            $delivery = $this->transport->send($subscription, $message);
            if (PushDelivery::Delivered === $delivery) {
                ++$delivered;
            } elseif (PushDelivery::Expired === $delivery) {
                $this->entityManager->remove($subscription);
                $expired = true;
            }
        }

        if ($expired) {
            $this->entityManager->flush();
        }

        return $delivered;
    }
}
