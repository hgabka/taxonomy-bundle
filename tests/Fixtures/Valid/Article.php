<?php

namespace Hgabka\TaxonomyBundle\Tests\Fixtures\Valid;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermField;

#[ORM\Entity]
#[ORM\Table(name: 'fx_article')]
class Article extends BasePost
{
    #[ORM\ManyToOne(targetEntity: Term::class)]
    #[TermField(taxonomy: 'sections')]
    private ?Term $section = null;

    public function getSection(): ?Term
    {
        return $this->section;
    }
}
