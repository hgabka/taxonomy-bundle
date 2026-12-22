<?php

namespace Hgabka\TaxonomyBundle\Query;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\MappingException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Entity\TermAssignment;
use Hgabka\TaxonomyBundle\Exception\InvalidTermFieldException;
use Hgabka\TaxonomyBundle\Field\TermFieldDescriptor;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use Hgabka\TaxonomyBundle\Taxonomy\TermMatch;
use Hgabka\TaxonomyBundle\Taxonomy\TermScope;
use InvalidArgumentException;

use function sprintf;

/**
 * Narrows a query of the entities that have a term field (a tag page, a filter): the query builder is changed, not run,
 * so the caller can order it, page it, count it. The entities of a term are the ones that have it or one of its descendants
 * (TermScope::Subtree) or only it (TermScope::Exact). An offline term, and what is below it, is as if it was not there.
 *
 * The condition is a subquery (EXISTS) for a field of many terms and an IN for a field of one, never a join, so an entity
 * that has two subterms of the term is one row, and the paginator and the count of the caller are right.
 */
final readonly class TermQueryHelper
{
    public function __construct(
        private TermFieldMetadataProvider $fields,
        private TermRepository $terms,
        private ManagerRegistry $doctrine,
    ) {
    }

    /**
     * Only the entities of the term.
     *
     * @param string $alias the root alias of the query
     * @param string $field the property of the entity that holds the terms
     *
     * @throws InvalidTermFieldException
     * @throws InvalidArgumentException
     * @throws MappingException
     */
    public function filterByTerm(QueryBuilder $qb, string $alias, string $field, Term $term, TermScope $scope = TermScope::Subtree, bool $onlyVisible = true): QueryBuilder
    {
        return $this->filterByTerms($qb, $alias, $field, [$term], TermMatch::Any, $scope, $onlyVisible);
    }

    /**
     * Only the entities of any (or all) of the terms. Without terms the query stays as it is (nothing is chosen, nothing is
     * filtered).
     *
     * @param list<Term> $terms
     *
     * @throws InvalidTermFieldException
     * @throws InvalidArgumentException
     * @throws MappingException
     */
    public function filterByTerms(QueryBuilder $qb, string $alias, string $field, array $terms, TermMatch $match = TermMatch::Any, TermScope $scope = TermScope::Subtree, bool $onlyVisible = true): QueryBuilder
    {
        if ([] === $terms) {
            return $qb;
        }

        $class = $this->entityClass($qb, $alias);
        $descriptor = $this->fields->getField($class, $field);

        if (TermMatch::Any === $match) {
            $ids = [];
            foreach ($terms as $term) {
                $ids = [...$ids, ...$this->ids($term, $scope, $onlyVisible)];
            }
            $this->restrict($qb, $alias, $descriptor, $class, array_values(array_unique($ids)));

            return $qb;
        }

        foreach ($terms as $term) {
            $this->restrict($qb, $alias, $descriptor, $class, $this->ids($term, $scope, $onlyVisible));
        }

        return $qb;
    }

    /**
     * How many entities belong to the term: an entity is counted once, even when it has many subterms of the term.
     *
     * @param class-string $class the entity
     *
     * @throws InvalidArgumentException
     * @throws NoResultException
     * @throws NonUniqueResultException
     * @throws InvalidTermFieldException
     * @throws MappingException
     */
    public function count(Term $term, string $class, string $field, TermScope $scope = TermScope::Subtree, bool $onlyVisible = true): int
    {
        $em = $this->doctrine->getManagerForClass($class);
        if (!$em instanceof EntityManagerInterface) {
            throw new InvalidArgumentException(sprintf('%s is not an entity.', $class));
        }

        $qb = $em->createQueryBuilder()->select('COUNT(e)')->from($class, 'e');
        $this->filterByTerm($qb, 'e', $field, $term, $scope, $onlyVisible);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return list<int>
     */
    private function ids(Term $term, TermScope $scope, bool $onlyVisible): array
    {
        if (null === $term->getId()) {
            return [];
        }

        if (TermScope::Exact === $scope) {
            return $onlyVisible && !$term->isEffectivelyOnline() ? [] : [$term->getId()];
        }

        return $this->terms->getSubtreeIds($term, true, $onlyVisible);
    }

    /**
     * @param class-string $class
     * @param list<int>    $ids
     *
     * @throws MappingException
     */
    private function restrict(QueryBuilder $qb, string $alias, TermFieldDescriptor $descriptor, string $class, array $ids): void
    {
        if ([] === $ids) {
            $qb->andWhere('1 = 0');

            return;
        }

        // the names of the parameters and the aliases of the subquery are made of the number of the parameters so far
        $n = $qb->getParameters()->count();
        $parameter = 'tqids' . $n;

        if ($descriptor->external) {
            // the terms are rows of their own, the entity is named by its class and its id (as text)
            $idField = $qb->getEntityManager()->getClassMetadata($class)->getSingleIdentifierFieldName();
            $qb->andWhere(sprintf(
                "EXISTS (SELECT %1\$s.id FROM %2\$s %1\$s WHERE %1\$s.targetClass = :%3\$s AND %1\$s.field = :%4\$s AND %1\$s.term IN (:%5\$s) AND %1\$s.targetId = CONCAT(%6\$s.%7\$s, ''))",
                'ta' . $n,
                TermAssignment::class,
                $parameter . 'c',
                $parameter . 'f',
                $parameter,
                $alias,
                $idField,
            ));
            $qb->setParameter($parameter . 'c', $class)->setParameter($parameter . 'f', $descriptor->field);
        } elseif (!$descriptor->multiple) {
            $qb->andWhere(sprintf('%s.%s IN (:%s)', $alias, $descriptor->field, $parameter));
        } else {
            $idField = $qb->getEntityManager()->getClassMetadata($class)->getSingleIdentifierFieldName();
            $qb->andWhere(sprintf(
                'EXISTS (SELECT %1$s.%2$s FROM %3$s %1$s INNER JOIN %1$s.%4$s %5$s WHERE %1$s.%2$s = %6$s.%2$s AND %5$s.id IN (:%7$s))',
                'tq' . $n,
                $idField,
                $class,
                $descriptor->field,
                'tt' . $n,
                $alias,
                $parameter,
            ));
        }

        $qb->setParameter($parameter, $ids);
    }

    /**
     * @throws InvalidArgumentException
     *
     * @return class-string
     */
    private function entityClass(QueryBuilder $qb, string $alias): string
    {
        $index = array_search($alias, $qb->getRootAliases(), true);
        $class = false === $index ? null : ($qb->getRootEntities()[$index] ?? null);
        if (null === $class || !class_exists($class)) {
            throw new InvalidArgumentException(sprintf('"%s" is not the alias of the entity of the query (the root alias).', $alias));
        }

        return $class;
    }
}
