<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Command;

use Minishlink\WebPush\VAPID;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'stijnhau:push:generate-vapid-keys', description: 'Generates a VAPID key pair for browser (Web Push) notifications')]
final class GenerateVapidKeysCommand
{
    public function __invoke(SymfonyStyle $io): int
    {
        $keys = VAPID::createVapidKeys();

        $io->writeln([
            'VAPID_PUBLIC_KEY='.$keys['publicKey'],
            'VAPID_PRIVATE_KEY='.$keys['privateKey'],
        ]);
        $io->note([
            'Put these in .env.local (or "bin/console secrets:set VAPID_PRIVATE_KEY"), and set VAPID_SUBJECT to a mailto: or https: URL.',
            'Generate them once: changing the keys invalidates every existing browser subscription.',
        ]);

        return 0;
    }
}
