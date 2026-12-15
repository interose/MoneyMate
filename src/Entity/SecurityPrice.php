<?php

namespace App\Entity;

use App\Repository\SecurityPriceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Closing price of a security on one trading day, in its price currency (Security::$priceCurrency).
 */
#[ORM\Entity(repositoryClass: SecurityPriceRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_security_price_day', columns: ['security_id', 'price_date'])]
class SecurityPrice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Security $security = null;

    #[ORM\Column(name: 'price_date', type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $date = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 18, scale: 4)]
    private ?string $close = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSecurity(): ?Security
    {
        return $this->security;
    }

    public function setSecurity(Security $security): static
    {
        $this->security = $security;

        return $this;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getClose(): ?string
    {
        return $this->close;
    }

    public function setClose(string $close): static
    {
        $this->close = $close;

        return $this;
    }
}
