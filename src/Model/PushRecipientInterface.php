<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Model;

/**
 * What the bundle needs from the app's user entity: just an identity. The
 * mapped superclass points at this interface; the bundle resolves it to
 * the configured `stijnhau_push.user_class`.
 */
interface PushRecipientInterface
{
    public function getId(): ?int;
}
