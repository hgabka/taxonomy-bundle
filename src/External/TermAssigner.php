<?php

namespace Hgabka\TaxonomyBundle\External;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\Proxy;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Entity\TermAssignment;
use InvalidArgumentException;
use SplObjectStorage;
use Stringable;

use function sprintf;

/**
 * The terms of the entities that have no term property (the external fields): read, and set. An entity that is not saved
 * has no id to be named by: its terms are kept until it is (the TermAssignmentListener applies them after the flush).
 * Nothing is flushed here, the caller flushes with the entity.
 */
final class TermAssigner
{
    /** @var SplObjectStorage<object, array<string, list<Term>>> the terms of the entities that are not saved yet */
    private SplObjectStorage $pending;

    public function __construct(private readonly ManagerRegistry $doctrine)
    {
        $this->pending = new SplObjectStorage();
    }

    /**
     * The terms the entity has in the field, in the order of the tree.
     *
     * @throws InvalidArgumentException
     *
     * @return list<Term>
     */
    public function get(object $target, string $field): array
    {
        $id = $this->targetId($target);
        if (null === $id) {
            return $this->pending[$target][$field] ?? [];
        }

        /** @var list<Term> $terms */
        $terms = $this->em()->createQueryBuilder()
            ->select('t')
            ->from(Term::class, 't')
            ->innerJoin(TermAssignment::class, 'a', 'WITH', 'a.term = t')
            ->where('a.targetClass = :class')
            ->andWhere('a.targetId = :id')
            ->andWhere('a.field = :field')
            ->setParameter('class', $this->classOf($target))
            ->setParameter('id', $id)
            ->setParameter('field', $field)
            ->orderBy('t.lft', 'ASC')
            ->getQuery()
            ->getResult()
        ;

        return $terms;
    }

    /**
     * Sets the terms of the entity in the field (the ones it had and are not in the list go, the new ones come). The
     * changes are persisted, not flushed.
     *
     * @param iterable<Term> $terms
     *
     * @throws InvalidArgumentException
     */
    public function assign(object $target, string $field, iterable $terms): void
    {
        $wanted = [];
        foreach ($terms as $term) {
            $wanted[spl_object_id($term)] = $term;
        }
        $wanted = array_values($wanted);

        $id = $this->targetId($target);
        if (null === $id) {
            $current = $this->pending[$target] ?? [];
            $current[$field] = $wanted;
            $this->pending[$target] = $current;

            return;
        }

        $this->sync($this->classOf($target), $id, $field, $wanted);
    }

    /**
     * Takes all the terms off an entity (when it is deleted): at once, with a query.
     *
     * @throws InvalidArgumentException
     */
    public function removeAll(object $target): int
    {
        $id = $this->targetId($target);
        if (null === $id) {
            unset($this->pending[$target]);

            return 0;
        }

        return (int) $this->em()->createQuery(sprintf('DELETE FROM %s a WHERE a.targetClass = :class AND a.targetId = :id', TermAssignment::class))
            ->setParameter('class', $this->classOf($target))
            ->setParameter('id', $id)
            ->execute()
        ;
    }

    /**
     * Takes all the terms off the entity of a class and an id (an entity that was deleted: only its id is left).
     *
     * @param class-string $class
     *
     * @throws InvalidArgumentException
     */
    public function removeAllOf(string $class, string $id): int
    {
        return (int) $this->em()->createQuery(sprintf('DELETE FROM %s a WHERE a.targetClass = :class AND a.targetId = :id', TermAssignment::class))
            ->setParameter('class', $class)
            ->setParameter('id', $id)
            ->execute()
        ;
    }

    /**
     * The class and the id (as text) of an entity, the id is null for an entity that is not saved.
     *
     * @throws InvalidArgumentException
     *
     * @return array{class-string, null|string}
     */
    public function identify(object $target): array
    {
        return [$this->classOf($target), $this->targetId($target)];
    }

    /**
     * Are there terms of entities that were not saved when they were set?
     */
    public function hasPending(): bool
    {
        return count($this->pending) > 0;
    }

    /**
     * Gives the terms that were set on entities that were not saved yet, now that they have ids. Persisted, not flushed.
     * Returns how many entities got their terms.
     *
     * @throws InvalidArgumentException
     */
    public function applyPending(): int
    {
        $applied = 0;
        foreach (iterator_to_array($this->pending) as $target) {
            if (null === $this->targetId($target)) {
                continue;
            }

            foreach ($this->pending[$target] as $field => $terms) {
                $this->assign($target, $field, $terms);
            }
            unset($this->pending[$target]);
            ++$applied;
        }

        return $applied;
    }

    /**
     * @param class-string $class
     * @param list<Term>   $wanted
     *
     * @throws InvalidArgumentException
     */
    private function sync(string $class, string $id, string $field, array $wanted): void
    {
        $em = $this->em();
        $rows = $em->getRepository(TermAssignment::class)->findBy(['targetClass' => $class, 'targetId' => $id, 'field' => $field]);

        $wantedIds = array_map(static fn (Term $term): ?int => $term->getId(), $wanted);
        $kept = [];
        foreach ($rows as $row) {
            if (in_array($row->getTerm()->getId(), $wantedIds, true)) {
                $kept[] = $row->getTerm()->getId();
            } else {
                $em->remove($row);
            }
        }

        foreach ($wanted as $term) {
            if (!in_array($term->getId(), $kept, true)) {
                $em->persist(new TermAssignment($class, $id, $field, $term));
            }
        }
    }

    /**
     * The id of the entity as text, null for an entity that is not saved.
     *
     * @throws InvalidArgumentException
     */
    private function targetId(object $target): ?string
    {
        $class = $this->classOf($target);
        $manager = $this->doctrine->getManagerForClass($class);
        if (!$manager instanceof EntityManagerInterface) {
            throw new InvalidArgumentException(sprintf('%s is not an entity.', $class));
        }

        $values = $manager->getClassMetadata($class)->getIdentifierValues($target);
        if ([] === $values) {
            return null;
        }

        if (1 !== count($values)) {
            throw new InvalidArgumentException(sprintf('%s has a composite id: only entities with one id can have external term fields.', $class));
        }

        $id = reset($values);

        return is_scalar($id) || $id instanceof Stringable ? (string) $id : null;
    }

    /**
     * @return class-string
     */
    private function classOf(object $target): string
    {
        return $target instanceof Proxy ? (get_parent_class($target) ?: $target::class) : $target::class;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function em(): EntityManagerInterface
    {
        $em = $this->doctrine->getManagerForClass(TermAssignment::class);
        if (!$em instanceof EntityManagerInterface) {
            throw new InvalidArgumentException('The entity manager of the terms was not found.');
        }

        return $em;
    }
}
