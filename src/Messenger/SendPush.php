<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Messenger;

use Stijnhau\PushBundle\PushMessage;

/**
 * Queued by PushSender::queue() when `stijnhau_push.messenger_transport` is set, so the Web Push
 * round-trips (payload encryption plus one HTTPS call per browser) run on a worker instead of
 * holding up the request. Carries the user's id, not the entity: it's serialized onto the transport.
 */
final readonly class SendPush
{
    public function __construct(
        public int $userId,
        public PushMessage $message,
    ) {
    }
}
