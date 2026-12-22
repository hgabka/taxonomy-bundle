<?php

namespace Hgabka\TaxonomyBundle\Usage;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Entity\TermAssignment;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use Hgabka\TaxonomyBundle\Repository\TermRepository;
use InvalidArgumentException;

/**
 * Merges a term into another one: every field that holds the term holds the other one instead (an entity that has both
 * keeps the other one only), then the term is deleted (its children are lifted, as in every deletion).
 */
final readonly class TermMerger
{
    public const string SAME = 'hg_taxonomy.merge.error.same';

    public const string ROOT = 'hg_taxonomy.merge.error.root';

    public const string OTHER_TAXONOMY = 'hg_taxonomy.merge.error.taxonomy';

    public const string NOT_LEAF = 'hg_taxonomy.merge.error.not_leaf';

    public function __construct(
        private TermFieldMetadataProvider $fields,
        private TermRepository $terms,
        private ManagerRegistry $doctrine,
    ) {
    }

    /**
     * Why the term cannot be merged into the other one, null if it can: not into itself, not the hidden root, only into
     * a term of the same taxonomy, and not into one with children where a field takes the leaves only.
     *
     * @throws InvalidArgumentException
     */
    public function violation(Term $from, Term $to): ?string
    {
        if ($from->isRoot() || $to->isRoot()) {
            return self::ROOT;
        }

        if ($from === $to || (null !== $from->getId() && $from->getId() === $to->getId())) {
            return self::SAME;
        }

        if ($from->getTaxonomy() !== $to->getTaxonomy()) {
            return self::OTHER_TAXONOMY;
        }

        if (null !== $to->getLeft() && null !== $to->getRight() && $to->getRight() - $to->getLeft() > 1) {
            foreach ($this->fields->all() as $fields) {
                foreach ($fields as $descriptor) {
                    if ($descriptor->taxonomy === $to->getTaxonomy() && $descriptor->onlyLeaves) {
                        return self::NOT_LEAF;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Moves the uses of the term to the other one and deletes the term. Returns how many places were moved.
     *
     * @throws InvalidArgumentException           when the merge is not allowed (see violation())
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    public function merge(Term $from, Term $to): int
    {
        $violation = $this->violation($from, $to);
        if (null !== $violation) {
            throw new InvalidArgumentException(sprintf('The term "%s" cannot be merged into "%s": %s.', $from, $to, $violation));
        }

        $moved = 0;
        foreach ($this->fields->all() as $fields) {
            foreach ($fields as $descriptor) {
                if ($descriptor->taxonomy !== $from->getTaxonomy()) {
                    continue;
                }

                $em = $this->doctrine->getManagerForClass($descriptor->external ? TermAssignment::class : $descriptor->class);
                if (!$em instanceof EntityManagerInterface) {
                    continue;
                }

                if ($descriptor->external) {
                    $moved += $this->moveAssignments($em, $descriptor->class, $descriptor->field, $from, $to);

                    continue;
                }

                $moved += $descriptor->multiple
                    ? $this->moveInCollections($em, $descriptor->class, $descriptor->field, $from, $to)
                    : $this->moveInSingles($em, $descriptor->class, $descriptor->field, $from, $to);
            }
        }

        $this->terms->delete($from);

        return $moved;
    }

    /**
     * The terms of an external field: the rows of the term are given to the other term (an entity that has both keeps the
     * other one only).
     *
     * @param class-string $class
     *
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    private function moveAssignments(EntityManagerInterface $em, string $class, string $field, Term $from, Term $to): int
    {
        $repository = $em->getRepository(TermAssignment::class);
        $moved = 0;
        foreach ($repository->findBy(['targetClass' => $class, 'field' => $field, 'term' => $from]) as $row) {
            if (null !== $repository->findOneBy(['targetClass' => $class, 'field' => $field, 'targetId' => $row->getTargetId(), 'term' => $to])) {
                $em->remove($row);
            } else {
                $row->setTerm($to);
            }
            ++$moved;
        }
        $em->flush();

        return $moved;
    }

    /**
     * @param class-string $class
     */
    private function moveInSingles(EntityManagerInterface $em, string $class, string $field, Term $from, Term $to): int
    {
        $updated = $em->createQuery(sprintf('UPDATE %s e SET e.%s = :to WHERE e.%s = :from', $class, $field, $field))
            ->setParameter('to', $to)
            ->setParameter('from', $from)
            ->execute()
        ;

        return (int) $updated;
    }

    /**
     * @param class-string $class
     *
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    private function moveInCollections(EntityManagerInterface $em, string $class, string $field, Term $from, Term $to): int
    {
        $entities = $em->createQueryBuilder()
            ->select('e')
            ->from($class, 'e')
            ->where(':from MEMBER OF e.' . $field)
            ->setParameter('from', $from)
            ->getQuery()
            ->getResult()
        ;

        $metadata = $em->getClassMetadata($class);
        $moved = 0;
        foreach ($entities as $entity) {
            $collection = $metadata->getFieldValue($entity, $field);
            if (!$collection instanceof \Doctrine\Common\Collections\Collection) {
                continue;
            }

            $collection->removeElement($from);
            if (!$collection->contains($to)) {
                $collection->add($to);
            }
            ++$moved;
        }
        $em->flush();

        return $moved;
    }
}
