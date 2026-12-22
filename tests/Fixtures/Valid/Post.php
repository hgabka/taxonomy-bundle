<?php

namespace Hgabka\TaxonomyBundle\Tests\Fixtures\Valid;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermField;

#[ORM\Entity]
#[ORM\Table(name: 'fx_post')]
class Post
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    public string $title = '';

    #[ORM\ManyToOne(targetEntity: Term::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[TermField(taxonomy: 'categories')]
    private ?Term $mainCategory = null;

    /** @var Collection<int, Term> */
    #[ORM\ManyToMany(targetEntity: Term::class)]
    #[ORM\JoinTable(name: 'fx_post_topics')]
    #[TermField(taxonomy: 'tags', max: 3, allowCreate: true)]
    private Collection $topics;

    /** @var Collection<int, Term> */
    #[ORM\ManyToMany(targetEntity: Term::class)]
    #[ORM\JoinTable(name: 'fx_post_related')]
    #[TermField(taxonomy: 'categories', onlyLeaves: true)]
    private Collection $related;

    public function __construct()
    {
        $this->topics = new ArrayCollection();
        $this->related = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMainCategory(): ?Term
    {
        return $this->mainCategory;
    }

    public function setMainCategory(?Term $mainCategory): void
    {
        $this->mainCategory = $mainCategory;
    }

    /**
     * @return Collection<int, Term>
     */
    public function getTopics(): Collection
    {
        return $this->topics;
    }

    /**
     * @return Collection<int, Term>
     */
    public function getRelated(): Collection
    {
        return $this->related;
    }
}
