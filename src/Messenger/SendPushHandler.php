<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Messenger;

use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\PushBundle\Model\PushRecipientInterface;
use Stijnhau\PushBundle\Service\PushSender;

final readonly class SendPushHandler
{
    /**
     * @param class-string<PushRecipientInterface> $userClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PushSender $sender,
        private string $userClass,
    ) {
    }

    public function __invoke(SendPush $push): void
    {
        // The account may have been deleted while the message sat in the queue.
        $user = $this->entityManager->find($this->userClass, $push->userId);
        if ($user instanceof PushRecipientInterface) {
            $this->sender->send($user, $push->message);
        }
    }
}
