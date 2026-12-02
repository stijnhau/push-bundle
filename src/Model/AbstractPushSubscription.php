<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * One browser that agreed to receive Web Push notifications for a user. A
 * user can have several (phone, laptop, ...); the endpoint is unique to a
 * browser install, so subscribing the same browser again (with new keys, or
 * as another user on a shared computer) renews the row instead of adding one.
 *
 * The app maps a concrete subclass (any class and table name, extra columns).
 */
#[ORM\MappedSuperclass]
abstract class AbstractPushSubscription
{
    /** Long enough for every browser vendor's push service, short enough for a unique index on MySQL/MariaDB utf8mb4. */
    public const int ENDPOINT_MAX_LENGTH = 512;
    public const int KEY_MAX_LENGTH = 255;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\ManyToOne(targetEntity: PushRecipientInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected PushRecipientInterface $user;

    /** The push service URL to POST to; issued by the browser vendor. */
    #[ORM\Column(length: self::ENDPOINT_MAX_LENGTH, unique: true)]
    protected string $endpoint;

    /** The browser's P-256 public key (base64url, PushSubscription.keys.p256dh), used to encrypt payloads for it. */
    #[ORM\Column(length: self::KEY_MAX_LENGTH)]
    protected string $p256dhKey;

    /** The browser's auth secret (base64url, PushSubscription.keys.auth). */
    #[ORM\Column(length: self::KEY_MAX_LENGTH)]
    protected string $authToken;

    #[ORM\Column]
    protected \DateTimeImmutable $createdAt;

    public function __construct(PushRecipientInterface $user, string $endpoint, string $p256dhKey, string $authToken, \DateTimeImmutable $createdAt)
    {
        $this->user = $user;
        $this->endpoint = $endpoint;
        $this->p256dhKey = $p256dhKey;
        $this->authToken = $authToken;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): PushRecipientInterface
    {
        return $this->user;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    public function getP256dhKey(): string
    {
        return $this->p256dhKey;
    }

    public function getAuthToken(): string
    {
        return $this->authToken;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * The same browser subscribed again: possibly as another user (shared computer) or with new keys.
     * Updated in place: deleting and re-inserting would trip the endpoint's unique index within one flush
     * (Doctrine runs inserts before deletes).
     */
    public function renew(PushRecipientInterface $user, string $p256dhKey, string $authToken): void
    {
        $this->user = $user;
        $this->p256dhKey = $p256dhKey;
        $this->authToken = $authToken;
    }
}
