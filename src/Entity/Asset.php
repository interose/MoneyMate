<?php

namespace App\Entity;

use App\Config\AssetType;
use App\Repository\AssetRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * An asset held in a depot, identified by its ISIN.
 */
#[ORM\Entity(repositoryClass: AssetRepository::class)]
#[ORM\Table(name: 'asset')]
#[ORM\UniqueConstraint(name: 'uniq_asset_isin', columns: ['isin'])]
class Asset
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

    #[ORM\Column(length: 8, enumType: AssetType::class)]
    private AssetType $type = AssetType::STOCK;

    /** Symbol at the price provider (e.g. "NVD.DE"), found by ISIN */
    #[ORM\Column(length: 24, nullable: true)]
    private ?string $ticker = null;

    #[ORM\Column(length: 3, nullable: true)]
    private ?string $priceCurrency = null;

    /** Last lookup of the ticker, also when none was found (to not ask again every day) */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $tickerCheckedAt = null;

    /** Country of the company (ISO 3166-1 alpha-2), only looked up for stocks */
    #[ORM\Column(length: 2, nullable: true)]
    private ?string $country = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $sector = null;

    /** Running costs of an ETF or fund in percent per year, entered by hand */
    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, nullable: true)]
    private ?string $ter = null;

    /** Last lookup of country and sector, also when there was none */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $profileCheckedAt = null;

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

    public function getTer(): ?string
    {
        return $this->ter;
    }

    public function setTer(?string $ter): static
    {
        $this->ter = $ter;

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

    public function getType(): AssetType
    {
        return $this->type;
    }

    public function setType(AssetType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getTicker(): ?string
    {
        return $this->ticker;
    }

    public function setTicker(?string $ticker): static
    {
        $this->ticker = $ticker;

        return $this;
    }

    public function getPriceCurrency(): ?string
    {
        return $this->priceCurrency;
    }

    public function setPriceCurrency(?string $priceCurrency): static
    {
        $this->priceCurrency = $priceCurrency;

        return $this;
    }

    public function getTickerCheckedAt(): ?\DateTimeImmutable
    {
        return $this->tickerCheckedAt;
    }

    public function setTickerCheckedAt(?\DateTimeImmutable $tickerCheckedAt): static
    {
        $this->tickerCheckedAt = $tickerCheckedAt;

        return $this;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): static
    {
        $this->country = $country;

        return $this;
    }

    public function getSector(): ?string
    {
        return $this->sector;
    }

    public function setSector(?string $sector): static
    {
        $this->sector = $sector;

        return $this;
    }

    public function getProfileCheckedAt(): ?\DateTimeImmutable
    {
        return $this->profileCheckedAt;
    }

    public function setProfileCheckedAt(?\DateTimeImmutable $profileCheckedAt): static
    {
        $this->profileCheckedAt = $profileCheckedAt;

        return $this;
    }
}
