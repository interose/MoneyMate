<?php

namespace App\Entity;

use App\Config\SecurityTransactionType;
use App\Repository\SecurityTransactionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A buy, sell or dividend of a depot position, recognized in a booking of the clearing account.
 * The amount is what left or reached the Girokonto (fees and taxes included), always positive in cents;
 * the type says the direction. Quantity is only known when the booking text names it.
 *
 * Without a booking it was entered by hand. A recognized one that turned out wrong is
 * marked ignored instead of deleted, so the recognition does not pick the booking up again.
 */
#[ORM\Entity(repositoryClass: SecurityTransactionRepository::class)]
#[ORM\Index(name: 'idx_security_transaction_date', columns: ['transaction_date'])]
class SecurityTransaction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?SubAccount $depot = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Security $security = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(unique: true, onDelete: 'CASCADE')]
    private ?Transaction $transaction = null;

    #[ORM\Column(length: 8, enumType: SecurityTransactionType::class)]
    private ?SecurityTransactionType $type = null;

    #[ORM\Column(name: 'transaction_date', type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $date = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 18, scale: 6, nullable: true)]
    private ?string $quantity = null;

    #[ORM\Column]
    private ?int $amount = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $ignored = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDepot(): ?SubAccount
    {
        return $this->depot;
    }

    public function setDepot(SubAccount $depot): static
    {
        $this->depot = $depot;

        return $this;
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

    public function getTransaction(): ?Transaction
    {
        return $this->transaction;
    }

    public function setTransaction(?Transaction $transaction): static
    {
        $this->transaction = $transaction;

        return $this;
    }

    public function getType(): ?SecurityTransactionType
    {
        return $this->type;
    }

    public function setType(SecurityTransactionType $type): static
    {
        $this->type = $type;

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

    public function getQuantity(): ?string
    {
        return $this->quantity;
    }

    public function setQuantity(?string $quantity): static
    {
        $this->quantity = $quantity;

        return $this;
    }

    /**
     * Cents, always positive.
     */
    public function getAmount(): ?int
    {
        return $this->amount;
    }

    public function setAmount(int $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function isIgnored(): bool
    {
        return $this->ignored;
    }

    public function setIgnored(bool $ignored): static
    {
        $this->ignored = $ignored;

        return $this;
    }

    public function isManual(): bool
    {
        return null === $this->transaction;
    }
}
