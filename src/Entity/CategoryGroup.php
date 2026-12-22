<?php

namespace App\Entity;

use App\Repository\CategoryGroupRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CategoryGroupRepository::class)]
class CategoryGroup
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, options: ['collation' => 'NOCASE'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $name = null;

    /**
     * @var Collection<int, Category>
     */
    #[ORM\OneToMany(targetEntity: Category::class, mappedBy: 'categoryGroup')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    private Collection $categories;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\NotBlank]
    #[Assert\CssColor]
    private ?string $color = null;

    /** Monthly budget in cents; null = no budget */
    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $budget = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $showOnOverview = true;

    #[ORM\Column(options: ['default' => false])]
    private bool $fixedCost = false;

    public function __construct()
    {
        $this->categories = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->name ?? '';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return Collection<int, Category>
     */
    public function getCategories(): Collection
    {
        return $this->categories;
    }

    public function addCategory(Category $category): static
    {
        if (!$this->categories->contains($category)) {
            $this->categories->add($category);
            $category->setCategoryGroup($this);
        }

        return $this;
    }

    public function removeCategory(Category $category): static
    {
        if ($this->categories->removeElement($category)) {
            // set the owning side to null (unless already changed)
            if ($category->getCategoryGroup() === $this) {
                $category->setCategoryGroup(null);
            }
        }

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

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function getBudget(): ?int
    {
        return $this->budget;
    }

    public function setBudget(?int $budget): static
    {
        $this->budget = $budget ?: null;

        return $this;
    }

    public function isShowOnOverview(): bool
    {
        return $this->showOnOverview;
    }

    public function setShowOnOverview(bool $showOnOverview): static
    {
        $this->showOnOverview = $showOnOverview;

        return $this;
    }

    public function isFixedCost(): bool
    {
        return $this->fixedCost;
    }

    public function setFixedCost(bool $fixedCost): static
    {
        $this->fixedCost = $fixedCost;

        return $this;
    }
}
