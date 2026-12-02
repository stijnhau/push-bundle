<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\PushBundle\Model\PushRecipientInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements PushRecipientInterface, UserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(#[ORM\Column(unique: true)] public string $name)
    {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function getUserIdentifier(): string
    {
        return $this->name;
    }
}
