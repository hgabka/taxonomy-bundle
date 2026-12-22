<?php

namespace Hgabka\TaxonomyBundle\Tests\Fixtures\Valid;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermField;

#[ORM\MappedSuperclass]
abstract class BasePost
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    /** @var Collection<int, Term> */
    #[ORM\ManyToMany(targetEntity: Term::class)]
    #[ORM\JoinTable(name: 'fx_article_labels')]
    #[TermField(taxonomy: 'tags')]
    protected Collection $labels;

    public function __construct()
    {
        $this->labels = new ArrayCollection();
    }
}
