<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\PushBundle\Model\AbstractPushSubscription;

#[ORM\Entity]
#[ORM\Table(name: 'push_subscription')]
class PushSubscription extends AbstractPushSubscription
{
}
