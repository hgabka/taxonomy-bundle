<?php

namespace Hgabka\TaxonomyBundle\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;

/**
 * Gives the terms that are loaded the configuration of their taxonomy: a term can tell then whether it may have children
 * (the "new subterm" button of the tree editor is only there for the terms that may).
 */
#[AsDoctrineListener(event: Events::postLoad)]
final readonly class TermDefinitionListener
{
    public function __construct(private TaxonomyRegistry $taxonomies)
    {
    }

    /**
     * @throws UnknownTaxonomyException
     */
    public function postLoad(PostLoadEventArgs $args): void
    {
        $term = $args->getObject();
        if ($term instanceof Term) {
            $term->setDefinition($this->taxonomies->has($term->getTaxonomy()) ? $this->taxonomies->get($term->getTaxonomy()) : null);
        }
    }
}
