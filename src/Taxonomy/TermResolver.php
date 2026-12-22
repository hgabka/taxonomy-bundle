<?php

namespace Hgabka\TaxonomyBundle\Taxonomy;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\Proxy;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\External\TermAssigner;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use InvalidArgumentException;

use function sprintf;

/**
 * What the site needs about a term: the term of a slug (with the slug it should have), the path above a term, and the terms
 * of an entity (the ones it has, and with the terms above them). Only the terms that are there for the site: online, below
 * no offline term, and with a title in the language.
 */
final readonly class TermResolver
{
    public function __construct(
        private TermRepository $terms,
        private TermFieldMetadataProvider $fields,
        private ManagerRegistry $doctrine,
        private TermAssigner $assigner,
    ) {
    }

    /**
     * The term of the slug in the language. The slug of another language of a term finds it too, with the slug of the
     * language of the request to go to; a term that has no title in the language is not there.
     *
     * @throws NonUniqueResultException
     */
    public function resolve(string $taxonomy, string $slug, string $locale, bool $onlyVisible = true): ?ResolvedTerm
    {
        $term = $this->terms->findOneBySlug($taxonomy, $slug, $locale, $onlyVisible);
        if (null !== $term) {
            return new ResolvedTerm($term, $slug, false);
        }

        $term = $this->terms->findOneBySlugInAnyLocale($taxonomy, $slug, $onlyVisible);
        $canonical = null !== $term && $term->hasTitle($locale) ? $term->getSlug($locale) : null;

        return null !== $term && null !== $canonical ? new ResolvedTerm($term, $canonical, true) : null;
    }

    /**
     * The path to the term: the terms above it from the top, and the term, without the hidden root. Only the ones that are
     * there for the site (in the language, if given).
     *
     * @return list<Term>
     */
    public function breadcrumb(Term $term, ?string $locale = null): array
    {
        return $this->visible([...$this->above($term), $term], $locale, false);
    }

    /**
     * The terms the entity has in the field, in the order of the tree.
     *
     * @throws InvalidArgumentException
     * @throws InvalidTermFieldException
     *
     * @return list<Term>
     */
    public function termsOf(object $entity, string $field, ?string $locale = null): array
    {
        return $this->visible($this->held($entity, $field), $locale);
    }

    /**
     * The terms the entity has in the field and the terms above them (a post of "Női parfüm" is of "Parfüm" too), each
     * once, in the order of the tree.
     *
     * @throws InvalidArgumentException
     * @throws InvalidTermFieldException
     *
     * @return list<Term>
     */
    public function effectiveTermsOf(object $entity, string $field, ?string $locale = null): array
    {
        $all = [];
        foreach ($this->held($entity, $field) as $term) {
            foreach ([...$this->above($term), $term] as $one) {
                $all[] = $one;
            }
        }

        return $this->visible($all, $locale);
    }

    /**
     * Does the field hold many terms (a collection) or one?
     *
     * @throws InvalidTermFieldException
     * @throws InvalidArgumentException
     */
    public function isMultiple(object $entity, string $field): bool
    {
        return $this->fields->getField($this->classOf($entity), $field)->multiple;
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidTermFieldException
     *
     * @return list<Term>
     */
    private function held(object $entity, string $field): array
    {
        $class = $this->classOf($entity);
        $descriptor = $this->fields->getField($class, $field);

        if ($descriptor->external) {
            $terms = $this->assigner->get($entity, $field);

            return $descriptor->multiple ? $terms : array_slice($terms, 0, 1);
        }

        $em = $this->doctrine->getManagerForClass($class);
        if (!$em instanceof EntityManagerInterface) {
            throw new InvalidArgumentException(sprintf('%s is not an entity.', $class));
        }

        $value = $em->getClassMetadata($class)->getFieldValue($entity, $descriptor->field);
        $terms = $descriptor->multiple && is_iterable($value) ? [...$value] : [$value];

        return array_values(array_filter($terms, static fn (mixed $term): bool => $term instanceof Term));
    }

    /**
     * The terms above a term from the top, without the hidden root.
     *
     * @return list<Term>
     */
    private function above(Term $term): array
    {
        $above = [];
        for ($parent = $term->getParent(); null !== $parent; $parent = $parent->getParent()) {
            if (!$parent->isRoot()) {
                array_unshift($above, $parent);
            }
        }

        return $above;
    }

    /**
     * Only the terms that are there for the site, each once, in the order of the tree.
     *
     * @param list<Term> $terms
     * @param bool       $sort  in the order of the tree (the path is in its own order)
     *
     * @return list<Term>
     */
    private function visible(array $terms, ?string $locale, bool $sort = true): array
    {
        $found = [];
        foreach ($terms as $term) {
            if ($term->isRoot() || !$term->isEffectivelyOnline() || (null !== $locale && !$term->hasTitle($locale))) {
                continue;
            }

            $found[spl_object_id($term)] = $term;
        }

        $found = array_values($found);
        if ($sort) {
            usort($found, static fn (Term $a, Term $b): int => ($a->getLeft() ?? 0) <=> ($b->getLeft() ?? 0));
        }

        return $found;
    }

    /**
     * @return class-string
     */
    private function classOf(object $entity): string
    {
        return $entity instanceof Proxy ? (get_parent_class($entity) ?: $entity::class) : $entity::class;
    }
}
