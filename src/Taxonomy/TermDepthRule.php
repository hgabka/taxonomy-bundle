<?php

namespace Hgabka\TaxonomyBundle\Taxonomy;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\UnknownTaxonomyException;
use Hgabka\TaxonomyBundle\Repository\TermRepository;

/**
 * Where a term may be in the tree of its taxonomy: under a parent of the same taxonomy, not in its own subtree, and not
 * deeper than the max_depth of the taxonomy allows (the term takes its descendants with it, so the depth of the whole
 * subtree counts).
 */
final readonly class TermDepthRule
{
    public const string OTHER_TAXONOMY = 'hg_taxonomy.validation.parent_taxonomy';

    public const string INTO_ITSELF = 'hg_taxonomy.validation.parent_descendant';

    public const string TOO_DEEP = 'hg_taxonomy.validation.too_deep';

    public function __construct(
        private TaxonomyRegistry $taxonomies,
        private TermRepository $terms,
    ) {
    }

    /**
     * What is wrong with the term under this parent, null if nothing.
     *
     * @throws UnknownTaxonomyException
     * @throws NoResultException
     * @throws NonUniqueResultException
     *
     * @return null|array{message: string, parameters: array<string, string>}
     */
    public function violation(Term $term, Term $parent): ?array
    {
        $taxonomy = $term->getTaxonomy();

        if ($parent->getTaxonomy() !== $taxonomy) {
            return ['message' => self::OTHER_TAXONOMY, 'parameters' => ['{{ taxonomy }}' => $taxonomy]];
        }

        if ($this->isInSubtreeOf($parent, $term)) {
            return ['message' => self::INTO_ITSELF, 'parameters' => ['{{ term }}' => (string) $term]];
        }

        if (!$this->taxonomies->has($taxonomy)) {
            return null;
        }

        $max = $this->taxonomies->get($taxonomy)->getMaxDepth();
        if (null === $max) {
            return null;
        }

        // the term is on the level below its parent, its descendants keep their distance from it
        $deepest = ($parent->getLevel() ?? 0) + 1 + $this->terms->getSubtreeHeight($term);
        if ($deepest > $max) {
            return ['message' => self::TOO_DEEP, 'parameters' => ['{{ max }}' => (string) $max, '{{ term }}' => (string) $term]];
        }

        return null;
    }

    /**
     * Is the term the other one or below it?
     */
    private function isInSubtreeOf(Term $term, Term $ancestor): bool
    {
        if (null !== $term->getId() && $term->getId() === $ancestor->getId()) {
            return true;
        }

        return null !== $term->getLeft() && null !== $ancestor->getLeft() && null !== $term->getRight() && null !== $ancestor->getRight()
            && $term->getLeft() > $ancestor->getLeft() && $term->getRight() < $ancestor->getRight();
    }
}
