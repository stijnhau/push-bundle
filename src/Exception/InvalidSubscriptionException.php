<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Exception;

/**
 * A browser subscription the bundle won't store: a missing or oversized field, or an
 * endpoint that isn't an https URL of a known push service.
 */
final class InvalidSubscriptionException extends \InvalidArgumentException
{
}
