<?php

namespace Hgabka\TaxonomyBundle\Taxonomy;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Repository\TermRepository;

/**
 * The hidden root of the tree of a taxonomy for the admin: the page of a taxonomy opens on its root. The root is made
 * when the editor opens the page for the first time, if the user may create terms; reading anywhere else never makes it.
 */
final readonly class TaxonomyRoots
{
    public function __construct(
        private TermRepository $terms,
        private TaxonomyRegistry $taxonomies,
    ) {
    }

    /**
     * The root of the taxonomy, null if there is none and the user may not make it (the taxonomy has no terms).
     *
     * @param bool $mayCreate may the user create terms (the admin of the terms says): then the missing root is made
     *
     * @throws UnknownTaxonomyException
     * @throws NonUniqueResultException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function forTaxonomy(string $taxonomy, bool $mayCreate): ?Term
    {
        $this->taxonomies->get($taxonomy);

        $root = $this->terms->findRoot($taxonomy);
        if (null !== $root) {
            return $root;
        }

        return $mayCreate ? $this->terms->getOrCreateRoot($taxonomy) : null;
    }
}
