<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Transport;

enum PushDelivery
{
    case Delivered;
    /** The push service no longer knows this subscription (404/410): the browser unsubscribed. */
    case Expired;
    /** Anything else (network error, push service down, ...): worth trying again next time. */
    case Failed;
}
