<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Transport;

use Stijnhau\PushBundle\Model\AbstractPushSubscription;
use Stijnhau\PushBundle\PushMessage;

/**
 * Hands one encrypted message to a browser's push service.
 */
interface PushTransportInterface
{
    /** Whether VAPID keys are configured; without them browsers can't subscribe and nothing is sent. */
    public function isEnabled(): bool;

    /** The VAPID public key (base64url) browsers subscribe with, or '' when disabled. */
    public function getPublicKey(): string;

    public function send(AbstractPushSubscription $subscription, PushMessage $message): PushDelivery;
}
