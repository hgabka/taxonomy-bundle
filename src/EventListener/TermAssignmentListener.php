<?php

namespace Hgabka\TaxonomyBundle\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\TaxonomyBundle\External\TermAssigner;
use Hgabka\TaxonomyBundle\Field\TermFieldMetadataProvider;
use InvalidArgumentException;

/**
 * Keeps the terms of the entities that have external term fields (TermAssignment rows) with the entities: the terms
 * that were set on an entity that was not saved are given to it when it is (after the flush, now it has an id), and an
 * entity that is deleted takes its terms with it.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class TermAssignmentListener
{
    /** @var list<array{class-string, string}> the entities that are deleted in this flush: the class and the id */
    private array $removed = [];

    private bool $flushing = false;

    public function __construct(
        private readonly TermAssigner $assigner,
        private readonly TermFieldMetadataProvider $fields,
    ) {
    }

    /**
     * The entities that are deleted are noted here, while they still have their ids; their terms go after the flush
     * went well.
     *
     * @throws InvalidArgumentException
     */
    public function onFlush(OnFlushEventArgs $args): void
    {
        foreach ($args->getObjectManager()->getUnitOfWork()->getScheduledEntityDeletions() as $entity) {
            [$class, $id] = $this->assigner->identify($entity);
            if (null !== $id && $this->fields->isExternalTarget($class)) {
                $this->removed[] = [$class, $id];
            }
        }
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws InvalidArgumentException
     */
    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->flushing) {
            return;
        }

        $removed = $this->removed;
        $this->removed = [];
        foreach ($removed as [$class, $id]) {
            $this->assigner->removeAllOf($class, $id);
        }

        if ($this->assigner->hasPending() && $this->assigner->applyPending() > 0) {
            // the terms of the entities that were saved now are persisted: one more flush for them
            $this->flushing = true;

            try {
                $args->getObjectManager()->flush();
            } finally {
                $this->flushing = false;
            }
        }
    }
}
