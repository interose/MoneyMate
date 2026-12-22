<?php

namespace App\Entity;

use App\Repository\CategoryAssignmentRuleRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CategoryAssignmentRuleRepository::class)]
class CategoryAssignmentRule
{
    public const TYPE_SIMPLE = 0;
    public const TYPE_REGEX = 1;
    public const AVAILABLE_TYPES = [
        self::TYPE_SIMPLE => 'Simple',
        self::TYPE_REGEX => 'Regex',
    ];

    public const TRANSACTION_FIELD_NAME = 0;
    public const TRANSACTION_FIELD_DESCRIPTION = 1;
    public const TRANSACTION_FIELD_NAME_AND_DESCRIPTION = 2;
    public const TRANSACTION_FIELD_IBAN = 3;
    public const AVAILABLE_TRANSACTION_FIELDS = [
        self::TRANSACTION_FIELD_NAME => 'Payee',
        self::TRANSACTION_FIELD_DESCRIPTION => 'Purpose',
        self::TRANSACTION_FIELD_NAME_AND_DESCRIPTION => 'Payee + purpose',
        self::TRANSACTION_FIELD_IBAN => 'IBAN',
    ];

    /** Regex flags: i = case-insensitive, m = multiline, w = whole field (^…$) */
    public const FLAGS = ['i', 'm', 'w'];

    public const PRIORITIES = [
        1 => '1 — Highest',
        2 => '2 — High',
        3 => '3 — Normal',
        4 => '4 — Low',
        5 => '5 — Lowest',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, options: ['collation' => 'NOCASE', 'default' => ''])]
    #[Assert\NotBlank(message: 'Give the rule a name.')]
    #[Assert\Length(max: 255)]
    private ?string $name = null;

    /** The pattern: plain text for simple rules, the expression without delimiters for regex rules */
    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Enter a pattern.')]
    private ?string $rule = null;

    #[ORM\Column]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: [self::TYPE_SIMPLE, self::TYPE_REGEX])]
    private ?int $type = self::TYPE_SIMPLE;

    #[ORM\Column(length: 8, options: ['default' => 'i'])]
    private string $flags = 'i';

    #[ORM\Column]
    #[Assert\NotBlank]
    #[Assert\Choice(callback: [self::class, 'transactionFieldChoices'])]
    private ?int $transactionField = self::TRANSACTION_FIELD_NAME;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotBlank(message: 'Choose a category.')]
    private ?Category $category = null;

    #[ORM\Column(options: ['default' => 3])]
    #[Assert\Range(min: 1, max: 5)]
    private int $priority = 3;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public static function transactionFieldChoices(): array
    {
        return array_keys(self::AVAILABLE_TRANSACTION_FIELDS);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getType(): ?int
    {
        return $this->type;
    }

    public function isRegex(): bool
    {
        return self::TYPE_REGEX === $this->type;
    }

    public function getTypeName(): string
    {
        return self::AVAILABLE_TYPES[$this->type] ?? 'not defined';
    }

    public function setType(?int $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getFlags(): string
    {
        return $this->flags;
    }

    public function hasFlag(string $flag): bool
    {
        return str_contains($this->flags, $flag);
    }

    public function setFlags(?string $flags): static
    {
        $this->flags = implode('', array_intersect(self::FLAGS, str_split((string) $flags)));

        return $this;
    }

    public function getTransactionField(): ?int
    {
        return $this->transactionField;
    }

    public function getTransactionFieldName(): string
    {
        return self::AVAILABLE_TRANSACTION_FIELDS[$this->transactionField] ?? 'not defined';
    }

    public function setTransactionField(?int $transactionField): static
    {
        $this->transactionField = $transactionField;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getRule(): ?string
    {
        return $this->rule;
    }

    public function setRule(?string $rule): static
    {
        $this->rule = $rule;

        return $this;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function setPriority(int $priority): static
    {
        $this->priority = $priority;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }
}
