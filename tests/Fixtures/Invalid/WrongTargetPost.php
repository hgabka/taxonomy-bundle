<?php

namespace Hgabka\TaxonomyBundle\Tests\Fixtures\Invalid;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\TaxonomyBundle\Tests\Fixtures\Valid\Post;
use Hgabka\TaxonomyBundle\Validator\Constraint\TermField;

/**
 * A #[TermField] that cannot work: the provider reports it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fx_bad_wrongtargetpost')]
class WrongTargetPost
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Post::class)]
    #[TermField(taxonomy: 'tags')]
    private ?Post $post = null;
}
