<?php

namespace Hgabka\TaxonomyBundle\Prune;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\MappingException;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Entity\TermAssignment;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Taxonomy\TaxonomyRegistry;
use InvalidArgumentException;

/**
 * Finds (and takes away what can safely be taken) what is left of the taxonomies that the configuration and the entities
 * do not have any more:
 *
 *  - the assignments of external fields whose entity is gone (an entity that was not deleted with the entity manager)
 *    are deleted;
 *  - the terms of a taxonomy that is not configured any more, the taxonomies with more than one hidden root, and the terms
 *    that are deeper than the max_depth of their taxonomy are only reported (a person decides what to do with them).
 */
final readonly class TaxonomyPruner
{
    public function __construct(
        private ManagerRegistry $doctrine,
        private TermFieldMetadataProvider $fields,
        private TaxonomyRegistry $taxonomies,
    ) {
    }

    /**
     * The assignments of external fields whose entity does not exist: the number for each entity class.
     *
     * @param bool $delete delete them (false: only count)
     *
     * @throws MappingException
     * @throws NoResultException
     * @throws NonUniqueResultException
     * @throws InvalidArgumentException
     *
     * @return array<string, int>
     */
    public function orphanAssignments(bool $delete): array
    {
        $found = [];
        foreach (array_keys($this->fields->externalFields()) as $class) {
            if (!class_exists($class)) {
                continue;
            }

            $em = $this->em($class);
            $idField = $em->getClassMetadata($class)->getSingleIdentifierFieldName();
            $assignments = $this->em(TermAssignment::class);

            $subquery = sprintf("SELECT CONCAT(e.%s, '') FROM %s e", $idField, $class);
            $count = (int) $assignments->createQuery(sprintf('SELECT COUNT(a) FROM %s a WHERE a.targetClass = :class AND a.targetId NOT IN (%s)', TermAssignment::class, $subquery))
                ->setParameter('class', $class)
                ->getSingleScalarResult()
            ;
            if ($count > 0 && $delete) {
                $assignments->createQuery(sprintf('DELETE FROM %s a WHERE a.targetClass = :class AND a.targetId NOT IN (%s)', TermAssignment::class, $subquery))
                    ->setParameter('class', $class)
                    ->execute()
                ;
            }

            $found[$class] = $count;
        }

        return array_filter($found);
    }

    /**
     * The terms of the taxonomies that are not in the configuration: the number of terms for each code (the hidden roots
     * are not counted).
     *
     * @throws InvalidArgumentException
     *
     * @return array<string, int>
     */
    public function unknownTaxonomies(): array
    {
        /** @var list<array{taxonomy: string, terms: int|string}> $rows */
        $rows = $this->em(Term::class)->createQueryBuilder()
            ->select('t.taxonomy AS taxonomy', 'COUNT(t) AS terms')
            ->from(Term::class, 't')
            ->where('t.parent IS NOT NULL')
            ->groupBy('t.taxonomy')
            ->getQuery()
            ->getArrayResult()
        ;

        $unknown = [];
        foreach ($rows as $row) {
            if (!$this->taxonomies->has($row['taxonomy'])) {
                $unknown[$row['taxonomy']] = (int) $row['terms'];
            }
        }

        return $unknown;
    }

    /**
     * The taxonomies that have more than one hidden root: the number of roots.
     *
     * @throws InvalidArgumentException
     *
     * @return array<string, int>
     */
    public function duplicateRoots(): array
    {
        /** @var list<array{taxonomy: string, roots: int|string}> $rows */
        $rows = $this->em(Term::class)->createQueryBuilder()
            ->select('t.taxonomy AS taxonomy', 'COUNT(t) AS roots')
            ->from(Term::class, 't')
            ->where('t.parent IS NULL')
            ->groupBy('t.taxonomy')
            ->having('COUNT(t) > 1')
            ->getQuery()
            ->getArrayResult()
        ;

        $duplicates = [];
        foreach ($rows as $row) {
            $duplicates[$row['taxonomy']] = (int) $row['roots'];
        }

        return $duplicates;
    }

    /**
     * The terms that are deeper than the max_depth of their taxonomy (it was lowered): the number for each taxonomy.
     *
     * @throws NoResultException
     * @throws NonUniqueResultException
     * @throws InvalidArgumentException
     *
     * @return array<string, int>
     */
    public function tooDeep(): array
    {
        $deep = [];
        foreach ($this->taxonomies->all() as $taxonomy) {
            if (null === $taxonomy->getMaxDepth()) {
                continue;
            }

            $count = (int) $this->em(Term::class)->createQueryBuilder()
                ->select('COUNT(t)')
                ->from(Term::class, 't')
                ->where('t.taxonomy = :taxonomy')
                ->andWhere('t.lvl > :max')
                ->setParameter('taxonomy', $taxonomy->getCode())
                ->setParameter('max', $taxonomy->getMaxDepth())
                ->getQuery()
                ->getSingleScalarResult()
            ;
            if ($count > 0) {
                $deep[$taxonomy->getCode()] = $count;
            }
        }

        return $deep;
    }

    /**
     * @param class-string $class
     *
     * @throws InvalidArgumentException
     */
    private function em(string $class): EntityManagerInterface
    {
        $em = $this->doctrine->getManagerForClass($class);
        if (!$em instanceof EntityManagerInterface) {
            throw new InvalidArgumentException(sprintf('%s is not an entity.', $class));
        }

        return $em;
    }
}
