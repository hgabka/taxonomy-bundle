<?php

namespace Hgabka\TaxonomyBundle\Tests\Support;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Repository\DefaultRepositoryFactory;
use Doctrine\ORM\Repository\RepositoryFactory;
use Hgabka\TaxonomyBundle\Entity\Term;

/**
 * The repository of the terms is a service in a project (it needs the registry of the taxonomies): in a test it is the
 * one the test made, every other repository is the default one.
 */
final class TestRepositoryFactory implements RepositoryFactory
{
    private DefaultRepositoryFactory $default;

    /**
     * @param Closure(): EntityRepository<Term> $terms
     */
    public function __construct(private readonly Closure $terms)
    {
        $this->default = new DefaultRepositoryFactory();
    }

    public function getRepository(EntityManagerInterface $entityManager, string $entityName): EntityRepository
    {
        return Term::class === $entityName ? ($this->terms)() : $this->default->getRepository($entityManager, $entityName);
    }
}
