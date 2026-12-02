<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Twig;

use Stijnhau\PushBundle\Transport\PushTransportInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class PushExtension extends AbstractExtension
{
    public function __construct(
        private readonly PushTransportInterface $transport,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            // The VAPID public key browsers subscribe with; '' when browser notifications aren't configured.
            new TwigFunction('push_public_key', $this->transport->getPublicKey(...)),
            new TwigFunction('push_enabled', $this->transport->isEnabled(...)),
        ];
    }
}
