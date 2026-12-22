<?php

namespace Hgabka\TaxonomyBundle\Tests\Fixtures\Invalid;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermField;

/**
 * A #[TermField] that cannot work: the provider reports it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fx_bad_maxonsinglepost')]
class MaxOnSinglePost
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Term::class)]
    #[TermField(taxonomy: 'tags', max: 2)]
    private ?Term $term = null;
}
