<?php

namespace Hgabka\TaxonomyBundle\Usage;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Field\TermFieldDescriptor;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;

/**
 * Where the terms are used: the fields of the entities of the project that hold terms of the taxonomy (the #[TermField]
 * properties, from the Doctrine metadata) are counted, one query for each field.
 */
final readonly class TermUsageCounter
{
    public function __construct(
        private TermFieldMetadataProvider $fields,
        private ManagerRegistry $doctrine,
    ) {
    }

    /**
     * The fields the term is used in, with the number of entities that have it in the field (the ones it is not used in
     * are not listed).
     *
     * @return list<TermUsage>
     */
    public function usages(Term $term): array
    {
        if (null === $term->getId()) {
            return [];
        }

        $usages = [];
        foreach ($this->descriptors($term->getTaxonomy()) as $descriptor) {
            $count = (int) ($this->rows($descriptor, [$term->getId()])[$term->getId()] ?? 0);
            if ($count > 0) {
                $usages[] = new TermUsage($descriptor->class, $descriptor->field, $count);
            }
        }

        return $usages;
    }

    /**
     * How many places the term is used in (the sum of the usages).
     */
    public function count(Term $term): int
    {
        return array_sum(array_map(static fn (TermUsage $usage): int => $usage->count, $this->usages($term)));
    }

    /**
     * The uses of all the terms of a taxonomy: term id => the number of places it is used in; only the used terms are
     * there. A few queries for the whole taxonomy (for the tree).
     *
     * @return array<int, int>
     */
    public function countAll(string $taxonomy): array
    {
        $counts = [];
        foreach ($this->descriptors($taxonomy) as $descriptor) {
            foreach ($this->rows($descriptor, null) as $termId => $count) {
                $counts[$termId] = ($counts[$termId] ?? 0) + $count;
            }
        }

        return $counts;
    }

    /**
     * @return list<TermFieldDescriptor>
     */
    private function descriptors(string $taxonomy): array
    {
        $descriptors = [];
        foreach ($this->fields->all() as $fields) {
            foreach ($fields as $descriptor) {
                if ($descriptor->taxonomy === $taxonomy) {
                    $descriptors[] = $descriptor;
                }
            }
        }

        return $descriptors;
    }

    /**
     * The number of the entities for each term in the field.
     *
     * @param null|list<int> $termIds only these terms, null: all
     *
     * @return array<int, int> term id => count
     */
    private function rows(TermFieldDescriptor $descriptor, ?array $termIds): array
    {
        $em = $this->doctrine->getManagerForClass($descriptor->class);
        if (!$em instanceof EntityManagerInterface) {
            return [];
        }

        $qb = $em->createQueryBuilder()->from($descriptor->class, 'e');
        if ($descriptor->multiple) {
            $qb->select('t.id AS term', 'COUNT(e) AS uses')->innerJoin('e.' . $descriptor->field, 't')->groupBy('t.id');
            $idExpression = 't.id';
        } else {
            // the association itself is grouped and compared to the ids (IDENTITY() is only for the select)
            $idExpression = 'e.' . $descriptor->field;
            $qb->select('IDENTITY(' . $idExpression . ') AS term', 'COUNT(e) AS uses')->where($idExpression . ' IS NOT NULL')->groupBy($idExpression);
        }

        if (null !== $termIds) {
            $qb->andWhere($idExpression . ' IN (:ids)')->setParameter('ids', $termIds);
        }

        /** @var list<array{term: int|string, uses: int|string}> $rows */
        $rows = $qb->getQuery()->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['term']] = (int) $row['uses'];
        }

        return $counts;
    }
}
