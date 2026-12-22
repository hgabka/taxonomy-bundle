<?php

namespace Hgabka\TaxonomyBundle\Tests\Fixtures\Invalid;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermField;

/**
 * A #[TermField] that cannot work: the provider reports it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fx_bad_unknowntaxonomypost')]
class UnknownTaxonomyPost
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Term::class)]
    #[TermField(taxonomy: 'nothing')]
    private ?Term $term = null;
}
