<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Stijnhau\PushBundle\Exception\InvalidSubscriptionException;
use Stijnhau\PushBundle\Model\AbstractPushSubscription;
use Stijnhau\PushBundle\Model\PushRecipientInterface;

/**
 * Remembers which browsers a user wants notifications in.
 */
final readonly class PushSubscriptions
{
    /**
     * @param class-string<AbstractPushSubscription> $subscriptionClass
     * @param ?string                                $allowedEndpoints a regex every endpoint must match; null: any https URL
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private string $subscriptionClass,
        private ?string $allowedEndpoints,
    ) {
    }

    /**
     * Stores the browser's subscription (PushSubscription.toJSON(): endpoint, keys.p256dh, keys.auth)
     * for this user. One browser, one subscription: if someone else subscribed it before, it's now this user's.
     *
     * @throws InvalidSubscriptionException
     */
    public function subscribe(PushRecipientInterface $user, string $endpoint, string $p256dhKey, string $authToken): AbstractPushSubscription
    {
        $this->validate($endpoint, $p256dhKey, $authToken);

        $subscription = $this->findByEndpoint($endpoint);
        if (null === $subscription) {
            $subscription = new ($this->subscriptionClass)($user, $endpoint, $p256dhKey, $authToken, $this->clock->now());
            $this->entityManager->persist($subscription);
        } else {
            $subscription->renew($user, $p256dhKey, $authToken);
        }

        $this->entityManager->flush();

        return $subscription;
    }

    /**
     * Only the user's own subscription is removed; someone else's endpoint is left alone.
     *
     * @return bool whether one was removed
     */
    public function unsubscribe(PushRecipientInterface $user, string $endpoint): bool
    {
        $subscription = $this->findByEndpoint($endpoint);
        if (null === $subscription || $subscription->getUser() !== $user) {
            return false;
        }

        $this->entityManager->remove($subscription);
        $this->entityManager->flush();

        return true;
    }

    /**
     * Every browser of this user, e.g. when deleting the account (the foreign key cascades too).
     *
     * @return int how many were removed
     */
    public function forget(PushRecipientInterface $user): int
    {
        return (int) $this->entityManager->createQuery(\sprintf('DELETE FROM %s s WHERE s.user = :user', $this->subscriptionClass))
            ->setParameter('user', $user)
            ->execute();
    }

    /**
     * @return list<AbstractPushSubscription>
     */
    public function forUser(PushRecipientInterface $user): array
    {
        /** @var list<AbstractPushSubscription> */
        return $this->entityManager->getRepository($this->subscriptionClass)->findBy(['user' => $user], ['id' => 'ASC']);
    }

    public function findByEndpoint(string $endpoint): ?AbstractPushSubscription
    {
        return $this->entityManager->getRepository($this->subscriptionClass)->findOneBy(['endpoint' => $endpoint]);
    }

    /**
     * Every user with at least one subscribed browser.
     *
     * @return list<int>
     */
    public function subscribedUserIds(): array
    {
        return array_map('intval', $this->entityManager->createQueryBuilder()
            ->select('DISTINCT IDENTITY(s.user) AS id')
            ->from($this->subscriptionClass, 's')
            ->orderBy('id', 'ASC')
            ->getQuery()
            ->getSingleColumnResult());
    }

    private function validate(string $endpoint, string $p256dhKey, string $authToken): void
    {
        if ('' === $endpoint || '' === $p256dhKey || '' === $authToken) {
            throw new InvalidSubscriptionException('A push subscription needs an endpoint and both keys.');
        }
        if (\strlen($endpoint) > AbstractPushSubscription::ENDPOINT_MAX_LENGTH
            || \strlen($p256dhKey) > AbstractPushSubscription::KEY_MAX_LENGTH
            || \strlen($authToken) > AbstractPushSubscription::KEY_MAX_LENGTH) {
            throw new InvalidSubscriptionException('The push subscription is too long.');
        }
        // The push is a POST to this URL, so it must be the browser's push service and nothing else.
        if (!str_starts_with($endpoint, 'https://') || false === filter_var($endpoint, \FILTER_VALIDATE_URL)) {
            throw new InvalidSubscriptionException('The push endpoint must be an https URL.');
        }
        if (null !== $this->allowedEndpoints && 1 !== preg_match($this->allowedEndpoints, $endpoint)) {
            throw new InvalidSubscriptionException('The push endpoint is not a known browser push service.');
        }
    }
}
