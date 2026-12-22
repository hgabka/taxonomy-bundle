<?php

namespace Hgabka\TaxonomyBundle\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PreFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\PersistentCollection;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Slug\TermSlugger;
use RuntimeException;

/**
 * Gives the slugs to the terms when they are saved, whatever way they were made (the admin, a field that creates terms
 * on the fly, code, an import): the languages that have a title and no slug get one from the title. A slug that is
 * there is never changed.
 */
#[AsDoctrineListener(event: Events::preFlush)]
final readonly class TermSlugListener
{
    public function __construct(private TermSlugger $slugger)
    {
    }

    /**
     * @throws NoResultException
     * @throws NonUniqueResultException
     * @throws RuntimeException
     */
    public function preFlush(PreFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();

        // the new terms, and the loaded ones (a new language may have been added to them)
        $candidates = $uow->getScheduledEntityInsertions();
        foreach ($uow->getIdentityMap()[Term::class] ?? [] as $loaded) {
            $candidates[] = $loaded;
        }

        $terms = [];
        foreach ($candidates as $entity) {
            // a loaded term whose translations were never read has not been changed in them: no query for it
            if ($entity instanceof Term && $this->isReady($entity)) {
                $terms[spl_object_id($entity)] = $entity;
            }
        }

        if ([] !== $terms) {
            $this->slugger->fillMany($terms);
        }
    }

    private function isReady(Term $term): bool
    {
        $translations = $term->getTranslations();

        return !$translations instanceof PersistentCollection || $translations->isInitialized();
    }
}
