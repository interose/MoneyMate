<?php

namespace App\Entity;

use App\Config\SecurityType;
use App\Repository\SecurityRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A security held in a depot, identified by its ISIN.
 */
#[ORM\Entity(repositoryClass: SecurityRepository::class)]
#[ORM\Table(name: 'security')]
#[ORM\UniqueConstraint(name: 'uniq_security_isin', columns: ['isin'])]
class Security
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 12)]
    private ?string $isin = null;

    #[ORM\Column(length: 12, nullable: true)]
    private ?string $wkn = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column(length: 8, enumType: SecurityType::class)]
    private SecurityType $type = SecurityType::STOCK;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIsin(): ?string
    {
        return $this->isin;
    }

    public function setIsin(string $isin): static
    {
        $this->isin = $isin;

        return $this;
    }

    public function getWkn(): ?string
    {
        return $this->wkn;
    }

    public function setWkn(?string $wkn): static
    {
        $this->wkn = $wkn;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getType(): SecurityType
    {
        return $this->type;
    }

    public function setType(SecurityType $type): static
    {
        $this->type = $type;

        return $this;
    }
}
