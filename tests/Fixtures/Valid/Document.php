<?php

namespace Hgabka\TaxonomyBundle\Tests\Fixtures\Valid;

use Doctrine\ORM\Mapping as ORM;

/**
 * An entity of another bundle: it has no term property, its terms are external fields (TermAssignment rows).
 */
#[ORM\Entity]
#[ORM\Table(name: 'fx_document')]
class Document
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column]
        public string $title = '',
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
